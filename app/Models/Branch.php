<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory, HasUuids;

    // account_name is unused as of PDF & Branding Amendments §7: "YOUR NAME"
    // on the Paybill/Account PDF line is the correct, fixed M-Pesa payer
    // convention, not per-branch data (see config('company.account_label')).
    // Kept in fillable/schema rather than a destructive migration, in case
    // it's repurposed later.
    protected $fillable = ['code', 'name', 'address', 'phone', 'paybill', 'account_name'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function proformaInvoices(): HasMany
    {
        return $this->hasMany(ProformaInvoice::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }
}
