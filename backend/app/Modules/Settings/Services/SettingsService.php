<?php

namespace App\Modules\Settings\Services;

use App\Modules\Settings\Models\Setting;

/**
 * Paramètres de la structure active, par groupe.
 * Une valeur absente prend la valeur de départ : un nouveau paramètre ajouté
 * plus tard s'applique donc aussi aux structures existantes.
 */
class SettingsService
{
    /** Valeurs de départ (modifiables par l'administrateur de chaque structure). */
    public const DEFAULTS = [
        'rates' => [
            'vat' => 18.0,                 // TVA, %
            'registration' => 3.0,         // frais d'enregistrement, %
            'registration_base' => 'HTVA', // base de calcul : HTVA ou TTC
            'retention' => 5.0,            // retenue de garantie, %
            'retention_months' => 12,      // durée avant restitution
            'penalty_per_day' => 0.1,      // pénalité de retard, % par jour
            'penalty_cap' => 10.0,         // plafond des pénalités, %
        ],
        'numbering' => [
            'mode' => 'yearly',            // yearly : PF-2026-001 ; continuous : PF-001
            'proforma_prefix' => 'PF',
            'invoice_prefix' => 'FAC',
            'delivery_prefix' => 'BL',
            'digits' => 3,
        ],
        'documents' => [
            'place' => 'Ouagadougou',      // lieu affiché avant la date
            'delivery_note_prices' => false,
            'warranty_months' => 12,       // engagement de garantie de l'offre technique
        ],
        // Alertes de la cloche, comme dans la maquette : chacune s'active et a son délai.
        'alerts' => [
            'deposit_on' => true,
            'deposit_days' => 7,           // avant la date limite de dépôt
            'bond_on' => true,
            'bond_expiry_days' => 10,      // avant expiration d'une caution
            'piece_on' => true,
            'piece_expiry_days' => 15,     // avant expiration d'une pièce administrative
            'execution_on' => true,
            'execution_end_days' => 15,    // avant la fin d'exécution
            'validation_on' => true,       // dépenses, enregistrements, encaissements à valider (immédiat)
            'payment_on' => true,
            'payment_late_days' => 60,     // facture non payée après ce délai
            'retention_on' => true,
            'retention_days' => 30,        // avant la date de restitution de la retenue de garantie
            'repayment_on' => true,
            'repayment_days' => 15,        // avant l'échéance de remboursement d'un prêt ou préfinancement
        ],
    ];

    /** Règles de validation par champ (groupe.clé). */
    public const RULES = [
        'rates.vat' => ['numeric', 'min:0', 'max:100'],
        'rates.registration' => ['numeric', 'min:0', 'max:100'],
        'rates.registration_base' => ['in:HTVA,TTC'],
        'rates.retention' => ['numeric', 'min:0', 'max:100'],
        'rates.retention_months' => ['integer', 'min:0', 'max:120'],
        'rates.penalty_per_day' => ['numeric', 'min:0', 'max:100'],
        'rates.penalty_cap' => ['numeric', 'min:0', 'max:100'],
        'numbering.mode' => ['in:yearly,continuous'],
        'numbering.proforma_prefix' => ['string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        'numbering.invoice_prefix' => ['string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        'numbering.delivery_prefix' => ['string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        'numbering.digits' => ['integer', 'min:2', 'max:6'],
        'documents.place' => ['string', 'max:80'],
        'documents.delivery_note_prices' => ['boolean'],
        'documents.warranty_months' => ['integer', 'min:0', 'max:120'],
        'alerts.deposit_on' => ['boolean'],
        'alerts.deposit_days' => ['integer', 'min:0', 'max:365'],
        'alerts.bond_on' => ['boolean'],
        'alerts.bond_expiry_days' => ['integer', 'min:0', 'max:365'],
        'alerts.piece_on' => ['boolean'],
        'alerts.piece_expiry_days' => ['integer', 'min:0', 'max:365'],
        'alerts.execution_on' => ['boolean'],
        'alerts.execution_end_days' => ['integer', 'min:0', 'max:365'],
        'alerts.validation_on' => ['boolean'],
        'alerts.repayment_on' => ['boolean'],
        'alerts.repayment_days' => ['integer', 'min:0', 'max:365'],
        'alerts.payment_on' => ['boolean'],
        'alerts.payment_late_days' => ['integer', 'min:0', 'max:365'],
        'alerts.retention_on' => ['boolean'],
        'alerts.retention_days' => ['integer', 'min:0', 'max:365'],
    ];

    public const LABELS = [
        'rates.vat' => 'TVA',
        'rates.registration' => "taux d'enregistrement",
        'rates.registration_base' => "base de l'enregistrement",
        'rates.retention' => 'retenue de garantie',
        'rates.retention_months' => 'durée de la retenue',
        'rates.penalty_per_day' => 'pénalité par jour',
        'rates.penalty_cap' => 'plafond des pénalités',
        'numbering.mode' => 'mode de numérotation',
        'numbering.proforma_prefix' => 'préfixe des proformas',
        'numbering.invoice_prefix' => 'préfixe des factures',
        'numbering.delivery_prefix' => 'préfixe des bordereaux de livraison',
        'numbering.digits' => 'nombre de chiffres',
        'documents.place' => 'lieu',
        'documents.warranty_months' => 'durée de garantie',
        'alerts.deposit_days' => 'délai avant le dépôt',
        'alerts.bond_expiry_days' => "délai avant l'expiration d'une caution",
        'alerts.piece_expiry_days' => "délai avant l'expiration d'une pièce",
        'alerts.execution_end_days' => "délai avant la fin d'exécution",
        'alerts.payment_late_days' => 'délai de paiement',
        'alerts.retention_days' => 'délai avant la restitution de la retenue',
    ];

    /** Tous les paramètres de la structure active. */
    public function all(): array
    {
        $stored = Setting::query()->pluck('value', 'group');
        $result = [];

        foreach (self::DEFAULTS as $group => $defaults) {
            $result[$group] = array_merge($defaults, array_intersect_key($stored[$group] ?? [], $defaults));
        }

        return $result;
    }

    /** Une valeur, par exemple get('rates.vat'). */
    public function get(string $key): mixed
    {
        [$group, $name] = explode('.', $key, 2);

        return $this->all()[$group][$name] ?? null;
    }

    /** Enregistre les valeurs fournies (déjà validées) ; les autres sont conservées. */
    public function update(array $values): array
    {
        $current = $this->all();

        foreach ($values as $group => $entries) {
            if (! isset(self::DEFAULTS[$group]) || ! is_array($entries)) {
                continue;
            }
            $merged = array_merge($current[$group], array_intersect_key($entries, self::DEFAULTS[$group]));
            Setting::updateOrCreate(['group' => $group], ['value' => $this->cast($group, $merged)]);
        }

        return $this->all();
    }

    /** Garde le type des valeurs de départ (nombre, entier, booléen, texte). */
    private function cast(string $group, array $values): array
    {
        foreach ($values as $key => $value) {
            $default = self::DEFAULTS[$group][$key];
            $values[$key] = match (true) {
                is_bool($default) => (bool) $value,
                is_int($default) => (int) $value,
                is_float($default) => (float) $value,
                default => (string) $value,
            };
        }

        return $values;
    }
}
