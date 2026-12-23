<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pelanggan yang ditagih. payment_terms = jarak hari dari tanggal faktur ke jatuh tempo. */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'email', 'phone', 'address', 'tax_number', 'payment_terms', 'is_active'];

    protected function casts(): array
    {
        return ['payment_terms' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
