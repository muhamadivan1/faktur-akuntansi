<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Jurnal. Hanya dibuat lewat LedgerService dan tidak pernah diubah:
 * kesalahan dikoreksi dengan jurnal pembalik, sehingga jejaknya tetap ada.
 */
class JournalEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['number', 'date', 'description', 'source_type', 'source_id', 'reversal_of_id', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Jurnal tidak boleh diubah. Buat jurnal pembalik.'));
        static::deleting(fn () => throw new LogicException('Jurnal tidak boleh dihapus. Buat jurnal pembalik.'));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** Jurnal asal yang dibalik oleh jurnal ini. @return BelongsTo<JournalEntry, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /** Jurnal pembalik dari jurnal ini (jika ada). @return HasOne<JournalEntry, $this> */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
