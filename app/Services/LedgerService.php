<?php

namespace App\Services;

use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SATU-SATUNYA pintu masuk ke buku besar. Faktur, pembayaran, pengeluaran, dan jurnal umum
 * semuanya memanggil post(), sehingga tiga aturan ini mustahil terlewat:
 *  1. total debit = total kredit,
 *  2. bulan pembukuannya belum ditutup,
 *  3. koreksi selalu berupa jurnal pembalik (bukan mengubah jurnal lama).
 */
class LedgerService
{
    /**
     * @param  list<array{account_id:int, debit?:int, credit?:int, memo?:string|null}>  $lines
     * @param  Model|null  $source  dokumen asal (faktur, pembayaran, pengeluaran); null = jurnal umum
     */
    public function post(string $date, string $description, array $lines, User $by, ?Model $source = null, ?JournalEntry $reversalOf = null): JournalEntry
    {
        $lines = $this->normalize($lines);

        return DB::transaction(function () use ($date, $description, $lines, $by, $source, $reversalOf) {
            $this->ensurePeriodOpen($date);

            $entry = JournalEntry::create([
                'number' => DocumentNumber::next(JournalEntry::class, 'JRN', $date),
                'date' => $date,
                'description' => $description,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'reversal_of_id' => $reversalOf?->id,
                'created_by' => $by->id,
            ]);
            $entry->lines()->createMany($lines);

            return $entry;
        });
    }

    /** Jurnal pembalik: debit dan kredit ditukar, tanggal hari ini, jurnal asal tetap utuh. */
    public function reverse(JournalEntry $entry, string $reason, User $by): JournalEntry
    {
        if ($entry->reversal_of_id !== null) {
            throw ValidationException::withMessages(['reason' => 'Jurnal pembalik tidak bisa dibalik lagi. Buat jurnal baru.']);
        }
        if ($entry->reversedBy()->exists()) {
            throw ValidationException::withMessages(['reason' => "Jurnal {$entry->number} sudah pernah dibalik."]);
        }

        $lines = $entry->lines()->get()->map(fn ($l) => [
            'account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo,
        ])->all();

        // Tanggal hari ini (bukan tanggal asal) agar laporan bulan yang sudah ditutup tidak berubah
        return $this->post(now()->toDateString(), "Pembalik {$entry->number}: {$reason}", $lines, $by, $entry->source_type ? $entry->source()->first() : null, $entry);
    }

    /** Jurnal umum yang diketik manajer (saldo awal, penyusutan, koreksi). */
    public function postManual(string $date, string $description, array $lines, User $by): JournalEntry
    {
        // Akun piutang adalah "akun kontrol": isinya harus selalu sama dengan jumlah sisa faktur
        $receivable = Account::system('receivable');
        foreach ($lines as $i => $line) {
            if ((int) $line['account_id'] === $receivable->id) {
                throw ValidationException::withMessages(["lines.{$i}.account_id" => 'Akun piutang hanya boleh diisi lewat faktur dan pembayaran.']);
            }
        }

        return $this->post($date, $description, $lines, $by);
    }

    /**
     * Baris periode dikunci "bersama" (shared): banyak transaksi boleh posting bersamaan,
     * tetapi tutup buku (yang meminta kunci eksklusif) menunggu sampai semuanya selesai.
     */
    public function ensurePeriodOpen(string $date): void
    {
        $period = substr($date, 0, 7);
        FiscalPeriod::query()->insertOrIgnore(['period' => $period, 'created_at' => now(), 'updated_at' => now()]);
        $row = FiscalPeriod::query()->where('period', $period)->sharedLock()->firstOrFail();

        if ($row->closed_at !== null) {
            throw ValidationException::withMessages(['date' => "Buku bulan {$period} sudah ditutup. Pakai tanggal di bulan yang masih terbuka."]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{account_id:int, debit:int, credit:int, memo:string|null}>
     */
    private function normalize(array $lines): array
    {
        $out = [];
        $debit = $credit = 0;
        foreach ($lines as $line) {
            $row = [
                'account_id' => (int) $line['account_id'],
                'debit' => (int) ($line['debit'] ?? 0),
                'credit' => (int) ($line['credit'] ?? 0),
                'memo' => $line['memo'] ?? null,
            ];
            if ($row['debit'] < 0 || $row['credit'] < 0 || ($row['debit'] === 0) === ($row['credit'] === 0)) {
                throw ValidationException::withMessages(['lines' => 'Setiap baris harus berisi debit ATAU kredit, tidak keduanya dan tidak kosong.']);
            }
            $debit += $row['debit'];
            $credit += $row['credit'];
            $out[] = $row;
        }

        if (count($out) < 2) {
            throw ValidationException::withMessages(['lines' => 'Jurnal minimal berisi dua baris.']);
        }
        if ($debit !== $credit) {
            throw ValidationException::withMessages(['lines' => 'Jurnal tidak seimbang: debit Rp '.number_format($debit, 0, ',', '.').', kredit Rp '.number_format($credit, 0, ',', '.').'.']);
        }

        return $out;
    }
}
