<?php

namespace App\Modules\Orders\Models;

use App\Modules\Catalog\Models\Client;
use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Commande d'un client (marché privé, cahier des charges section 6) :
 * proforma, confirmation, livraisons, facture, encaissements.
 */
class Order extends Model
{
    use BelongsToStructure;

    /** Statuts de la maquette, plus « Proforma envoyée » et « Annulée ». */
    public const STATUSES = [
        'brouillon' => 'Brouillon',
        'devis' => 'Proforma envoyée',
        'commandee' => 'Commandée',
        'livree' => 'Livrée',
        'facturee' => 'Facturée',
        'payee' => 'Payée',
        'annulee' => 'Annulée',
    ];

    protected $fillable = [
        'client_id', 'order_type', 'ordered_on', 'client_reference', 'amounts_mode', 'discount_type', 'discount_value', 'notes',
        'external', 'proforma_number', 'proforma_date', 'confirmed_on', 'confirmation_file_id', 'invoice_number', 'invoice_date',
        'cancelled_at', 'cancel_reason', 'status', 'created_by',
    ];

    protected $casts = [
        'ordered_on' => 'date:Y-m-d',
        'proforma_date' => 'date:Y-m-d',
        'confirmed_on' => 'date:Y-m-d',
        'invoice_date' => 'date:Y-m-d',
        'cancelled_at' => 'datetime',
        'discount_value' => 'float',
        'external' => 'array',
    ];

    protected $hidden = ['structure_id'];

    protected $attributes = ['order_type' => 'locale', 'amounts_mode' => 'HTVA', 'status' => 'brouillon'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('position')->orderBy('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(OrderDelivery::class)->orderBy('delivered_on')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(OrderReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    public function confirmationFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'confirmation_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function expenses(): MorphMany
    {
        return $this->morphMany(Expense::class, 'subject');
    }

    /**
     * Montants : sous-total HTVA − remise (en % ou en montant) = HTVA ; TVA si la commande est en TTC.
     * « total » est le montant à payer, dans le mode de la commande.
     */
    public function amounts(): array
    {
        $this->loadMissing('lines');
        $subtotal = (int) $this->lines->sum(fn (OrderLine $l) => $l->total());
        $discount = match ($this->discount_type) {
            'percent' => (int) round($subtotal * min(100, (float) $this->discount_value) / 100),
            'amount' => (int) min($subtotal, round((float) $this->discount_value)),
            default => 0,
        };
        $ht = $subtotal - $discount;
        $rate = (float) app(SettingsService::class)->get('rates.vat');
        $vat = $this->amounts_mode === 'TTC' ? (int) round($ht * $rate / 100) : 0;

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_rate' => $subtotal ? round($discount / $subtotal * 100, 2) : 0,
            'ht' => $ht,
            'vat_rate' => $rate,
            'vat' => $vat,
            'total' => $ht + $vat,
        ];
    }

    /** Quantités livrées par ligne. */
    public function deliveredQuantities(): array
    {
        $this->loadMissing('deliveries.lines');
        $done = [];
        foreach ($this->deliveries as $d) {
            foreach ($d->lines as $l) {
                $done[$l->order_line_id] = ($done[$l->order_line_id] ?? 0) + $l->quantity;
            }
        }

        return $done;
    }

    public function fullyDelivered(): bool
    {
        $this->loadMissing('lines');
        $done = $this->deliveredQuantities();

        return $this->lines->isNotEmpty() && $this->lines->every(fn (OrderLine $l) => ($done[$l->id] ?? 0) >= $l->quantity - 0.0005);
    }

    /** Situation : montant, encaissé (validé), en attente, reste à percevoir. */
    public function settlement(): array
    {
        $this->loadMissing('receipts');
        $total = $this->amounts()['total'];
        $received = (int) $this->receipts->filter->isValidated()->sum('amount');

        return [
            'total' => $total,
            'received' => $received,
            'pending' => (int) $this->receipts->reject->isValidated()->sum('amount'),
            'remaining' => max(0, $total - $received),
        ];
    }

    /** Marge : encaissements validés moins les dépenses non rejetées de la commande. */
    public function margin(): array
    {
        $this->loadMissing('receipts');
        $receipts = (int) $this->receipts->filter->isValidated()->sum('amount');
        $expenses = (int) $this->expenses()->where('status', '!=', Expense::REJECTED)->sum('amount');

        return ['receipts' => $receipts, 'expenses' => $expenses, 'margin' => $receipts - $expenses];
    }

    /** Statut déduit de l'avancement : le plus avancé l'emporte. */
    public function refreshStatus(): void
    {
        $this->unsetRelation('receipts');
        $this->unsetRelation('deliveries');
        $this->status = match (true) {
            $this->cancelled_at !== null => 'annulee',
            $this->invoice_number && $this->settlement()['remaining'] === 0 => 'payee',
            (bool) $this->invoice_number => 'facturee',
            $this->fullyDelivered() => 'livree',
            $this->confirmed_on !== null => 'commandee',
            (bool) $this->proforma_number => 'devis',
            default => 'brouillon',
        };
    }

    /** Les lignes se modifient jusqu'à la première livraison. */
    public function linesLocked(): bool
    {
        $this->loadMissing('deliveries');

        return $this->deliveries->isNotEmpty() || (bool) $this->invoice_number || $this->cancelled_at !== null;
    }

    public function label(): string
    {
        $this->loadMissing('client:id,name');

        return 'Commande '.$this->client?->name.($this->proforma_number ? ' ('.$this->proforma_number.')' : ' du '.$this->ordered_on?->format('d/m/Y'));
    }
}
