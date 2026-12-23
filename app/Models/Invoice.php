<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Faktur penjualan. Perubahan status hanya lewat InvoiceService / PaymentService.
 *
 * @property InvoiceStatus $status
 */
class Invoice extends Model
{
    protected $attributes = ['status' => 'draft', 'subtotal' => 0, 'tax_amount' => 0, 'total' => 0, 'paid_amount' => 0];

    protected $fillable = [
        'number', 'customer_id', 'issue_date', 'due_date', 'status', 'subtotal', 'tax_rate', 'tax_amount', 'total',
        'paid_amount', 'notes', 'created_by', 'issued_at', 'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class, 'issue_date' => 'date', 'due_date' => 'date', 'subtotal' => 'integer', 'tax_rate' => 'float',
            'tax_amount' => 'integer', 'total' => 'integer', 'paid_amount' => 'integer', 'issued_at' => 'datetime', 'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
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

    public function outstanding(): int
    {
        return $this->status->isOutstanding() ? $this->total - $this->paid_amount : 0;
    }

    public function isOverdue(): bool
    {
        return $this->status->isOutstanding() && $this->due_date->lt(today());
    }

    /** Faktur terbit yang belum lunas. */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Partial->value]);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->outstanding()->where('due_date', '<', today());
    }
}
