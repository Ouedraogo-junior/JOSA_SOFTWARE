<?php

namespace App\Modules\Administrative\Services;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Services\SettingsService;

/**
 * Situation de chaque pièce exigée : la plus récente obtenue, ou « manquante ».
 * Sert à la page des pièces, aux alertes et, plus tard, au suivi après soumission (étape 5).
 */
class AdminPieceOverview
{
    public function __construct(private SettingsService $settings) {}

    public function warnDays(): int
    {
        return (int) $this->settings->get('alerts.piece_expiry_days');
    }

    public function rows(): array
    {
        $warn = $this->warnDays();
        $types = AdminPieceType::where('active', true)->orderBy('position')->orderBy('id')->get();
        $latest = CompanyAdminPiece::with('file')
            ->whereIn('admin_piece_type_id', $types->pluck('id'))
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->get()
            ->unique('admin_piece_type_id')
            ->keyBy('admin_piece_type_id');

        return $types->map(function (AdminPieceType $type) use ($latest, $warn) {
            $piece = $latest->get($type->id);

            return [
                'type' => $type->only(['id', 'code', 'name', 'validity_days', 'default_cost']),
                'piece' => $piece?->toArray(),
                ...($piece ? $piece->status($warn) : ['status' => 'manquante', 'days_left' => null]),
            ];
        })->values()->all();
    }

    /** Alertes de la cloche : pièces expirées, bientôt expirées ou manquantes. */
    public function alerts(): array
    {
        if (! $this->settings->get('alerts.piece_on')) {
            return [];
        }

        $alerts = [];
        foreach ($this->rows() as $row) {
            $code = $row['type']['code'];
            $alert = match ($row['status']) {
                'expiree' => ['tone' => 'red', 'title' => "{$code} expirée"],
                'manquante' => ['tone' => 'orange', 'title' => "{$code} manquante"],
                'expire_bientot' => ['tone' => 'amber', 'title' => $row['days_left'] === 0
                    ? "{$code} expire aujourd'hui"
                    : "{$code} expire dans {$row['days_left']} jour(s)"],
                default => null,
            };
            if ($alert) {
                $alerts[] = $alert + [
                    'key' => "pieces.{$row['type']['id']}", 'icon' => 'idCard',
                    'subtitle' => $row['type']['name'], 'link' => '/pieces-administratives',
                ];
            }
        }

        return $alerts;
    }
}
