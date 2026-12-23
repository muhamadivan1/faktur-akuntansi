<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu bulan pembukuan ("2026-12"). Terkunci bila closed_at terisi. */
class FiscalPeriod extends Model
{
    protected $fillable = ['period', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public static function isClosed(string $date): bool
    {
        return static::query()->where('period', substr($date, 0, 7))->whereNotNull('closed_at')->exists();
    }
}
