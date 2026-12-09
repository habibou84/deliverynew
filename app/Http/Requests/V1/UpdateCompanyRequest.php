<?php

namespace App\Http\Requests\V1;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Rules\PhoneNumber;
use App\Services\Orders\Reschedules;
use App\Support\PhoneNumber as Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        if (! $this->user()->can('update', $company)) {
            return false;
        }

        // Statut, adresse (slug), formule et essai : gérés par le super administrateur
        if ($this->hasAny(['status', 'slug', 'plan_id', 'must_choose_plan', 'trial_ends_at'])) {
            return $this->user()->can('changeStatus', $company);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', ...Company::slugRules($this->route('company'))],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'phone' => ['sometimes', 'nullable', 'string', new PhoneNumber],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'auto_confirm_orders' => ['sometimes', 'boolean'],
            'validation_mode' => ['sometimes', 'in:manual,auto,rules'],
            'merchant_edit_approval' => ['sometimes', 'in:never,price,always'],
            'relay_required' => ['sometimes', 'boolean'],
            'relays_enabled' => ['sometimes', 'boolean'],
            'default_max_attempts' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'require_delivery_code' => ['sometimes', 'boolean'],
            'offline_courier_actions' => ['sometimes', 'boolean'],
            'return_confirmation' => ['sometimes', 'boolean'],
            'parcel_self_drop' => ['sometimes', 'boolean'],
            'return_fee_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'field_alert_reminder_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'parcel_hold_alert_hours' => ['sometimes', 'integer', 'min:0', 'max:168'],
            // Argent gardé par un livreur : délai (0 = pas d'alerte), plafond (vide = aucun), rappel au livreur
            'cash_alert_hours' => ['sometimes', 'integer', 'min:0', 'max:336'],
            'cash_alert_amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'cash_alert_courier' => ['sometimes', 'boolean'],
            'cash_close_reminder_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'cash_close_summary' => ['sometimes', 'boolean'],
            'pickup_mission_custody' => ['sometimes', 'in:keep,depot,choose'],
            'depot_closes_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'merchant_signup' => ['sometimes', 'boolean'],
            'merchant_signup_verify' => ['sometimes', 'boolean'],
            'weekly_report' => ['sometimes', 'boolean'],
            'pickup_assign_alert_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            // Heure limite du jour (HH:MM, heure de l'entreprise) ; vide = aucune
            'daily_cutoff_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'delivery_assign_alert_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            // Ramassages confiés selon le planning : off, trial (essai), on
            'auto_pickup' => ['sometimes', 'in:off,trial,on'],
            'mission_acceptance' => ['sometimes', 'in:choose,report,auto'],
            'auto_delivery' => ['sometimes', 'in:off,trial,on'],
            'auto_delivery_max_cod' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'same_courier_delivery' => ['sometimes', 'boolean'],
            // Chemin retour : colis récupérés en fin de tournée et livrés en rentrant
            'return_trips' => ['sometimes', 'in:off,trial,on'],
            'return_trips_remaining' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'return_trips_min_parcels' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'return_trips_max_parcels' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'cutoff_by_day' => ['sometimes', 'nullable', 'array'],
            'cutoff_by_day.*' => ['nullable', 'date_format:H:i'],
            // Conseil d'ouverture ou de fermeture de la journée
            'day_advice' => ['sometimes', 'array:enabled,min_couriers,seen_minutes,margin_minutes'],
            'day_advice.enabled' => ['sometimes', 'boolean'],
            'day_advice.min_couriers' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'day_advice.seen_minutes' => ['sometimes', 'integer', 'min:5', 'max:240'],
            'day_advice.margin_minutes' => ['sometimes', 'integer', 'min:30', 'max:300'],
            'unreachable_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'late_pickup_alert_minutes' => ['sometimes', 'integer', 'min:0', 'max:600'],
            // Colis pas ramassés à leur date : message du soir aux e-commerçants
            'reschedule_evening' => ['sometimes', 'boolean'],
            'reschedule_evening_time' => ['sometimes', 'date_format:H:i'],
            'reschedule_channel' => ['sometimes', Rule::in(Reschedules::CHANNELS)],
            'reschedule_no_answer' => ['sometimes', Rule::in(Reschedules::NO_ANSWER)],
            // Confirmation du client le matin : heure du message (l'interrupteur est dans WhatsApp › Messages automatiques)
            'payment_ask_time' => ['sometimes', 'date_format:H:i', 'before:19:00'],
            // Paiement Wave à la porte : lien marchand Wave de l'agence
            'wave_door_link' => ['sometimes', 'nullable', 'string', 'max:500', 'starts_with:https://'],
            // Paiement à la porte par Orange Money : numéro qui reçoit, frais ajoutés au montant demandé (en %)
            'orange_door_number' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[\d ]{8,20}$/'],
            'orange_door_fee_percent' => ['sometimes', 'numeric', 'min:0', 'max:5'],
            'courier_available_alert' => ['sometimes', 'boolean'],
            'directory_listed' => ['sometimes', 'boolean'],
            'directory_pitch' => ['sometimes', 'nullable', 'string', 'max:240'],
            'status' => ['sometimes', 'required', new Enum(CompanyStatus::class)],
            // Vide = sans formule (aucune limite)
            'plan_id' => ['sometimes', 'nullable', 'integer', 'exists:plans,id'],
            // Sans formule : l'entreprise choisit la sienne (sinon illimité)
            'must_choose_plan' => ['sometimes', 'boolean'],
            'trial_ends_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nom',
            'orange_door_number' => 'numéro Orange Money',
            'orange_door_fee_percent' => 'frais Orange Money',
            'phone' => 'téléphone',
            'address' => 'adresse',
            'status' => 'statut',
            'daily_cutoff_time' => 'heure limite du jour',
            'pickup_mission_custody' => 'colis après une mission ramassage',
            'depot_closes_at' => 'heure de fermeture du dépôt',
            'cash_close_reminder_at' => 'heure du rappel de clôture',
            'auto_pickup' => 'ramassage automatique',
            'mission_acceptance' => 'acceptation des missions',
            'auto_delivery' => 'livraison automatique',
            'auto_delivery_max_cod' => 'plafond du montant à encaisser',
            'same_courier_delivery' => 'même livreur du ramassage à la livraison',
            'return_trips' => 'chemin retour',
            'return_trips_remaining' => 'livraisons restantes qui lancent le retour',
            'return_trips_min_parcels' => 'colis au minimum pour le retour',
            'return_trips_max_parcels' => 'colis retour au maximum par livreur',
            'cutoff_by_day' => 'heure limite par jour',
            'day_advice.min_couriers' => 'nombre de livreurs libres',
            'day_advice.seen_minutes' => 'dernier signe de vie',
            'day_advice.margin_minutes' => 'marge avant la fermeture du dépôt',
            'unreachable_minutes' => 'délai livreur injoignable',
            'late_pickup_alert_minutes' => 'alerte ramassage pas commencé',
            'courier_available_alert' => 'alerte livreur libre',
            'directory_listed' => 'annuaire',
            'directory_pitch' => 'présentation dans l\'annuaire',
            'plan_id' => 'formule',
            'trial_ends_at' => 'fin de l\'essai',
        ];
    }
}
