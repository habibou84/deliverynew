<?php

namespace App\Services\Orders;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Enums\WhatsAppTemplate;
use App\Models\Company;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Services\Messaging\Messenger;
use App\Support\Money;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Confirmation du client le matin (module « Confirmation du client ») : à partir de l'heure choisie, chaque client
 * qui a un colis à payer aujourd'hui reçoit un WhatsApp qui annonce la livraison, rappelle le montant et lui demande
 * comment il paiera. Sa réponse (bouton ou mots) est notée sur la course et montrée au livreur ; sans réponse, la
 * course est livrée comme d'habitude.
 */
class PaymentChoices
{
    public const MOBILE_MONEY = 'mobile_money';

    public const CASH = 'cash';

    public const LABELS = [self::MOBILE_MONEY => 'Mobile money', self::CASH => 'Espèces'];

    public const EVENT = 'order.payment_choice';

    /** Plus de message après cette heure : le colis est déjà en route ou la journée finie */
    private const LAST_TIME = '19:00';

    /** Une réponse compte tant que la question a moins de deux jours */
    private const ANSWER_HOURS = 48;

    private const NOT_OUT_YET = [
        OrderStatus::Confirmed, OrderStatus::PickupAssigned, OrderStatus::PickupInProgress, OrderStatus::PickedUp,
        OrderStatus::AtHub, OrderStatus::DeliveryAssigned, OrderStatus::Rescheduled,
    ];

    public function __construct(
        private readonly Messenger $messenger,
        private readonly OrderJournal $journal,
        private readonly DeliveryDay $day,
    ) {}

    public function enabled(Company $company): bool
    {
        return (bool) $company->payment_ask && $company->hasFeature(PlatformFeature::ClientConfirmation);
    }

    /**
     * Toutes les entreprises (chaque minute ou presque) : les courses du jour pas encore annoncées reçoivent leur
     * message, y compris celles enregistrées dans la journée.
     *
     * @return int nombre de clients prévenus
     */
    public function tick(): int
    {
        $sent = 0;

        Company::query()->where('status', 'active')->where('payment_ask', true)->each(function (Company $company) use (&$sent) {
            try {
                $time = CarbonImmutable::now($company->timezone ?: config('app.timezone'))->format('H:i');
                if ($time >= substr((string) $company->payment_ask_time, 0, 5) && $time < self::LAST_TIME) {
                    $sent += $this->ask($company);
                }
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $sent;
    }

    /**
     * Un message par client (ses colis du jour réunis), pour les courses avec un montant à payer.
     */
    public function ask(Company $company): int
    {
        if (! $this->enabled($company)) {
            return 0;
        }

        $today = $this->day->today($company)->toDateString();
        $orders = Order::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('status', OrderStatus::values(self::NOT_OUT_YET))
            ->where('return_requested', false)
            ->where('is_shipping', false)
            ->where('cod_amount', '>', 0)
            ->whereNull('payment_choice_asked_at')
            ->where(fn ($q) => $q->whereNull('delivery_scheduled_date')->orWhereDate('delivery_scheduled_date', '<=', $today))
            ->with('merchant')
            ->orderBy('id')
            ->get();

        $sent = 0;
        foreach ($orders->groupBy(fn (Order $o) => PhoneNumber::normalize($o->recipient_phone) ?? '') as $phone => $group) {
            Order::withoutGlobalScopes()->whereKey($group->modelKeys())->update(['payment_choice_asked_at' => now()]);
            if ($phone === '') {
                continue;
            }

            /** @var Order $first */
            $first = $group->first();
            $shops = $group->map(fn (Order $o) => $o->merchant?->business_name)->filter()->unique()->values();
            $message = $this->messenger->toRecipient($first, self::EVENT, WhatsAppTemplate::DeliveryToday, [
                $first->recipient_name ?: 'cher client',
                $shops->isEmpty() ? 'votre vendeur' : $shops->take(2)->implode(' et ').($shops->count() > 2 ? ' (et autres)' : ''),
                $company->name,
                Money::format((int) $group->sum('cod_amount')),
            ]);
            $sent += $message ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Réponse du client sur WhatsApp : « Mobile money », « Espèces » (bouton ou mots), ou « 1 » / « 2 » juste après la
     * question. Renvoie la réponse à lui envoyer, ou false quand le message ne concerne pas ce sujet.
     */
    public function handleWhatsApp(Company $company, string $phone, ?string $text): string|false
    {
        $text = trim((string) $text);
        if ($text === '' || mb_strlen($text) > 60) {
            return false;
        }

        $orders = $this->asked($company, $phone);
        if ($orders->isEmpty()) {
            return false;
        }

        $choice = $this->parse($text);
        if ($choice === null && in_array($text, ['1', '2'], true)
            && OutboundMessage::forCompany($company->id)->where('to', $phone)->latest('id')->value('event') === self::EVENT) {
            $choice = $text === '1' ? self::MOBILE_MONEY : self::CASH;
        }
        if ($choice === null) {
            return false;
        }

        foreach ($orders as $order) {
            if ($order->payment_choice !== $choice) {
                $order->forceFill(['payment_choice' => $choice, 'payment_choice_at' => now()])->save();
                $this->journal->record($order, null, OrderEventType::Note, [
                    'note' => 'Le client a répondu sur WhatsApp : il paiera '.($choice === self::CASH ? 'en espèces' : 'par mobile money').'.',
                    'meta' => ['payment_choice' => $choice],
                    // Affaire entre le client et le livreur : pas de notification à l'e-commerçant
                    'visible_to_merchant' => false,
                ]);
            }
        }

        $amount = Money::format((int) $orders->sum('cod_amount'));

        return $choice === self::CASH
            ? "C'est noté 👍 Merci de préparer le montant exact : {$amount}. Le livreur n'a pas toujours la monnaie. À tout à l'heure !"
            : "Parfait 👍 Pensez à avoir {$amount} sur votre compte mobile money (Wave, Orange Money…). Vous payez à la livraison, seulement après avoir vu le colis. À tout à l'heure !";
    }

    /**
     * Ce que ce client choisit d'habitude chez cette entreprise (sa dernière réponse), pour une course sans réponse.
     */
    public function usual(Order $order): ?string
    {
        return Order::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->where('recipient_phone', $order->recipient_phone)
            ->where('id', '!=', $order->id)
            ->whereNotNull('payment_choice')
            ->latest('payment_choice_at')
            ->value('payment_choice');
    }

    /**
     * Courses de ce numéro à qui la question a été posée récemment et qui ne sont pas encore payées.
     *
     * @return Collection<int, Order>
     */
    private function asked(Company $company, string $phone): Collection
    {
        return Order::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('payment_choice_asked_at', '>=', now()->subHours(self::ANSWER_HOURS))
            ->whereIn('status', OrderStatus::values([...self::NOT_OUT_YET, OrderStatus::OutForDelivery]))
            ->get()
            ->filter(fn (Order $o) => PhoneNumber::normalize($o->recipient_phone) === $phone)
            ->values();
    }

    private function parse(string $text): ?string
    {
        $t = Str::of($text)->lower()->ascii()->replaceMatches('/[^a-z0-9 ]+/', ' ')->squish()->toString();

        return match (true) {
            (bool) preg_match('/\b(mobile|money|wave|orange|om|momo|mtn|moov|electronique)\b/', $t) => self::MOBILE_MONEY,
            (bool) preg_match('/\b(especes?|cash|liquide|main a main|billets?)\b/', $t) => self::CASH,
            default => null,
        };
    }
}
