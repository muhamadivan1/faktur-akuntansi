<?php

namespace App\Models;

use App\Enums\AccountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Akun dalam bagan akun (chart of accounts).
 *
 * @property AccountType $type
 */
class Account extends Model
{
    protected $attributes = ['is_cash' => false, 'is_active' => true];

    protected $fillable = ['code', 'name', 'type', 'is_cash', 'system_key', 'is_active'];

    protected function casts(): array
    {
        return ['type' => AccountType::class, 'is_cash' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** Akun yang dipakai jurnal otomatis, mis. Account::system('receivable'). */
    public static function system(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }
}
