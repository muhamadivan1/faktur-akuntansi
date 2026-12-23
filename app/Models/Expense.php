<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengeluaran kas. Baru dijurnal setelah disetujui manajer.
 *
 * @property ExpenseStatus $status
 */
class Expense extends Model
{
    protected $attributes = ['status' => 'submitted'];

    protected $fillable = [
        'number', 'date', 'vendor', 'description', 'account_id', 'cash_account_id', 'amount', 'status',
        'created_by', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['status' => ExpenseStatus::class, 'date' => 'date', 'amount' => 'integer', 'reviewed_at' => 'datetime'];
    }

    /** Akun beban. @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** Kas/bank pembayar. @return BelongsTo<Account, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
