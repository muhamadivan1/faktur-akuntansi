<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua laporan dihitung langsung dari journal_lines dengan agregasi SQL.
 * Tidak ada tabel saldo terpisah, sehingga laporan tidak mungkin berbeda dengan jurnalnya.
 */
class FinancialReports
{
    /** Neraca saldo sampai tanggal tertentu: total kolom debit harus sama dengan kredit. */
    public function trialBalance(string $asOf): array
    {
        $rows = $this->balances(null, $asOf)->filter(fn ($r) => $r['balance'] !== 0)->map(function ($r) {
            // Saldo negatif (berlawanan dengan saldo normal) ditampilkan di kolom sebaliknya
            $debitSide = AccountType::from($r['type'])->isDebitNormal() === ($r['balance'] > 0);

            return [...$r, 'debit' => $debitSide ? abs($r['balance']) : 0, 'credit' => $debitSide ? 0 : abs($r['balance'])];
        })->values();

        return ['rows' => $rows->all(), 'total_debit' => $rows->sum('debit'), 'total_credit' => $rows->sum('credit')];
    }

    /** Laba rugi untuk satu rentang tanggal. */
    public function incomeStatement(string $from, string $to): array
    {
        $rows = $this->balances($from, $to)->filter(fn ($r) => $r['balance'] !== 0);
        $revenue = $rows->where('type', 'revenue')->values();
        $expense = $rows->where('type', 'expense')->values();

        return [
            'revenue' => $revenue->all(),
            'expense' => $expense->all(),
            'total_revenue' => $revenue->sum('balance'),
            'total_expense' => $expense->sum('balance'),
            'net_income' => $revenue->sum('balance') - $expense->sum('balance'),
        ];
    }

    /**
     * Neraca per tanggal. Laba tidak dipindahkan dengan jurnal penutup, melainkan dihitung:
     *  - laba ditahan   = laba bersih semua tahun sebelumnya,
     *  - laba berjalan  = laba bersih sejak 1 Januari tahun ini.
     */
    public function balanceSheet(string $asOf): array
    {
        $rows = $this->balances(null, $asOf)->filter(fn ($r) => $r['balance'] !== 0);
        $yearStart = substr($asOf, 0, 4).'-01-01';
        $current = $this->incomeStatement($yearStart, $asOf)['net_income'];
        $allTime = $rows->where('type', 'revenue')->sum('balance') - $rows->where('type', 'expense')->sum('balance');
        $section = fn (string $type) => $rows->where('type', $type)->values()->all();

        $assets = $rows->where('type', 'asset')->sum('balance');
        $liabilities = $rows->where('type', 'liability')->sum('balance');
        $equity = $rows->where('type', 'equity')->sum('balance') + $allTime;

        return [
            'assets' => $section('asset'),
            'liabilities' => $section('liability'),
            'equity' => $section('equity'),
            'retained_earnings' => $allTime - $current,
            'current_earnings' => $current,
            'total_assets' => $assets,
            'total_liabilities' => $liabilities,
            'total_equity' => $equity,
            'is_balanced' => $assets === $liabilities + $equity,
        ];
    }

    /** Buku besar satu akun: saldo awal, mutasi, dan saldo berjalan. */
    public function ledger(Account $account, string $from, string $to): array
    {
        $opening = $this->sumFor($account, fn ($q) => $q->where('journal_entries.date', '<', $from));
        $balance = $opening;
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('account_id', $account->id)
            ->whereBetween('journal_entries.date', [$from, $to])
            ->orderBy('journal_entries.date')->orderBy('journal_lines.id')
            ->get(['journal_lines.id', 'journal_entry_id', 'debit', 'credit', 'memo', 'journal_entries.number', 'journal_entries.date', 'journal_entries.description'])
            ->map(function ($l) use (&$balance, $account) {
                $balance += $account->type->balance($l->debit, $l->credit);

                return [
                    'id' => $l->id, 'entry_id' => $l->journal_entry_id, 'number' => $l->number, 'date' => (string) $l->date,
                    'description' => $l->description, 'memo' => $l->memo, 'debit' => $l->debit, 'credit' => $l->credit, 'balance' => $balance,
                ];
            })->all();

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $balance];
    }

    /** Umur piutang per pelanggan, dikelompokkan dari hari keterlambatan terhadap jatuh tempo. */
    public function receivableAging(): array
    {
        $buckets = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'over90' => 0];
        $today = CarbonImmutable::today();
        $rows = [];
        foreach (Invoice::query()->outstanding()->with('customer:id,name')->orderBy('due_date')->get() as $invoice) {
            $days = (int) CarbonImmutable::parse($invoice->due_date)->diffInDays($today, false);
            $key = self::agingBucket($days);
            $rows[$invoice->customer_id] ??= ['customer_id' => $invoice->customer_id, 'customer' => $invoice->customer->name, ...$buckets, 'total' => 0];
            $rows[$invoice->customer_id][$key] += $invoice->outstanding();
            $rows[$invoice->customer_id]['total'] += $invoice->outstanding();
        }
        $rows = collect($rows)->sortByDesc('total')->values();

        return ['rows' => $rows->all(), 'totals' => collect([...array_keys($buckets), 'total'])->mapWithKeys(fn ($k) => [$k => $rows->sum($k)])->all()];
    }

    public static function agingBucket(int $daysLate): string
    {
        return match (true) {
            $daysLate <= 0 => 'current',
            $daysLate <= 30 => 'd30',
            $daysLate <= 60 => 'd60',
            $daysLate <= 90 => 'd90',
            default => 'over90',
        };
    }

    /** Pendapatan & beban per bulan untuk grafik dashboard. */
    public function monthly(CarbonImmutable $until, int $months = 6): array
    {
        $start = $until->startOfMonth()->subMonthsNoOverflow($months - 1);
        $sums = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.type', ['revenue', 'expense'])
            ->whereBetween('journal_entries.date', [$start->toDateString(), $until->toDateString()])
            ->groupByRaw("DATE_FORMAT(journal_entries.date, '%Y-%m'), accounts.type")
            ->selectRaw("DATE_FORMAT(journal_entries.date, '%Y-%m') as period, accounts.type as account_type, SUM(debit) as d, SUM(credit) as c")
            ->get();

        return array_map(function (int $i) use ($start, $sums) {
            $period = $start->addMonthsNoOverflow($i)->format('Y-m');
            $r = $sums->first(fn ($s) => $s->period === $period && $s->account_type === 'revenue');
            $e = $sums->first(fn ($s) => $s->period === $period && $s->account_type === 'expense');

            return ['period' => $period, 'revenue' => $r ? $r->c - $r->d : 0, 'expense' => $e ? $e->d - $e->c : 0];
        }, range(0, $months - 1));
    }

    /** @return Collection<int, array{id:int, code:string, name:string, balance:int}> saldo tiap akun kas/bank */
    public function cashBalances(): Collection
    {
        $ids = Account::query()->where('is_cash', true)->pluck('id');

        return $this->balances(null, now()->toDateString())->whereIn('id', $ids)->values();
    }

    /** Saldo semua akun pada rentang tanggal (null = sejak awal), positif menurut saldo normalnya. */
    private function balances(?string $from, string $to): Collection
    {
        $sums = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->where('journal_entries.date', '>=', $from))
            ->where('journal_entries.date', '<=', $to)
            ->groupBy('account_id')
            ->selectRaw('account_id, SUM(debit) as d, SUM(credit) as c')
            ->get()->keyBy('account_id');

        return Account::query()->orderBy('code')->get()->map(fn (Account $a) => [
            'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type->value,
            'balance' => $a->type->balance((int) ($sums[$a->id]->d ?? 0), (int) ($sums[$a->id]->c ?? 0)),
        ]);
    }

    /** @param  callable(Builder<JournalLine>): mixed  $scope */
    private function sumFor(Account $account, callable $scope): int
    {
        $row = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('account_id', $account->id)->tap($scope)->selectRaw('COALESCE(SUM(debit), 0) as d, COALESCE(SUM(credit), 0) as c')->toBase()->first();

        return $account->type->balance((int) $row->d, (int) $row->c);
    }
}
