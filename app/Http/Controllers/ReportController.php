<?php

namespace App\Http\Controllers;

use App\Models\JournalLine;
use App\Services\FinancialReports;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Laporan keuangan: laba rugi, neraca, neraca saldo, dan umur piutang. */
class ReportController extends Controller
{
    private const TABS = ['income', 'balance', 'trial', 'aging'];

    public function index(Request $request, FinancialReports $reports): Response
    {
        [$from, $to] = DateRange::from($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'income';

        return Inertia::render('Reports/Index', [
            'filters' => ['tab' => $tab, 'from' => $from, 'to' => $to],
            // Hanya laporan yang sedang dibuka yang dihitung
            'income' => $tab === 'income' ? $reports->incomeStatement($from, $to) : null,
            'balance' => $tab === 'balance' ? $reports->balanceSheet($to) : null,
            'trial' => $tab === 'trial' ? $reports->trialBalance($to) : null,
            'aging' => $tab === 'aging' ? $reports->receivableAging() : null,
            'company' => config('accounting.company.name'),
        ]);
    }

    /** Unduh semua baris jurnal pada rentang tanggal (untuk auditor / Excel). */
    public function exportJournals(Request $request): StreamedResponse
    {
        [$from, $to] = DateRange::from($request);

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
            fputcsv($out, ['Tanggal', 'No. Jurnal', 'Keterangan', 'Kode Akun', 'Nama Akun', 'Debit', 'Kredit', 'Memo']);
            JournalLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                ->whereBetween('journal_entries.date', [$from, $to])
                ->orderBy('journal_entries.date')->orderBy('journal_lines.id')
                ->select(['journal_entries.date', 'journal_entries.number', 'journal_entries.description', 'accounts.code', 'accounts.name', 'debit', 'credit', 'memo'])
                ->toBase()->cursor()
                ->each(fn ($l) => fputcsv($out, array_map([self::class, 'safeCell'], [$l->date, $l->number, $l->description, $l->code, $l->name, (int) $l->debit, (int) $l->credit, $l->memo])));
            fclose($out);
        }, "jurnal-{$from}-sd-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cegah "CSV/formula injection": teks yang diawali = + - @ tab atau CR bisa
     * dijalankan sebagai rumus oleh Excel, jadi diberi awalan tanda petik.
     */
    public static function safeCell(mixed $value): mixed
    {
        return is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
