<?php

namespace App\Modules\Markets\Services;

use App\Modules\Core\Support\Search;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketReceipt;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Partie « marchés publics » du tableau de bord et de la recherche globale. */
class MarketDashboard
{
    private const WON = ['gagne', 'en_execution', 'paiement', 'cloture'];

    /** @param  array{from: ?Carbon, to: Carbon}  $range */
    public function section(array $range): array
    {
        $markets = Market::with(['authority:id,name,acronym', 'lots.items', 'receipts', 'deliveries'])->get();
        $counts = $markets->countBy('status');

        // Gagnés et perdus sur la période : d'après la date de dépôt de l'offre.
        $inPeriod = $markets->filter(function (Market $m) use ($range) {
            $date = $m->submitted_at ?? $m->deposit_deadline;

            return $date && (! $range['from'] || $date->gte($range['from'])) && $date->lte($range['to']);
        });
        $won = $inPeriod->whereIn('status', self::WON)->count();
        $lost = $inPeriod->whereIn('status', ['perdu'])->count();

        $executing = $markets->whereIn('status', ['gagne', 'en_execution']);
        $late = $executing->filter(fn (Market $m) => ! $m->reception_pv_on && ($m->executionDaysLeft() ?? 0) < 0)->count();
        $unpaid = $markets->filter(fn (Market $m) => $m->invoice_number && ! $m->closed_at && $m->settlement()['remaining'] > 0)->count();

        $current = $markets->whereNotIn('status', ['perdu', 'cloture'])
            ->sortByDesc(fn (Market $m) => MarketSteps::index($m->current_step) * 100000 + $m->id)
            ->take(8)
            ->map(function (Market $m) {
                $i = MarketSteps::index($m->current_step);

                return [
                    'id' => $m->id,
                    'acronym' => $m->authority?->acronym ?: $m->authority?->name,
                    'title' => $m->title,
                    'step_number' => $i + 1,
                    'step_title' => MarketSteps::STEPS[$i]['title'],
                    'progress' => (int) round(count($m->completed_steps ?? []) / 11 * 100),
                    'status' => $m->status,
                    'status_label' => MarketSteps::STATUSES[$m->status] ?? $m->status,
                    'flag' => $this->flag($m),
                ];
            })->values();

        return [
            'preparation' => (int) ($counts['preparation'] ?? 0),
            'submitted' => (int) ($counts['soumis'] ?? 0),
            'awaiting_result' => (int) (($counts['resultat_attendu'] ?? 0) + ($counts['en_recours'] ?? 0)),
            'in_execution' => $executing->count(),
            'in_payment' => (int) ($counts['paiement'] ?? 0),
            'late' => $late,
            'won' => $won,
            'lost' => $lost,
            'success_rate' => $won + $lost ? (int) round($won / ($won + $lost) * 100) : null,
            'unpaid_invoices' => $unpaid,
            'pending_registrations' => Market::whereNotNull('registration_on')->whereNull('registration_validated_at')->count(),
            'pending_receipts' => MarketReceipt::whereHas('market')->whereNull('validated_at')->count(),
            'current' => $current,
        ];
    }

    /** Repère court : date de dépôt proche, exécution en cours ou en retard. */
    private function flag(Market $m): ?array
    {
        if ($m->status === 'preparation' && ($d = $m->depositDaysLeft()) !== null) {
            return ['tone' => $d < 0 ? 'red' : ($d <= 7 ? 'orange' : 'grey'), 'text' => $d < 0 ? 'Dépôt dépassé' : ($d === 0 ? "Dépôt aujourd'hui" : "Dépôt J-{$d}")];
        }
        if (! $m->reception_pv_on && ($d = $m->executionDaysLeft()) !== null && ! $m->isDone('execution')) {
            return ['tone' => $d < 0 ? 'red' : ($d <= 7 ? 'orange' : 'blue'), 'text' => $d < 0 ? 'Retard '.(-$d).' j' : "Exécution J-{$d}"];
        }

        return null;
    }

    public function search(string $q): array
    {
        $like = Search::like($q);

        return Market::with('authority:id,name,acronym')
            ->where(fn (Builder $w) => $w->where('title', 'like', $like)->orWhere('notice_reference', 'like', $like)
                ->orWhere('proforma_number', 'like', $like)->orWhere('invoice_number', 'like', $like)
                ->orWhereHas('authority', fn (Builder $a) => $a->where('name', 'like', $like)->orWhere('acronym', 'like', $like)))
            ->orderByDesc('id')->limit(6)->get()
            ->map(fn (Market $m) => [
                'type' => 'Marché public',
                'icon' => 'folder',
                'label' => $m->shortLabel(),
                'sub' => trim(($m->notice_reference ?? '').' · '.(MarketSteps::STATUSES[$m->status] ?? ''), ' ·'),
                'link' => "/marches/public/{$m->id}",
            ])->all();
    }
}
