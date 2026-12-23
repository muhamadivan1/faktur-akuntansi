<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penerimaan uang dari pelanggan, dialokasikan ke satu atau beberapa faktur. */
class Payment extends Model
{
    protected $fillable = ['number', 'customer_id', 'account_id', 'date', 'amount', 'reference', 'created_by', 'voided_at', 'void_reason'];

    protected $attributes = ['voided_at' => null, 'void_reason' => null];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'integer', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Akun kas/bank penerima. @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
