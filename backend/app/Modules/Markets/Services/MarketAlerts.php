<?php

namespace App\Modules\Markets\Services;

use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Markets\Models\MarketReceipt;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Carbon;

/** Alertes de la cloche pour les marchés : date de dépôt proche, caution bientôt expirée. */
class MarketAlerts
{
    public function __construct(private SettingsService $settings) {}

    public function all(): array
    {
        return [
            ...$this->deposits(), ...$this->bonds(), ...$this->piecesToProvide(), ...$this->executions(), ...$this->registrations(),
            ...$this->receiptsToValidate(), ...$this->latePayments(), ...$this->retentions(), ...$this->repayments(),
            ...$this->paymentDossiers(),
        ];
    }

    /** Facture déposée, marché pas encore clôturé : pièces du dossier de paiement qui manquent. */
    private function paymentDossiers(): array
    {
        if (! $this->settings->get('alerts.payment_on')) {
            return [];
        }
        $presenter = app(MarketPresenter::class);

        return Market::with(['authority:id,name,acronym', 'files.file', 'deliveries.signedFile', 'receptionPvFile', 'contractFile'])
            ->whereNotNull('invoice_number')->whereNull('closed_at')
            ->get()
            ->map(function (Market $m) use ($presenter) {
                $pieces = $presenter->paymentDossier($m);
                $have = collect($pieces)->whereNotNull('file')->count();
                if ($have === count($pieces)) {
                    return null;
                }
                $who = $m->authority->acronym ?: $m->authority->name;

                return [
                    'key' => "markets.payment_dossier.{$m->id}",
                    'icon' => 'doc',
                    'tone' => 'amber',
                    'title' => "Dossier de paiement incomplet ({$have}/".count($pieces).") — {$who}",
                    'subtitle' => 'Manque : '.collect($pieces)->whereNull('file')->pluck('label')->map(fn ($l) => explode(' (', $l)[0])->implode(', '),
                    'link' => "/marches/public/{$m->id}/paiement",
                ];
            })->filter()->values()->all();
    }

    /** Encaissements saisis, à valider par l'administrateur avant d'être comptés. */
    private function receiptsToValidate(): array
    {
        if (! $this->settings->get('alerts.validation_on')) {
            return [];
        }

        return MarketReceipt::with('market.authority:id,name,acronym')->whereHas('market')->whereNull('validated_at')->orderBy('received_on')->get()
            ->map(fn (MarketReceipt $r) => [
                'key' => "markets.receipt.{$r->id}",
                'icon' => 'wallet',
                'tone' => 'blue',
                'admin_only' => true,
                'title' => 'Encaissement à valider — '.($r->market->authority->acronym ?: $r->market->authority->name),
                'subtitle' => number_format($r->amount, 0, ',', ' ').' FCFA · '.$r->mode.' du '.$r->received_on->format('d/m/Y'),
                'link' => "/marches/public/{$r->market_id}/paiement",
            ])->all();
    }

    /** Facture définitive non soldée après le délai réglé (60 jours par défaut). */
    private function latePayments(): array
    {
        if (! $this->settings->get('alerts.payment_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.payment_late_days');

        return Market::with(['authority:id,name,acronym', 'lots.items', 'receipts', 'deliveries'])
            ->whereNotNull('invoice_date')->whereNull('closed_at')
            ->whereDate('invoice_date', '<=', Carbon::today()->subDays($days))
            ->get()
            ->filter(fn (Market $m) => $m->settlement()['remaining'] > 0)
            ->map(function (Market $m) {
                $since = (int) $m->invoice_date->diffInDays(Carbon::today());

                return [
                    'key' => "markets.payment.{$m->id}",
                    'icon' => 'wallet',
                    'tone' => 'red',
                    'admin_only' => true,
                    'title' => "Paiement attendu depuis {$since} jours — ".($m->authority->acronym ?: $m->authority->name),
                    'subtitle' => "Facture {$m->invoice_number} · reste ".number_format($m->settlement()['remaining'], 0, ',', ' ').' FCFA',
                    'link' => "/marches/public/{$m->id}/paiement",
                ];
            })->values()->all();
    }

    /** Retenue de garantie : rappel avant la date de restitution (PV de réception + durée de garantie). */
    private function retentions(): array
    {
        if (! $this->settings->get('alerts.retention_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.retention_days');

        return Market::with(['authority:id,name,acronym', 'lots.items', 'receipts', 'deliveries'])
            ->whereNotNull('reception_pv_on')
            ->get()
            ->map(function (Market $m) use ($days) {
                $s = $m->settlement();
                if ($s['retention_remaining'] <= 0 || ! $s['retention_due_on']) {
                    return null;
                }
                $left = (int) Carbon::today()->diffInDays(Carbon::parse($s['retention_due_on']), false);
                if ($left > $days) {
                    return null;
                }

                return [
                    'key' => "markets.retention.{$m->id}",
                    'icon' => 'coins',
                    'tone' => $left < 0 ? 'orange' : 'green',
                    'admin_only' => true,
                    'title' => 'Retenue de garantie à réclamer — '.($m->authority->acronym ?: $m->authority->name),
                    'subtitle' => number_format($s['retention_remaining'], 0, ',', ' ').' FCFA · '
                        .($left < 0 ? 'restituable depuis le ' : 'restituable le ').Carbon::parse($s['retention_due_on'])->format('d/m/Y'),
                    'link' => "/marches/public/{$m->id}/paiement",
                ];
            })->filter()->values()->all();
    }

    /** Prêt ou préfinancement : rappel de l'échéance de remboursement. */
    private function repayments(): array
    {
        if (! $this->settings->get('alerts.repayment_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.repayment_days');

        return Market::with(['authority:id,name,acronym', 'fundingBank:id,name'])
            ->whereNotNull('funding_repayment_on')->whereNull('closed_at')
            ->whereDate('funding_repayment_on', '<=', Carbon::today()->addDays($days))
            ->whereDate('funding_repayment_on', '>=', Carbon::today()->subDays(30))
            ->get()
            ->map(function (Market $m) {
                $left = (int) Carbon::today()->diffInDays($m->funding_repayment_on, false);
                $who = $m->authority->acronym ?: $m->authority->name;

                return [
                    'key' => "markets.repayment.{$m->id}",
                    'icon' => 'building',
                    'tone' => $left < 0 ? 'red' : ($left <= 7 ? 'orange' : 'amber'),
                    'admin_only' => true,
                    'title' => $left < 0 ? "Remboursement échu — {$who}" : ($left === 0 ? "Remboursement aujourd'hui — {$who}" : "Remboursement dans {$left} jour(s) — {$who}"),
                    'subtitle' => ($m->fundingBank?->name ?? 'Banque').' · '.number_format((int) $m->funding_amount, 0, ',', ' ').' FCFA',
                    'link' => "/marches/public/{$m->id}/financement",
                ];
            })->all();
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

    /**
     * Après la soumission, les pièces administratives demandées par l'autorité :
     * rappel tant qu'elles ne sont pas toutes remises (cahier des charges v0.2).
     */
    private function piecesToProvide(): array
    {
        if (! $this->settings->get('alerts.piece_on')) {
            return [];
        }
        $required = AdminPieceType::where('active', true)->pluck('id');
        if ($required->isEmpty()) {
            return [];
        }

        return Market::with(['authority:id,name,acronym', 'adminPieces'])
            ->whereNotNull('pieces_deadline')
            ->whereIn('status', ['soumis', 'resultat_attendu'])
            ->get()
            ->map(function (Market $m) use ($required) {
                // Pièces retirées de l'envoi pour ce marché : pas de rappel.
                $excluded = $m->adminPieces->where('included', false)->pluck('admin_piece_type_id');
                $provided = $m->adminPieces->whereNotNull('provided_at')->pluck('admin_piece_type_id');
                $missing = $required->diff($excluded)->diff($provided)->count();
                if ($missing === 0) {
                    return null;
                }
                $left = (int) Carbon::today()->diffInDays($m->pieces_deadline, false);
                $who = $m->authority->acronym ?: $m->authority->name;

                return [
                    'key' => "markets.pieces.{$m->id}",
                    'icon' => 'idCard',
                    'tone' => $left < 0 ? 'red' : ($left <= 1 ? 'orange' : 'amber'),
                    'title' => "{$missing} pièce(s) administrative(s) à fournir — {$who}",
                    'subtitle' => $left < 0 ? 'Délai dépassé le '.$m->pieces_deadline->format('d/m/Y')
                        : ($left === 0 ? "À remettre aujourd'hui" : 'À remettre avant le '.$m->pieces_deadline->format('d/m/Y')),
                    'link' => "/marches/public/{$m->id}/administratif",
                ];
            })->filter()->values()->all();
    }

    /** Exécution : compte à rebours depuis l'ordre de service ; alerte au seuil (15 j par défaut), à J-7 et au dépassement. */
    private function executions(): array
    {
        if (! $this->settings->get('alerts.execution_on')) {
            return [];
        }
        $warn = (int) $this->settings->get('alerts.execution_end_days');

        return Market::with('authority:id,name,acronym')
            ->whereNotNull('service_order_on')->whereNotNull('execution_days')
            ->whereNotIn('status', ['perdu', 'cloture', 'paiement'])
            ->get()
            ->filter(fn (Market $m) => ! $m->isDone('execution') && $m->executionDaysLeft() <= $warn)
            ->map(function (Market $m) {
                $left = $m->executionDaysLeft();
                $who = $m->authority->acronym ?: $m->authority->name;

                return [
                    'key' => "markets.execution.{$m->id}",
                    'icon' => 'clock',
                    'tone' => $left < 0 ? 'red' : ($left <= 7 ? 'orange' : 'amber'),
                    'title' => $left < 0 ? 'Exécution en retard de '.(-$left)." jour(s) — {$who}"
                        : ($left === 0 ? "Fin d'exécution aujourd'hui — {$who}" : "Fin d'exécution dans {$left} jour(s) — {$who}"),
                    'subtitle' => 'Fin prévue le '.$m->executionEnd()->format('d/m/Y'),
                    'link' => "/marches/public/{$m->id}/".($m->isDone('contrat') && $m->isDone('enregistrement') ? 'execution' : 'contrat'),
                ];
            })->values()->all();
    }

    /** Enregistrements saisis en attente de la validation de l'administrateur. */
    private function registrations(): array
    {
        if (! $this->settings->get('alerts.validation_on')) {
            return [];
        }

        return Market::with('authority:id,name,acronym')
            ->whereNotNull('registration_on')->whereNull('registration_validated_at')
            ->get()
            ->map(fn (Market $m) => [
                'key' => "markets.registration.{$m->id}",
                'icon' => 'check',
                'tone' => 'blue',
                'admin_only' => true,
                'title' => 'Enregistrement à valider — '.($m->authority->acronym ?: $m->authority->name),
                'subtitle' => 'Étape 8 : '.number_format($m->registration()['total'], 0, ',', ' ').' FCFA',
                'link' => "/marches/public/{$m->id}/enregistrement",
            ])->all();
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
