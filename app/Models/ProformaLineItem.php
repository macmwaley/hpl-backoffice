<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProformaLineItem extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'proforma_invoice_id', 'product_id', 'item_no', 'model',
        'description', 'image_path', 'unit_price_incl_vat', 'discount_type', 'discount_value', 'quantity',
    ];

    protected function casts(): array
    {
        return [
            'unit_price_incl_vat' => 'decimal:2',
            'discount_value' => 'decimal:2',
        ];
    }

    public function proformaInvoice(): BelongsTo
    {
        return $this->belongsTo(ProformaInvoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
