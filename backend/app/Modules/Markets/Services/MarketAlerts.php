<?php

namespace App\Modules\Markets\Services;

use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Carbon;

/** Alertes de la cloche pour les marchés : date de dépôt proche, caution bientôt expirée. */
class MarketAlerts
{
    public function __construct(private SettingsService $settings) {}

    public function all(): array
    {
        return [...$this->deposits(), ...$this->bonds()];
    }

    private function deposits(): array
    {
        if (! $this->settings->get('alerts.deposit_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.deposit_days');

        return Market::with('authority:id,name,acronym')
            ->where('status', 'preparation')
            ->whereNotNull('deposit_deadline')
            ->whereDate('deposit_deadline', '<=', Carbon::today()->addDays($days))
            ->whereDate('deposit_deadline', '>=', Carbon::today()->subDays(30))
            ->orderBy('deposit_deadline')
            ->get()
            ->map(function (Market $m) {
                $left = $m->depositDaysLeft();
                $who = $m->authority->acronym ?: $m->authority->name;

                return [
                    'key' => "markets.deposit.{$m->id}",
                    'icon' => 'clock',
                    'tone' => $left < 0 ? 'red' : ($left <= 2 ? 'orange' : 'amber'),
                    'title' => match (true) {
                        $left < 0 => "Date de dépôt dépassée — {$who}",
                        $left === 0 => "Dépôt aujourd'hui — {$who}",
                        default => "Dépôt dans {$left} jour(s) — {$who}",
                    },
                    'subtitle' => mb_strimwidth($m->title, 0, 80, '…'),
                    'link' => "/marches/public/{$m->id}",
                ];
            })->all();
    }

    private function bonds(): array
    {
        if (! $this->settings->get('alerts.bond_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.bond_expiry_days');

        return MarketBond::with('market.authority:id,name,acronym')
            ->where('status', 'granted')
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', Carbon::today()->addDays($days))
            ->whereDate('expires_on', '>=', Carbon::today()->subDays(30))
            ->whereHas('market', fn ($q) => $q->whereNotIn('status', ['perdu', 'cloture']))
            ->orderBy('expires_on')
            ->get()
            ->map(function (MarketBond $b) {
                $left = (int) Carbon::today()->diffInDays($b->expires_on, false);
                $who = $b->market->authority->acronym ?: $b->market->authority->name;

                return [
                    'key' => "markets.bond.{$b->id}",
                    'icon' => 'shield',
                    'tone' => $left < 0 ? 'red' : 'amber',
                    'title' => $left < 0 ? "Caution expirée — {$who}" : ($left === 0 ? "Caution expire aujourd'hui — {$who}" : "Caution expire dans {$left} jour(s) — {$who}"),
                    'subtitle' => 'Caution de soumission',
                    'link' => "/marches/public/{$b->market_id}/caution",
                ];
            })->all();
    }
}
