<?php

namespace App\Modules\Documents\Services;

use App\Modules\Administrative\Models\Litigation;
use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Administrative\Services\AdminPieceOverview;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\MarketDocument;
use App\Modules\Documents\Models\MarketDocumentFile;
use App\Modules\Documents\Support\DocumentCatalog;
use App\Modules\Documents\Support\NumberToWords;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketItem;
use App\Modules\Markets\Models\MarketLot;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use App\Modules\Settings\Models\Salutation;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Produit les documents d'un marché : lettres (modèle + champs) et tableaux (articles, personnel…).
 * Chaque document est une « section » ; une offre complète en assemble plusieurs.
 */
class DocumentRenderer
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    private Carbon $date;

    public function __construct(private CurrentStructure $current, private SettingsService $settings) {}

    /**
     * @return array{title: string, sections: array<int, array>}
     */
    private ?int $deliveryId = null;

    public function render(Market $market, string $type, ?int $lotId = null, ?int $staffId = null, ?string $date = null, ?int $deliveryId = null): array
    {
        $this->deliveryId = $deliveryId;
        $def = DocumentCatalog::get($type) ?? abort(404, 'Document inconnu.');
        $this->date = $date ? Carbon::parse($date) : Carbon::today();
        $market->loadMissing(['authority', 'procedureType', 'lots.items', 'bond.bank', 'bond.salutation']);

        $sections = match ($type) {
            'offre_financiere' => $this->lots($market, $lotId)->flatMap(fn (MarketLot $l) => array_map(
                fn ($t) => $this->section($market, $t, $l, null), ['soumission', 'bpu', 'bpf', 'bpc']))->all(),
            'offre_technique' => $this->technical($market),
            default => $this->single($market, $type, $def, $lotId, $staffId),
        };

        return ['title' => $def['title'], 'sections' => array_values($sections)];
    }

    /** Valeurs des champs {{…}} pour un marché (et un lot ou un employé). */
    public function values(Market $market, ?MarketLot $lot = null, ?StaffMember $staff = null): array
    {
        $s = $this->current->get();
        $a = $market->authority;
        $bond = $market->bond;
        $procedure = $market->procedureType?->name ?? 'Demande de prix';
        $procMin = mb_strtolower(mb_substr($procedure, 0, 1)).mb_substr($procedure, 1);
        $avis = preg_match('/^[aeiouyéèh]/iu', $procMin) ? "Avis d’{$procMin}" : "Avis de {$procMin}";
        $offer = $lot ? $market->amounts($lot->totalHt())['offer'] : $market->amounts($market->totalHt())['offer'];
        $warranty = (int) $this->settings->get('documents.warranty_months');
        preg_match('/(19|20)\d{2}/', (string) $s->rccm, $year);

        return [
            'ville' => $this->settings->get('documents.place') ?: ($s->city ?: 'Ouagadougou'),
            'date' => $this->date->format('d/m/Y'),
            'structure_nom' => $s->name,
            'structure_sigle' => $s->acronym ?: $s->name,
            'structure_rccm' => $s->rccm,
            'structure_ifu' => $s->ifu,
            'structure_annee_rccm' => $year[0] ?? '',
            'structure_adresse' => trim(implode(', ', array_filter([$s->address, $s->city]))),
            'structure_telephone' => $s->phone,
            'structure_email' => $s->email,
            'structure_compte' => $s->bank_account,
            'signataire_nom' => $s->signatory_name,
            'signataire_fonction' => $s->signatory_title ?: 'Directeur Général',
            'signataire_naissance' => $this->longDate($s->signatory_birth_date),
            'signataire_lieu_naissance' => $s->signatory_birth_place,
            'signataire_cnib' => $s->signatory_id_number,
            'marche_intitule' => $market->title,
            'marche_reference' => $market->notice_reference,
            'marche_date_avis' => $market->notice_date?->format('d/m/Y'),
            'marche_revue' => $market->review,
            'marche_financement' => $market->funding_source,
            'delai_execution' => $market->execution_days ? "{$market->execution_days} jours" : null,
            'procedure' => $procedure,
            'procedure_min' => $procMin,
            'avis_libelle' => $avis,
            'avis_libelle_min' => mb_strtolower(mb_substr($avis, 0, 1)).mb_substr($avis, 1),
            'autorite_nom' => $a?->name,
            'autorite_sigle' => $a?->acronym ?: $a?->name,
            'autorite_ville' => $a?->city,
            'lot_intitule' => $lot ? $this->lotLabel($market, $lot, false) : $market->title,
            'montant' => $this->money($offer),
            'montant_lettres' => NumberToWords::capitalized($offer),
            'mode' => $market->amounts_mode,
            'mode_long' => $market->amounts_mode === 'TTC' ? 'TTC' : 'Hors TVA',
            'additifs' => $market->additives,
            'rabais' => $market->discount,
            'garantie_mois' => str_pad((string) $warranty, 2, '0', STR_PAD_LEFT),
            'garantie_mois_lettres' => NumberToWords::convert($warranty),
            'banque' => $bond?->bank?->name,
            'formule_appel' => $bond?->salutation?->name ?: 'Monsieur le Directeur',
            'caution_montant' => $this->money($bond?->amount ?? $market->bond_amount),
            'caution_montant_lettres' => NumberToWords::capitalized($bond?->amount ?? $market->bond_amount ?? 0),
            'caution_delai_depot' => $bond?->deposit_deadline?->format('d/m/Y') ?? $market->deposit_deadline?->format('d/m/Y'),
            'caution_validite' => $bond?->validity,
            'employe_nom' => $staff?->full_name,
            'employe_naissance' => $this->longDate($staff?->birth_date),
            'employe_lieu_naissance' => $staff?->birth_place,
            'employe_poste' => $staff?->position,
            'employe_embauche_annee' => $staff?->hired_at?->format('Y'),
            ...$this->dispatchValues($market, $procMin),
        ];
    }

    /** Champs du bordereau d'envoi des pièces administratives (étape 6). */
    private function dispatchValues(Market $market, string $procMin): array
    {
        $market->loadMissing(['adminPieces', 'lots']);
        $salutation = $market->dispatch_salutation_id
            ? Salutation::find($market->dispatch_salutation_id)?->name : null;
        $lots = $market->lots->count() > 1 ? $market->lots->map(fn ($l) => $this->lotShort($l))->all() : [];
        $numbers = array_map(fn ($l) => preg_replace('/^lot\s*/i', '', $l), $lots);
        $last = array_pop($numbers);

        return [
            'bordereau_destinataire' => $market->dispatch_recipient ?: MarketPresenter::defaultRecipient($market),
            'bordereau_formule' => $salutation ?: 'Monsieur le Directeur',
            'a_procedure' => (preg_match('/^[aeiouyéèh]/iu', $procMin) ? 'à l’' : 'à la ').$procMin,
            'marche_numero' => $market->notice_reference
                ? (preg_match('/^\s*n\s*[°º o]/iu', $market->notice_reference) ? $market->notice_reference : 'N°'.$market->notice_reference) : null,
            'lots_mention' => $lots ? ' pour les lots '.($numbers ? implode(', ', $numbers).' et ' : '').$last : '',
            'pieces_tableau' => $this->piecesTable($market),
        ];
    }

    /** Tableau des pièces incluses dans l'envoi, dans l'ordre des paramètres. */
    private function piecesTable(Market $market): string
    {
        $mine = $market->adminPieces->keyBy('admin_piece_type_id');
        $rows = collect(app(AdminPieceOverview::class)->rows())
            ->filter(fn ($r) => $mine->get($r['type']['id'])?->included ?? true)
            ->values();
        if ($rows->isEmpty()) {
            return '<p class="missing">[Aucune pièce cochée à l’étape « Dossier administratif »]</p>';
        }

        $body = $rows->map(function ($r, $i) use ($mine) {
            $t = $r['type'];
            $name = str_contains(mb_strtoupper($t['name']), mb_strtoupper($t['code'])) ? e($t['name']) : e($t['name']).' <b>('.e($t['code']).')</b>';
            $copies = $mine->get($t['id'])?->copies ?? 1;

            return '<tr><td class="c">'.($i + 1).'</td><td>'.$name.'</td><td class="c">'.$copies.'</td></tr>';
        })->implode('');

        return '<table class="doc-table"><thead><tr><th style="width:8%">N°</th><th>Désignation des pièces</th><th style="width:24%">Nombre d’exemplaires</th></tr></thead><tbody>'
            .$body.'</tbody></table>';
    }

    /** Remplace les champs ; un champ vide reste visible entre crochets pour être complété. */
    public function fill(string $body, array $values): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($values) {
            $value = $values[$m[1]] ?? null;

            if (in_array($m[1], DocumentCatalog::BLOCK_FIELDS, true) && $value) {
                return (string) $value;   // bloc HTML produit par le logiciel (tableau)
            }
            if ($m[1] === 'lots_mention') {
                return e((string) $value);   // vide quand le marché n'a qu'un lot
            }

            return ($value === null || $value === '')
                ? '<span class="missing">['.e($m[1]).']</span>'
                : e((string) $value);
        }, $body);
    }

    /** Modèle à utiliser : celui de la procédure du marché, sinon celui par défaut du type. */
    public function template(Market $market, string $type): ?DocumentTemplate
    {
        $all = DocumentTemplate::where('type', $type)->orderByDesc('is_default')->orderBy('id')->get();

        return $all->firstWhere('procedure_type_id', $market->procedure_type_id) ?? $all->firstWhere('is_default', true) ?? $all->first();
    }

    // ---------------------------------------------------------------- sections

    private function single(Market $market, string $type, array $def, ?int $lotId, ?int $staffId): array
    {
        return match ($def['scope']) {
            'lot' => [$this->section($market, $type, $this->lots($market, $lotId)->first(), null)],
            'staff' => $this->staff($staffId)->map(fn ($p) => $this->section($market, $type, null, $p))->all()
                ?: [$this->empty($type, 'Aucun membre du personnel actif : ajoutez-le dans Paramètres › Personnel.')],
            default => [$this->section($market, $type, null, null)],
        };
    }

    /** Pièces cochées à l'étape 4, dans l'ordre d'assemblage. */
    private function technical(Market $market): array
    {
        $sections = [];
        foreach ($market->technical_pieces ?? [] as $piece) {
            $type = DocumentCatalog::TECHNICAL[$piece] ?? null;
            if ($type) {
                array_push($sections, ...$this->single($market, $type, DocumentCatalog::get($type), null, null));
            }
        }

        return $sections ?: [$this->empty('offre_technique', "Aucune pièce cochée à l'étape « Offre technique ».")];
    }

    private function section(Market $market, string $type, ?MarketLot $lot, ?StaffMember $staff): array
    {
        $def = DocumentCatalog::get($type);
        $values = $this->values($market, $lot, $staff);
        $scope = $lot?->id ?? $staff?->id;
        $base = [
            'type' => $type,
            'title' => $def['title'].($lot && $market->lots->count() > 1 ? ' — '.$this->lotShort($lot) : '').($staff ? ' — '.$staff->full_name : ''),
            'lot_id' => $lot?->id,
            'staff_id' => $staff?->id,
            'kind' => $def['kind'],
            'sign' => $def['sign'],
        ];

        // Document fourni par l'utilisateur : il remplace le document généré.
        if (DocumentCatalog::replaceable($type)) {
            $own = MarketDocumentFile::with('file')->where('market_id', $market->id)->where('type', $type)->where('scope_id', $scope)->first();
            if ($own?->file) {
                $base['file'] = $own->file->only(['id', 'url', 'mime', 'original_name', 'size']);
            }
        }

        if ($def['kind'] === 'letter') {
            $saved = MarketDocument::where('market_id', $market->id)->where('type', $type)->where('scope_id', $scope)->first();
            $template = $this->template($market, $type);
            $body = $saved?->body ?? $template?->body ?? DocumentCatalog::defaultBody($type);

            return $base + [
                'html' => $this->fill($body, $values),
                'letter' => [
                    'body' => $body,
                    'values' => array_map(fn ($v) => $v === null ? null : (string) $v,
                        array_merge($values, array_fill_keys(array_intersect(DocumentCatalog::BLOCK_FIELDS, array_keys($values)), '[tableau des pièces]'))),
                    'saved' => (bool) $saved,
                    'template_id' => $saved?->document_template_id ?? $template?->id,
                ],
            ];
        }

        return $base + ['html' => $this->table($market, $type, $lot, $staff, $values)];
    }

    private function empty(string $type, string $message): array
    {
        return ['type' => $type, 'title' => DocumentCatalog::get($type)['title'], 'kind' => 'table', 'sign' => false,
            'lot_id' => null, 'staff_id' => null, 'html' => '<p class="missing">'.e($message).'</p>'];
    }

    // ---------------------------------------------------------------- tableaux

    private function table(Market $m, string $type, ?MarketLot $lot, ?StaffMember $staff, array $v): string
    {
        return match ($type) {
            'bpu' => $this->meta($v).'<h1 class="title">BORDEREAU DES PRIX UNITAIRES</h1>'.$this->lotLine($m, $lot).$this->bpu($lot),
            'bpf' => $this->meta($v).'<h1 class="title">BORDEREAU DES PRIX POUR LES FOURNITURES</h1>'.$this->lotLine($m, $lot).$this->priced($m, $lot, false),
            'bpc' => $this->meta($v).'<h1 class="title">BORDEREAU DES PRIX POUR LES FOURNITURES ET CALENDRIER DE RÉALISATION</h1>'.$this->lotLine($m, $lot).$this->priced($m, $lot, true),
            'garde' => $this->cover($m, $v),
            'qualification_infos' => $this->qualification($m, $v),
            'personnel' => $this->meta($v).'<h1 class="title">PERSONNEL</h1>'.$this->personnel(),
            'fournitures' => $this->meta($v).'<h1 class="title">LISTE DES FOURNITURES ET CALENDRIER DE LIVRAISON</h1>'
                .$m->lots->map(fn ($l) => $this->lotLine($m, $l).$this->supplies($m, $l))->implode(''),
            'specifications' => $this->meta($v).'<h1 class="title">RÉSUMÉ DES SPÉCIFICATIONS TECHNIQUES</h1>'
                .$m->lots->map(fn ($l) => $this->lotLine($m, $l).$this->specs($l))->implode(''),
            'cv' => $this->cv($staff),
            'proforma' => $this->invoice($m, $v, 'FACTURE PROFORMA', 'facture proforma', $m->proforma_number, $m->proforma_date),
            'facture' => $m->invoice_number
                ? $this->invoice($m, $v, 'FACTURE', 'facture', $m->invoice_number, $m->invoice_date)
                : '<p class="missing">Générez d’abord la facture définitive à l’étape 11.</p>',
            'livraison' => $this->deliveryNote($m, $v),
        };
    }

    /**
     * Bordereau de livraison : quantités commandées (attribuées), livrées par ce bordereau et reste à livrer ;
     * prix affichés si le paramètre « Bordereau de livraison avec prix » est activé ; deux cadres de signature.
     */
    private function deliveryNote(Market $m, array $v): string
    {
        $m->loadMissing('deliveries.lines');
        $delivery = $this->deliveryId ? $m->deliveries->firstWhere('id', $this->deliveryId) : $m->deliveries->last();
        if (! $delivery) {
            return '<p class="missing">Aucune livraison enregistrée : saisissez-la à l’étape 11.</p>';
        }
        $prices = (bool) $this->settings->get('documents.delivery_note_prices');
        $before = [];
        foreach ($m->deliveries as $d) {
            if ($d->id === $delivery->id) {
                break;
            }
            foreach ($d->lines as $l) {
                $before[$l->market_item_id] = ($before[$l->market_item_id] ?? 0) + $l->quantity;
            }
        }
        $now = $delivery->lines->pluck('quantity', 'market_item_id');
        $a = $m->authority;
        $n = 0;
        $total = 0;
        $cols = $prices ? 8 : 6;
        $multi = $m->wonLots()->count() > 1;
        $rows = $m->wonLots()->map(function (MarketLot $lot) use ($m, $multi, $before, $now, $prices, $cols, &$n, &$total) {
            $lines = $lot->items->map(function (MarketItem $i) use ($before, $now, $prices, &$n, &$total) {
                $ordered = $i->awardedQuantity();
                $qty = (float) ($now[$i->id] ?? 0);
                $left = $ordered - ($before[$i->id] ?? 0) - $qty;
                if ($qty <= 0 && $left <= 0) {
                    return '';
                }
                $n++;
                $line = (int) round($qty * $i->awardedUnitPrice());
                $total += $line;

                return '<tr'.($qty <= 0 ? ' class="dn-none"' : '').'><td class="c">'.$n.'</td><td>'.e($i->designation).'</td><td class="c">'.e((string) $i->unit).'</td>'
                    .'<td class="c">'.$this->qty($ordered).'</td><td class="c"><b>'.$this->qty($qty).'</b></td><td class="c">'.($left > 0 ? $this->qty($left) : '—').'</td>'
                    .($prices ? '<td class="r">'.$this->money($i->awardedUnitPrice()).'</td><td class="r">'.$this->money($line).'</td>' : '').'</tr>';
            })->implode('');

            return ($multi && $lines ? '<tr class="inv-lot"><td colspan="'.$cols.'">'.$this->lotLabel($m, $lot, true).'</td></tr>' : '').$lines;
        })->implode('');

        $s = $this->current->get();
        $place = $delivery->place ?: ($a->city ?: $a->name);

        return '<div class="inv dn">'
            .'<div class="inv-head"><div class="inv-title"><span>BORDEREAU DE LIVRAISON</span><b>N° '.e($delivery->number).'</b></div>'
            .'<div class="inv-meta"><div><span>Date</span><b>'.e($delivery->delivered_on->format('d/m/Y')).'</b></div>'
            .'<div><span>Lieu</span><b>'.e($place).'</b></div></div></div>'
            .'<div class="inv-parties"><div class="inv-box"><span class="inv-label">Destinataire</span><b>'.e($a->name).($a->acronym ? ' ('.e($a->acronym).')' : '').'</b>'
            .($a->city ? '<span>'.e($a->city).'</span>' : '').'</div>'
            .'<div class="inv-box"><span class="inv-label">Objet</span><b>'.e($m->title).'</b>'
            .($m->notice_reference ? '<span>'.e($v['avis_libelle']).' '.e($m->notice_reference).'</span>' : '')
            .($m->service_order_on ? '<span>Ordre de service du '.e($m->service_order_on->format('d/m/Y')).'</span>' : '')
            .($m->proforma_number ? '<span>Proforma '.e($m->proforma_number).'</span>' : '').'</div></div>'
            .'<table class="inv-table dn-table"><thead><tr><th style="width:6%">N°</th><th>Désignation</th><th style="width:15%">Conditionnement</th>'
            .'<th style="width:11%">Commandé</th><th style="width:11%">Livré</th><th style="width:11%">Reste</th>'
            .($prices ? '<th style="width:12%">Prix unit.</th><th style="width:13%">Montant</th>' : '').'</tr></thead>'
            .'<tbody>'.($rows ?: $this->emptyRow($cols)).'</tbody></table>'
            .($prices ? '<div class="inv-totals"><div class="inv-net"><span>Valeur livrée (HTVA)</span><b>'.$this->money($total).' FCFA</b></div></div>' : '')
            .'<div class="dn-signs"><div><span class="inv-label">Le fournisseur</span><b>'.e($s->acronym ?: $s->name).'</b>'
            .'<span>'.e($s->signatory_name ?? '').'</span></div>'
            .'<div><span class="inv-label">Le réceptionnaire</span><b>'.e($delivery->receiver ?? '').'</b><span>Nom, date, signature et cachet</span></div></div>'
            .'</div>';
    }

    /**
     * Facture (proforma, puis définitive en partie 8) : contenu du modèle du client
     * (N°, Doit, Objet, désignation, quantité, conditionnement, prix, montant arrêté en lettres),
     * mise en page soignée aux couleurs de la structure.
     */
    private function invoice(Market $m, array $v, string $title, string $word, ?string $number, ?Carbon $date): string
    {
        $won = $m->wonLots();
        if (! $number || $won->isEmpty()) {
            return '<p class="missing">Générez d’abord la facture proforma à l’étape 7 (au moins un lot retenu).</p>';
        }
        $s = $this->current->get();
        $a = $m->authority;
        $multi = $won->count() > 1;
        $n = 0;
        $rows = $won->map(function (MarketLot $lot) use ($m, $multi, &$n) {
            $head = $multi ? '<tr class="inv-lot"><td colspan="6">'.$this->lotLabel($m, $lot, true).'</td></tr>' : '';

            return $head.$lot->items->map(function (MarketItem $i) use (&$n) {
                $n++;

                return '<tr><td class="c">'.$n.'</td><td>'.e($i->designation).'</td><td class="c">'.$this->qty($i->awardedQuantity())
                    .'</td><td class="c">'.e((string) $i->unit).'</td><td class="r">'.$this->money($i->awardedUnitPrice())
                    .'</td><td class="r">'.$this->money($i->awardedTotal()).'</td></tr>';
            })->implode('');
        })->implode('');

        $t = $m->amounts($m->awardedHt());
        $vatLabel = rtrim(rtrim(number_format($t['vat_rate'], 2, ',', ''), '0'), ',');
        $totals = '<div class="inv-totals"><div><span>Montant total HTVA</span><b>'.$this->money($t['ht']).'</b></div>'
            .($m->amounts_mode === 'TTC'
                ? '<div><span>TVA '.$vatLabel.' %</span><b>'.$this->money($t['vat']).'</b></div><div class="inv-net"><span>Montant total TTC</span><b>'.$this->money($t['ttc']).' FCFA</b></div>'
                : '<div class="inv-net"><span>Net à payer (HTVA)</span><b>'.$this->money($t['ht']).' FCFA</b></div>')
            .'</div>';

        $bank = $s->bank_account ? '<div class="inv-pay"><b>Règlement</b><span>Par virement ou chèque à l’ordre de '.e($s->name).' — '.e($s->bank_account).'</span></div>' : '';

        return '<div class="inv">'
            .'<div class="inv-head"><div class="inv-title"><span>'.e($title).'</span><b>N° '.e($number).'</b></div>'
            .'<div class="inv-meta"><div><span>Date</span><b>'.e(($date ?? $this->date)->format('d/m/Y')).'</b></div>'
            .'<div><span>Lieu</span><b>'.e($v['ville']).'</b></div></div></div>'
            .'<div class="inv-parties"><div class="inv-box"><span class="inv-label">Doit</span><b>'.e($a->name).($a->acronym ? ' ('.e($a->acronym).')' : '').'</b>'
            .($a->city ? '<span>'.e($a->city).'</span>' : '').'</div>'
            .'<div class="inv-box"><span class="inv-label">Objet</span><b>'.e($m->title).'</b>'
            .($m->notice_reference ? '<span>'.e($v['avis_libelle']).' '.e($m->notice_reference).'</span>' : '').'</div></div>'
            .'<table class="inv-table"><thead><tr><th style="width:6%">N°</th><th>Désignation</th><th style="width:10%">Quantité</th>'
            .'<th style="width:16%">Conditionnement</th><th style="width:15%">Prix unitaire (HTVA)</th><th style="width:16%">Prix total (HTVA)</th></tr></thead>'
            .'<tbody>'.($rows ?: $this->emptyRow(6)).'</tbody></table>'
            .$totals
            .'<p class="inv-words">Arrêtée la présente '.e($word).' à la somme de : <b>'.e(NumberToWords::convert($t['offer'])).' ('.$this->money($t['offer']).') francs CFA '
            .($m->amounts_mode === 'TTC' ? 'TTC' : 'hors TVA').'</b>.</p>'
            .$bank.'</div>';
    }

    private function meta(array $v): string
    {
        return '<p class="right">'.e($v['ville']).', le '.e($v['date']).'<br>'.e($v['avis_libelle']).' : <b>'
            .e((string) $v['marche_reference']).($v['marche_date_avis'] ? ' du '.e($v['marche_date_avis']) : '').'</b></p>';
    }

    private function lotLine(Market $m, ?MarketLot $lot): string
    {
        return $lot ? '<p class="lot-line">'.$this->lotLabel($m, $lot, true).'</p>' : '';
    }

    private function bpu(MarketLot $lot): string
    {
        $rows = $lot->items->values()->map(fn (MarketItem $i, $k) => '<tr><td class="c">'.($k + 1).'</td><td>'.e($i->designation).'</td><td class="c">'
            .e((string) $i->origin).'</td><td class="c">'.e(NumberToWords::capitalized($i->unit_price)).'</td><td class="r">'.$this->money($i->unit_price).'</td></tr>')->implode('');

        return '<table class="doc-table"><thead><tr><th rowspan="2" style="width:6%">N°</th><th rowspan="2">Désignation</th><th rowspan="2" style="width:14%">Pays d’origine</th>'
            .'<th colspan="2">Prix unitaires hors TVA (FCFA)</th></tr><tr><th style="width:26%">En lettres</th><th style="width:14%">En chiffres</th></tr></thead><tbody>'
            .($rows ?: $this->emptyRow(5)).'</tbody></table>';
    }

    /** Bordereaux des prix pour les fournitures (et calendrier de réalisation) ; délai fusionné s'il est le même partout. */
    private function priced(Market $m, MarketLot $lot, bool $calendar): string
    {
        $items = $lot->items->values();
        $delay = fn (MarketItem $i) => trim(($i->delivery_time ?? '').($calendar ? ' au '.($i->delivery_place ?: ($m->authority?->acronym ?: $m->authority?->name)) : ''));
        $same = $items->isNotEmpty() && $items->map($delay)->unique()->count() === 1;
        $rows = $items->map(function (MarketItem $i, $k) use ($same, $delay, $items) {
            $cell = $same ? ($k === 0 ? '<td class="c" rowspan="'.$items->count().'">'.e($delay($i)).'</td>' : '') : '<td class="c">'.e($delay($i)).'</td>';

            return '<tr><td class="c">'.($k + 1).'</td><td>'.e($i->designation).'</td>'.$cell.'<td class="c">'.$this->qty($i->quantity)
                .'</td><td class="r">'.$this->money($i->unit_price).'</td><td class="r">'.$this->money($i->totalHt()).'</td></tr>';
        })->implode('');

        $t = $m->amounts($lot->totalHt());
        $totals = '<tr class="total"><td colspan="5">Montant total HTVA</td><td class="r">'.$this->money($t['ht']).'</td></tr>';
        if ($m->amounts_mode === 'TTC') {
            $totals .= '<tr class="total"><td colspan="5">TVA '.rtrim(rtrim(number_format($t['vat_rate'], 2, ',', ''), '0'), ',').' %</td><td class="r">'.$this->money($t['vat']).'</td></tr>'
                .'<tr class="total"><td colspan="5">Montant total TTC</td><td class="r">'.$this->money($t['ttc']).'</td></tr>';
        }
        $head = $calendar ? 'Date de livraison (délais) au lieu de réalisation' : 'Date de livraison (délais)';

        return '<table class="doc-table"><thead><tr><th style="width:7%">N° article</th><th>Désignation</th><th style="width:15%">'.$head
            .'</th><th style="width:11%">Quantité (nombre d’unités)</th><th style="width:13%">Prix unitaire HTVA</th><th style="width:15%">Prix total par article HTVA</th></tr></thead><tbody>'
            .($rows ?: $this->emptyRow(6)).$totals.'</tbody></table>'
            .'<p class="justify"><b>Arrêté le présent bordereau à la somme de '.e(NumberToWords::convert($t['offer'])).' ('.$this->money($t['offer']).') Francs CFA '
            .($m->amounts_mode === 'TTC' ? 'TTC' : 'Hors TVA').'.</b></p>';
    }

    private function supplies(Market $m, MarketLot $lot): string
    {
        $site = $m->authority?->acronym ?: $m->authority?->name;
        $rows = $lot->items->values()->map(fn (MarketItem $i, $k) => '<tr><td class="c">'.($k + 1).'</td><td>'.e($i->designation).'</td><td class="c">'.e((string) $i->unit)
            .'</td><td class="c">'.$this->qty($i->quantity).'</td><td class="c">'.e($i->delivery_place ?: (string) $site).'</td><td class="c">'.e((string) $i->delivery_earliest)
            .'</td><td class="c">'.e((string) $i->delivery_latest).'</td><td class="c">'.e((string) $i->delivery_time).'</td></tr>')->implode('');

        return '<table class="doc-table small"><thead><tr><th rowspan="2" style="width:5%">N°</th><th rowspan="2">Désignation</th><th rowspan="2" style="width:10%">Unité</th>'
            .'<th rowspan="2" style="width:9%">Quantité</th><th rowspan="2" style="width:13%">Site (projet) ou destination finale</th><th colspan="3">Date de livraison</th></tr>'
            .'<tr><th style="width:11%">Au plus tôt</th><th style="width:11%">Au plus tard</th><th style="width:12%">Offerte par le soumissionnaire</th></tr></thead><tbody>'
            .($rows ?: $this->emptyRow(8)).'</tbody></table>';
    }

    private function specs(MarketLot $lot): string
    {
        $rows = $lot->items->values()->map(fn (MarketItem $i, $k) => '<tr><td class="c">'.($k + 1).'</td><td><b>'.e($i->designation).'</b></td><td>'
            .nl2br(e((string) $i->requested_spec)).'</td><td>'.nl2br(e((string) $i->proposed_spec)).'</td></tr>')->implode('');

        return '<table class="doc-table small"><thead><tr><th style="width:5%">N°</th><th style="width:20%">Désignation</th><th>Spécifications techniques demandées</th>'
            .'<th>Spécifications techniques proposées</th></tr></thead><tbody>'.($rows ?: $this->emptyRow(4)).'</tbody></table>';
    }

    private function cover(Market $m, array $v): string
    {
        $proc = mb_strtoupper((string) $v['procedure']);
        $lots = $m->lots->map(fn ($l) => '<p class="center lot-line">'.$this->lotLabel($m, $l, true).'</p>')->implode('');

        return '<div class="cover"><div class="cover-box"><div>DOSSIER DE '.e($proc).' POUR '.e(mb_strtoupper($m->title)).'</div></div>'
            .'<p class="center"><b>'.e((string) $v['procedure']).' N° : '.e((string) $v['marche_reference']).'</b></p>'
            .'<p class="center"><b>Émis le : '.e((string) $v['marche_date_avis']).($m->review ? ' (Revue des marchés publics : '.e($m->review).')' : '').'</b></p>'
            .'<p class="center"><b>Autorité contractante : '.e((string) $v['autorite_sigle']).'</b></p>'
            .($m->funding_source ? '<p class="center big">Financement : '.e($m->funding_source).'</p>' : '')
            .$lots.'<p class="center cover-by"><b>Soumissionnaire : '.e((string) $v['structure_nom']).'</b></p></div>';
    }

    private function qualification(Market $m, array $v): string
    {
        $neant = fn (int $cols) => '<tr>'.str_repeat('<td class="c">NÉANT</td>', $cols).'</tr>';
        $ongoing = Market::with('authority')->whereIn('status', ['gagne', 'en_execution', 'paiement'])->where('id', '!=', $m->id)->get()
            ->map(fn (Market $x) => '<tr><td>'.e($x->title).'</td><td>'.e($x->authority->name.($x->authority->city ? ', '.$x->authority->city : ''))
                .'</td><td>'.e(MarketSteps::STATUSES[$x->status]).'</td><td class="r">'.$this->money($x->amounts($x->totalHt())['offer']).'</td></tr>')->implode('');
        $disputes = Litigation::where('closed', false)->get()
            ->map(fn ($l) => '<tr><td>'.e($l->opponent).'</td><td>'.e((string) $l->cause).'</td><td class="r">'.($l->amount ? $this->money($l->amount) : '—').'</td></tr>')->implode('');

        return $this->meta($v).'<h1 class="title">MARCHÉS D’ÉQUIPEMENTS ET SERVICES CONNEXES</h1>'
            .'<p>Nom du Soumissionnaire : <b>'.e($v['structure_nom']).'</b></p>'
            .'<p class="justify small">Les renseignements obligatoires donnés par le soumissionnaire dans les pages qui suivent seront utilisés pour la vérification de la qualification et de la capacité du soumissionnaire. Ces renseignements ne seront pas inclus dans le marché.</p>'
            .'<table class="doc-table"><tbody><tr><th rowspan="3" style="width:32%">1.1 Constitution ou situation juridique du soumissionnaire</th><td>'.e($v['structure_nom']).'</td></tr>'
            .'<tr><td>Lieu d’enregistrement : BURKINA FASO</td></tr><tr><td>Principal lieu d’activités : '.e(mb_strtoupper((string) ($this->current->get()->city ?: $v['ville']))).'</td></tr>'
            .'<tr><th>Procuration du signataire de l’offre</th><td>'.e((string) $v['signataire_nom']).'</td></tr></tbody></table>'
            .'<h3>1.2 Marchés en cours d’exécution</h3><table class="doc-table small"><thead><tr><th>Objet du marché</th><th>Nom du client et adresse complète</th><th>Avancement</th><th>Montant du marché</th></tr></thead><tbody>'
            .($ongoing ?: $neant(4)).'</tbody></table>'
            .'<h3>1.3 Marchés résiliés au cours des douze (12) derniers mois</h3><table class="doc-table small"><thead><tr><th>Objet du marché et pays</th><th>Nom du client et adresse complète</th><th>Année de résiliation, motifs</th><th>Montant du marché</th></tr></thead><tbody>'
            .$neant(4).'</tbody></table><p class="small"><b>N.B.</b> La rétention de l’information est assimilée à une fraude et sanctionnée comme telle.</p>'
            .'<h3>1.4 Litiges en cours impliquant le soumissionnaire</h3><table class="doc-table small"><thead><tr><th>Autre(s) partie(s)</th><th>Cause du litige</th><th>Montant impliqué</th></tr></thead><tbody>'
            .($disputes ?: $neant(3)).'</tbody></table>';
    }

    private function personnel(): string
    {
        $rows = $this->staff(null)->values()->map(fn (StaffMember $p, $k) => '<tr><td class="c">'.($k + 1).'</td><td>'.e(mb_strtoupper((string) $p->position)).'</td><td>'
            .e(mb_strtoupper((string) $p->qualification)).'</td><td class="c">'.($p->years_experience !== null ? e($p->years_experience.' ANS') : '—').'</td><td class="c">—</td></tr>')->implode('');

        return '<table class="doc-table"><thead><tr><th style="width:6%">N°</th><th>Postes</th><th>Qualifications</th><th style="width:16%">Expérience globale dans le domaine (années)</th>'
            .'<th style="width:16%">Expérience dans des positions similaires</th></tr></thead><tbody>'.($rows ?: $this->emptyRow(5)).'</tbody></table>';
    }

    private function cv(StaffMember $p): string
    {
        $s = $this->current->get();
        $row = fn (string $k, ?string $v) => '<tr><th style="width:34%">'.e($k).'</th><td>'.nl2br(e((string) $v)).'</td></tr>';

        return '<h1 class="title">CURRICULUM VITAE DU PERSONNEL PROPOSÉ</h1><table class="doc-table">'
            .$row('Poste proposé', $p->position).$row('Nom de l’employeur', $s->name)
            .$row('Nom', $p->full_name).$row('Date et lieu de naissance', trim($this->longDate($p->birth_date).($p->birth_place ? ' à '.$p->birth_place : '')))
            .$row('Qualifications professionnelles', $p->qualification).$row('Expérience (années)', $p->years_experience !== null ? (string) $p->years_experience : null)
            .$row('Date d’embauche', $p->hired_at?->format('d/m/Y')).$row('Parcours professionnel', $p->career)
            .'</table>';
    }

    // ---------------------------------------------------------------- utilitaires

    /** @return Collection<int, MarketLot> */
    private function lots(Market $m, ?int $lotId): Collection
    {
        $lots = $lotId ? $m->lots->where('id', $lotId)->values() : $m->lots;
        abort_if($lots->isEmpty(), 404, 'Lot introuvable.');

        return $lots;
    }

    /** Personnel proposé : un membre précis, sinon tout le personnel actif. */
    private function staff(?int $id): Collection
    {
        return StaffMember::query()->where('active', true)->when($id, fn ($q) => $q->where('id', $id))->orderBy('id')->get();
    }

    /** « Lot unique : Acquisition de… » ou « Lot 1 : consommables… ». */
    private function lotLabel(Market $m, MarketLot $lot, bool $html): string
    {
        [$head, $rest] = str_contains($lot->name, ':')
            ? array_map('trim', explode(':', $lot->name, 2))
            : [$lot->name, $m->title];

        return $html ? '<b><i><u>'.e($head).'</u></i></b> : <i>'.e($rest).'</i>' : "{$head} : {$rest}";
    }

    private function lotShort(MarketLot $lot): string
    {
        return trim(explode(':', $lot->name)[0]);
    }

    private function money(int|float|null $n): string
    {
        return $n === null ? '' : number_format((float) $n, 0, ',', "\u{00A0}");
    }

    private function qty(float $q): string
    {
        return fmod($q, 1.0) === 0.0 ? number_format($q, 0, ',', "\u{00A0}") : rtrim(rtrim(number_format($q, 2, ',', "\u{00A0}"), '0'), ',');
    }

    private function longDate(?Carbon $d): ?string
    {
        return $d ? $d->format('d').' '.self::MONTHS[$d->month - 1].' '.$d->format('Y') : null;
    }

    private function emptyRow(int $cols): string
    {
        return '<tr><td colspan="'.$cols.'" class="c missing">Aucun article</td></tr>';
    }
}
