<?php

namespace App\Modules\Documents\Support;

/**
 * Tableau des factures (proforma et définitive), commun aux marchés publics et aux commandes privées.
 * La désignation porte l'essentiel de l'information : elle reçoit toute la largeur laissée par les autres colonnes.
 */
class InvoiceTable
{
    public const COLUMNS = 7;

    /** @param string $rows lignes produites par row() et group() */
    public static function render(string $rows): string
    {
        return '<table class="inv-table"><thead><tr><th class="c" style="width:4%">N°</th><th>Désignation</th><th class="c" style="width:7%">Qté</th>'
            .'<th class="c" style="width:11%">Cond.</th><th class="c" style="width:10%">Délai de livraison</th>'
            .'<th class="r" style="width:11%">P.U. HTVA</th><th class="r" style="width:12%">Total HTVA</th></tr></thead>'
            .'<tbody>'.($rows ?: '<tr><td colspan="'.self::COLUMNS.'" class="c missing">Aucun article</td></tr>').'</tbody></table>';
    }

    /** Les montants et la quantité arrivent déjà mis en forme. */
    public static function row(int $n, string $designation, string $quantity, ?string $unit, ?string $delay, string $price, string $total): string
    {
        return '<tr><td class="c">'.$n.'</td><td>'.nl2br(e($designation)).'</td><td class="c">'.$quantity.'</td><td class="c">'.e((string) $unit).'</td>'
            .'<td class="c">'.e($delay ?: '—').'</td><td class="r">'.$price.'</td><td class="r">'.$total.'</td></tr>';
    }

    /** Ligne de titre d'un lot (HTML déjà échappé). */
    public static function group(string $html): string
    {
        return '<tr class="inv-lot"><td colspan="'.self::COLUMNS.'">'.$html.'</td></tr>';
    }
}
