<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProformaInvoice extends Model
{
    use HasFactory, HasUuids;

    /**
     * Single source of truth for "terminal" — shared by
     * ProformaInvoiceController (ensureNotTerminal(), the void() guard),
     * ProformaInvoicePolicy::void(), and proforma_invoices/show.blade.php
     * (button-visibility), same pattern as Quotation::TERMINAL_STATUSES so
     * the list can't drift between them.
     *
     * @var list<string>
     */
    public const TERMINAL_STATUSES = ['expired', 'voided', 'fulfilled'];

    protected $fillable = [
        'doc_number', 'quotation_id', 'branch_id', 'client_id', 'care_of', 'created_by',
        'invoice_date', 'validity_days', 'expiration_date', 'is_vat_exempt', 'status', 'voided_reason', 'terms', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'expiration_date' => 'date',
            'is_vat_exempt' => 'boolean',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(ProformaLineItem::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }
}
