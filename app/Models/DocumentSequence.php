<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSequence extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['branch_id', 'doc_type', 'period', 'last_sequence'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
