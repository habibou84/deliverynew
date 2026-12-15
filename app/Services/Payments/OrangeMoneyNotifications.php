<?php

namespace App\Services\Payments;

use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;

/**
 * Lecture du SMS d'Orange Money Côte d'Ivoire qui annonce un transfert reçu :
 * « Transfert de 10100.00F recu de KONAN 0711662613. Ref :PP261207.1223.A55291. Solde : 16248.15F. … OMCI vous remercie. »
 */
class OrangeMoneyNotifications
{
    private const TIMEZONE = 'Africa/Abidjan';

    /** Numéros courts d'Orange Money Côte d'Ivoire qui envoient les SMS de transfert reçu (« +454 ») */
    private const SHORT_CODES = ['454'];

    /**
     * L'expéditeur du SMS est-il Orange Money : son numéro court (+454), ou un nom d'expéditeur (« OrangeMoney »,
     * « OMCI ») ? Un numéro de téléphone ordinaire n'est jamais accepté, même avec le même texte.
     */
    public static function fromOrange(?string $sender): bool
    {
        if ($sender === null) {
            return false;
        }
        if (in_array(preg_replace('/[\s+]/', '', $sender), self::SHORT_CODES, true)) {
            return true;
        }

        return preg_match('/orange|omci/i', $sender) === 1 && preg_match('/\d{6,}/', $sender) !== 1;
    }

    /**
     * @return array{name: string, phone: string, amount: int, paid_at: ?Carbon, ref: string}|null null : ce n'est pas un transfert reçu
     */
    public static function parse(string $text): ?array
    {
        $text = preg_replace('/[\x{00A0}\x{202F}\x{2009}]/u', ' ', $text) ?? $text;
        if (! preg_match('/Transfert\s+de\s+(?<amount>\d[\d ]*)(?:[.,](?<cents>\d{1,2}))?\s*F(?:CFA)?\s+re[cç]u\s+de\s+(?<name>.{0,120}?)\s*(?<phone>(?:\+?225\s?)?\d[\d ]{7,13}\d)\s*\.\s*Ref\s*:\s*(?<ref>[A-Z0-9]{2,6}\d{6}\.\d{4}\.[A-Z0-9]{4,12})/iu', $text, $m)) {
            return null;
        }
        $amount = (int) preg_replace('/\D/', '', $m['amount']);
        $phone = PhoneNumber::normalize($m['phone']);
        // Montant avec des centimes : pas un paiement de course
        if ($amount <= 0 || $phone === null || (int) ($m['cents'] ?? 0) !== 0) {
            return null;
        }

        // La référence porte la date et l'heure du transfert : PP + AAMMJJ . HHMM
        $paidAt = null;
        if (preg_match('/(\d{2})(\d{2})(\d{2})\.(\d{2})(\d{2})\./', $m['ref'], $d) && checkdate((int) $d[2], (int) $d[3], 2000 + (int) $d[1])
            && (int) $d[4] < 24 && (int) $d[5] < 60) {
            $paidAt = Carbon::create(2000 + (int) $d[1], (int) $d[2], (int) $d[3], (int) $d[4], (int) $d[5], 0, self::TIMEZONE)->utc();
        }

        return ['name' => trim($m['name']), 'phone' => $phone, 'amount' => $amount, 'paid_at' => $paidAt, 'ref' => strtoupper($m['ref'])];
    }
}
