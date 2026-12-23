<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Models\Expense;
use App\Models\FiscalPeriod;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tutup buku bulanan: setelah ditutup, tidak ada jurnal baru bertanggal bulan itu. */
class PeriodService
{
    public function close(string $period, User $by): FiscalPeriod
    {
        if ($period >= now()->format('Y-m')) {
            throw ValidationException::withMessages(['period' => 'Hanya bulan yang sudah lewat yang bisa ditutup.']);
        }

        return DB::transaction(function () use ($period, $by) {
            FiscalPeriod::query()->insertOrIgnore(['period' => $period, 'created_at' => now(), 'updated_at' => now()]);
            // Kunci eksklusif: menunggu semua transaksi yang sedang posting ke bulan ini (lihat LedgerService)
            $row = FiscalPeriod::query()->where('period', $period)->lockForUpdate()->firstOrFail();
            if ($row->closed_at !== null) {
                throw ValidationException::withMessages(['period' => "Buku {$period} sudah ditutup."]);
            }
            if ($blockers = $this->blockers($period)) {
                throw ValidationException::withMessages(['period' => implode(' ', $blockers)]);
            }
            $row->update(['closed_at' => now(), 'closed_by' => $by->id]);

            return $row;
        });
    }

    /** Hanya bulan tertutup yang TERAKHIR yang boleh dibuka, agar tidak ada bulan terbuka di tengah. */
    public function reopen(string $period): void
    {
        $latest = FiscalPeriod::query()->whereNotNull('closed_at')->max('period');
        if ($latest !== $period) {
            throw ValidationException::withMessages(['period' => $latest ? "Hanya bulan tertutup terakhir ({$latest}) yang bisa dibuka kembali." : 'Belum ada bulan yang ditutup.']);
        }
        FiscalPeriod::query()->where('period', $period)->update(['closed_at' => null, 'closed_by' => null]);
    }

    /**
     * Pekerjaan yang harus dibereskan sebelum tutup buku (juga ditampilkan sebagai checklist).
     *
     * @return list<string>
     */
    public function blockers(string $period): array
    {
        $out = [];
        $closed = FiscalPeriod::query()->whereNotNull('closed_at')->pluck('period');
        $earlier = JournalEntry::query()->where('date', '<', "{$period}-01")->selectRaw("DISTINCT DATE_FORMAT(date, '%Y-%m') as period")->pluck('period')->diff($closed)->sort()->first();
        if ($earlier) {
            $out[] = "Tutup dulu bulan {$earlier}.";
        }
        $drafts = Invoice::query()->where('status', InvoiceStatus::Draft->value)->where('issue_date', 'like', "{$period}-%")->count();
        if ($drafts) {
            $out[] = "Masih ada {$drafts} faktur draf.";
        }
        $pending = Expense::query()->where('status', ExpenseStatus::Submitted->value)->where('date', 'like', "{$period}-%")->count();
        if ($pending) {
            $out[] = "Masih ada {$pending} pengeluaran menunggu persetujuan.";
        }

        return $out;
    }
}
