<?php

namespace App\Modules\Orders\Services;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Support\NumberToWords;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderDelivery;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Settings\Services\SettingsService;

/**
 * Documents d'une commande privée : proforma (devis), bordereau de livraison, facture.
 * Même mise en page que ceux des marchés publics (classes « inv »), même numérotation.
 */
class OrderDocuments
{
    public const DOCUMENTS = [
        'proforma' => ['title' => 'Facture proforma', 'step' => 'proforma', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'livraison' => ['title' => 'Bordereau de livraison', 'step' => 'livraison', 'kind' => 'table', 'scope' => 'delivery', 'sign' => false],
        'facture' => ['title' => 'Facture', 'step' => 'facture', 'kind' => 'table', 'scope' => null, 'sign' => true],
    ];

    public function __construct(private CurrentStructure $current, private SettingsService $settings) {}

    public function place(): string
    {
        return $this->settings->get('documents.place') ?: ($this->current->get()->city ?: 'Ouagadougou');
    }

    public function render(Order $order, string $type, ?int $deliveryId): array
    {
        $def = self::DOCUMENTS[$type] ?? abort(404, 'Document inconnu.');
        $order->loadMissing(['client', 'lines', 'deliveries.lines']);
        $html = match ($type) {
            'proforma' => $order->proforma_number
                ? $this->invoice($order, 'FACTURE PROFORMA', 'facture proforma', $order->proforma_number, $order->proforma_date?->format('d/m/Y'))
                : '<p class="missing">Générez d’abord la facture proforma.</p>',
            'facture' => $order->invoice_number
                ? $this->invoice($order, 'FACTURE', 'facture', $order->invoice_number, $order->invoice_date?->format('d/m/Y'))
                : '<p class="missing">Générez d’abord la facture (après la livraison).</p>',
            'livraison' => $this->deliveryNote($order, $deliveryId),
        };

        return ['title' => $def['title'], 'sections' => [[
            'type' => $type, 'title' => $def['title'], 'lot_id' => null, 'staff_id' => null, 'kind' => $def['kind'], 'sign' => $def['sign'], 'html' => $html,
        ]]];
    }

    private function parties(Order $o, string $label, string $object, array $objectLines): string
    {
        $c = $o->client;
        $lines = array_filter([$c->contact_name, $c->address, $c->phone, $c->ifu ? 'IFU : '.$c->ifu : null]);

        return '<div class="inv-parties"><div class="inv-box"><span class="inv-label">'.e($label).'</span><b>'.e($c->name).'</b>'
            .implode('', array_map(fn ($l) => '<span>'.e($l).'</span>', $lines)).'</div>'
            .'<div class="inv-box"><span class="inv-label">Objet</span><b>'.e($object).'</b>'
            .implode('', array_map(fn ($l) => '<span>'.e($l).'</span>', array_filter($objectLines))).'</div></div>';
    }

    private function head(string $title, string $number, ?string $date): string
    {
        return '<div class="inv-head"><div class="inv-title"><span>'.e($title).'</span><b>N° '.e($number).'</b></div>'
            .'<div class="inv-meta"><div><span>Date</span><b>'.e($date ?? now()->format('d/m/Y')).'</b></div>'
            .'<div><span>Lieu</span><b>'.e($this->place()).'</b></div></div></div>';
    }

    private function invoice(Order $o, string $title, string $word, string $number, ?string $date): string
    {
        $a = $o->amounts();
        $rows = $o->lines->values()->map(fn (OrderLine $l, $k) => '<tr><td class="c">'.($k + 1).'</td><td>'.e($l->printedName()).'</td><td class="c">'.$this->qty($l->quantity)
            .'</td><td class="c">'.e((string) $l->unit).'</td><td class="r">'.$this->money($l->unit_price).'</td><td class="r">'.$this->money($l->total()).'</td></tr>')->implode('');
        $vatLabel = rtrim(rtrim(number_format($a['vat_rate'], 2, ',', ''), '0'), ',');
        $discountLabel = $o->discount_type === 'percent' ? 'Remise ('.rtrim(rtrim(number_format((float) $o->discount_value, 2, ',', ''), '0'), ',').' %)' : 'Remise';
        $totals = '<div class="inv-totals">'
            .($a['discount'] ? '<div><span>Sous-total HTVA</span><b>'.$this->money($a['subtotal']).'</b></div><div><span>'.$discountLabel.'</span><b>− '.$this->money($a['discount']).'</b></div>' : '')
            .'<div><span>Montant total HTVA</span><b>'.$this->money($a['ht']).'</b></div>'
            .($o->amounts_mode === 'TTC'
                ? '<div><span>TVA '.$vatLabel.' %</span><b>'.$this->money($a['vat']).'</b></div><div class="inv-net"><span>Montant total TTC</span><b>'.$this->money($a['total']).' FCFA</b></div>'
                : '<div class="inv-net"><span>Net à payer (HTVA)</span><b>'.$this->money($a['total']).' FCFA</b></div>')
            .'</div>';
        $s = $this->current->get();
        $bank = $s->bank_account ? '<div class="inv-pay"><b>Règlement</b><span>Par virement ou chèque à l’ordre de '.e($s->name).' — '.e($s->bank_account).'</span></div>' : '';

        return '<div class="inv">'.$this->head($title, $number, $date)
            .$this->parties($o, 'Doit', 'Fourniture de produits', [
                $o->client_reference ? 'Bon de commande n° '.$o->client_reference : null,
                $title === 'FACTURE' && $o->proforma_number ? 'Proforma '.$o->proforma_number : null,
            ])
            .'<table class="inv-table"><thead><tr><th style="width:6%">N°</th><th>Désignation</th><th style="width:10%">Quantité</th>'
            .'<th style="width:16%">Conditionnement</th><th style="width:15%">Prix unitaire (HTVA)</th><th style="width:16%">Prix total (HTVA)</th></tr></thead>'
            .'<tbody>'.($rows ?: '<tr><td colspan="6">&nbsp;</td></tr>').'</tbody></table>'.$totals
            .'<p class="inv-words">Arrêtée la présente '.e($word).' à la somme de : <b>'.e(NumberToWords::convert($a['total'])).' ('.$this->money($a['total']).') francs CFA '
            .($o->amounts_mode === 'TTC' ? 'TTC' : 'hors TVA').'</b>.</p>'.$bank.'</div>';
    }

    private function deliveryNote(Order $o, ?int $deliveryId): string
    {
        /** @var OrderDelivery|null $delivery */
        $delivery = $deliveryId ? $o->deliveries->firstWhere('id', $deliveryId) : $o->deliveries->last();
        if (! $delivery) {
            return '<p class="missing">Aucune livraison enregistrée pour cette commande.</p>';
        }
        $before = [];
        foreach ($o->deliveries as $d) {
            if ($d->id === $delivery->id) {
                break;
            }
            foreach ($d->lines as $l) {
                $before[$l->order_line_id] = ($before[$l->order_line_id] ?? 0) + $l->quantity;
            }
        }
        $now = $delivery->lines->pluck('quantity', 'order_line_id');
        $prices = (bool) $this->settings->get('documents.delivery_note_prices');
        $n = 0;
        $total = 0;
        $rows = $o->lines->map(function (OrderLine $l) use ($before, $now, $prices, &$n, &$total) {
            $qty = (float) ($now[$l->id] ?? 0);
            $left = $l->quantity - ($before[$l->id] ?? 0) - $qty;
            if ($qty <= 0 && $left <= 0) {
                return '';
            }
            $n++;
            $line = (int) round($qty * $l->unit_price);
            $total += $line;

            return '<tr'.($qty <= 0 ? ' class="dn-none"' : '').'><td class="c">'.$n.'</td><td>'.e($l->printedName()).'</td><td class="c">'.e((string) $l->unit).'</td>'
                .'<td class="c">'.$this->qty($l->quantity).'</td><td class="c"><b>'.$this->qty($qty).'</b></td><td class="c">'.($left > 0 ? $this->qty($left) : '—').'</td>'
                .($prices ? '<td class="r">'.$this->money($l->unit_price).'</td><td class="r">'.$this->money($line).'</td>' : '').'</tr>';
        })->implode('');
        $s = $this->current->get();

        return '<div class="inv dn">'.$this->head('BORDEREAU DE LIVRAISON', $delivery->number, $delivery->delivered_on->format('d/m/Y'))
            .$this->parties($o, 'Destinataire', 'Livraison de la commande du '.$o->ordered_on->format('d/m/Y'), [
                $o->client_reference ? 'Bon de commande n° '.$o->client_reference : null,
                $o->proforma_number ? 'Proforma '.$o->proforma_number : null,
                $delivery->place ? 'Lieu de livraison : '.$delivery->place : null,
            ])
            .'<table class="inv-table dn-table"><thead><tr><th style="width:6%">N°</th><th>Désignation</th><th style="width:15%">Conditionnement</th>'
            .'<th style="width:11%">Commandé</th><th style="width:11%">Livré</th><th style="width:11%">Reste</th>'
            .($prices ? '<th style="width:12%">Prix unit.</th><th style="width:13%">Montant</th>' : '').'</tr></thead><tbody>'.$rows.'</tbody></table>'
            .($prices ? '<div class="inv-totals"><div class="inv-net"><span>Valeur livrée (HTVA)</span><b>'.$this->money($total).' FCFA</b></div></div>' : '')
            .'<div class="dn-signs"><div><span class="inv-label">Le fournisseur</span><b>'.e($s->acronym ?: $s->name).'</b><span>'.e((string) $s->signatory_name).'</span></div>'
            .'<div><span class="inv-label">Le réceptionnaire</span><b>'.e((string) $delivery->receiver).'</b><span>Nom, date, signature et cachet</span></div></div></div>';
    }

    private function money(int|float $n): string
    {
        return number_format((float) $n, 0, ',', "\u{00A0}");
    }

    private function qty(float $q): string
    {
        return fmod($q, 1.0) === 0.0 ? number_format($q, 0, ',', "\u{00A0}") : rtrim(rtrim(number_format($q, 2, ',', "\u{00A0}"), '0'), ',');
    }
}
