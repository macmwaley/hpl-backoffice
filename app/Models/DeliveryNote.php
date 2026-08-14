<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryNote extends Model
{
    use HasFactory, HasUuids;

    /**
     * Single source of truth for "terminal" — shared by
     * DeliveryNoteController (ensureNotTerminal(), the void() guard),
     * DeliveryNotePolicy::void(), and delivery_notes/show.blade.php
     * (button-visibility), same pattern as Quotation/ProformaInvoice.
     * 'draft' and 'issued' are both non-terminal — only 'voided' is.
     *
     * @var list<string>
     */
    public const TERMINAL_STATUSES = ['voided'];

    protected $fillable = [
        'doc_number', 'proforma_invoice_id', 'branch_id', 'client_id', 'issued_by',
        'received_by_name', 'issue_date', 'status', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
        ];
    }

    public function proformaInvoice(): BelongsTo
    {
        return $this->belongsTo(ProformaInvoice::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(DeliveryNoteLineItem::class);
    }
}
