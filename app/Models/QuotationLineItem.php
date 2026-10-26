<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLineItem extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'quotation_id', 'product_id', 'item_no', 'model',
        'description', 'image_path', 'unit_price_incl_vat', 'discount_type', 'discount_value', 'quantity',
    ];

    protected function casts(): array
    {
        return [
            'unit_price_incl_vat' => 'decimal:2',
            'discount_value' => 'decimal:2',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
