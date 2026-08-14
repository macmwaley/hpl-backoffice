<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quotation extends Model
{
    use HasFactory, HasUuids;

    /**
     * Single source of truth for "terminal" — shared by QuotationController
     * (ensureNotTerminal(), the void() guard) and quotations/show.blade.php
     * (which button-visibility this to avoid duplicating the list and
     * having it drift between the two).
     *
     * @var list<string>
     */
    public const TERMINAL_STATUSES = ['rejected', 'expired', 'voided', 'converted'];

    protected $fillable = [
        'doc_number', 'branch_id', 'client_id', 'care_of', 'created_by',
        'validity_days', 'quote_date', 'is_vat_exempt', 'status', 'voided_reason', 'terms', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date',
            'is_vat_exempt' => 'boolean',
        ];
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
        return $this->hasMany(QuotationLineItem::class);
    }

    public function proformaInvoice(): HasOne
    {
        return $this->hasOne(ProformaInvoice::class);
    }
}
