<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan keutuhan data (dipakai command `ledger:check` dan tes).
 * Setiap pemeriksaan membandingkan dua sumber angka yang seharusnya selalu sama.
 */
class LedgerAudit
{
    /** @return list<string> daftar masalah; kosong = data sehat */
    public function run(): array
    {
        $issues = [];

        $unbalanced = DB::select('SELECT e.number FROM journal_entries e LEFT JOIN journal_lines l ON l.journal_entry_id = e.id GROUP BY e.id, e.number HAVING COALESCE(SUM(l.debit), 0) <> COALESCE(SUM(l.credit), 0) OR COUNT(l.id) < 2');
        foreach ($unbalanced as $row) {
            $issues[] = "Jurnal {$row->number} tidak seimbang.";
        }

        $paid = DB::select('SELECT i.number, i.paid_amount, COALESCE(SUM(CASE WHEN p.voided_at IS NULL THEN a.amount ELSE 0 END), 0) AS allocated FROM invoices i LEFT JOIN payment_allocations a ON a.invoice_id = i.id LEFT JOIN payments p ON p.id = a.payment_id GROUP BY i.id, i.number, i.paid_amount HAVING i.paid_amount <> allocated');
        foreach ($paid as $row) {
            $issues[] = "Faktur {$row->number}: jumlah dibayar {$row->paid_amount} berbeda dengan alokasi {$row->allocated}.";
        }

        $gl = (int) DB::table('journal_lines')->where('account_id', Account::system('receivable')->id)->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b');
        $sub = (int) DB::table('invoices')->whereIn('status', ['issued', 'partial'])->selectRaw('COALESCE(SUM(total), 0) - COALESCE(SUM(paid_amount), 0) AS b')->value('b');
        if ($gl !== $sub) {
            $issues[] = "Saldo akun Piutang ({$gl}) berbeda dengan total sisa faktur ({$sub}).";
        }

        return $issues;
    }
}
