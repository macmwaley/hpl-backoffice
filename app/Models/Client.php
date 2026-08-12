<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'type', 'pin', 'tax_exempt', 'phone', 'email', 'address'];

    protected function casts(): array
    {
        return [
            'tax_exempt' => 'boolean',
        ];
    }
}
