<?php

namespace App\Modules\Documents\Services;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Numéros des proformas, factures et bordereaux de livraison (Paramètres › Taux et documents) :
 * « PF-2026-001 » (remise à zéro chaque année) ou « PF-001 » (suite continue).
 */
class DocumentNumbers
{
    private const PREFIX = ['proforma' => 'proforma_prefix', 'invoice' => 'invoice_prefix', 'delivery' => 'delivery_prefix'];

    public function __construct(private CurrentStructure $current, private SettingsService $settings) {}

    public function next(string $kind, ?int $year = null): string
    {
        $yearly = $this->settings->get('numbering.mode') === 'yearly';
        $year = $yearly ? ($year ?? (int) now()->format('Y')) : 0;
        $sid = $this->current->id();

        $n = DB::transaction(function () use ($sid, $kind, $year) {
            $row = DB::table('document_counters')->where(compact('kind', 'year') + ['structure_id' => $sid])->lockForUpdate()->first();
            if (! $row) {
                DB::table('document_counters')->insert(['structure_id' => $sid, 'kind' => $kind, 'year' => $year, 'last' => 1]);

                return 1;
            }
            DB::table('document_counters')->where('id', $row->id)->update(['last' => $row->last + 1]);

            return $row->last + 1;
        });

        $prefix = $this->settings->get('numbering.'.self::PREFIX[$kind]);
        $number = str_pad((string) $n, (int) $this->settings->get('numbering.digits'), '0', STR_PAD_LEFT);

        return implode('-', array_filter([$prefix, $yearly ? $year : null, $number]));
    }
}
