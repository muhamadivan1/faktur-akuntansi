<?php

use App\Models\Account;
use App\Services\ExpenseService;
use App\Services\FinancialReports;
use App\Services\LedgerService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->manager = manager();
    $this->reports = app(FinancialReports::class);
    $post = fn (string $date, string $dr, string $cr, int $amount) => app(LedgerService::class)->post($date, 'Transaksi', [['account_id' => acc($dr), 'debit' => $amount], ['account_id' => acc($cr), 'credit' => $amount]], $this->manager);
    $post('2025-12-31', '1120', '3110', 50_000_000);  // modal
    $post('2025-12-31', '1120', '4120', 3_000_000);   // pendapatan tahun lalu
    $post('2026-11-10', '1120', '4120', 8_000_000);
    $post('2026-12-05', '5120', '1120', 2_000_000);
});

it('laba rugi hanya menghitung transaksi pada rentangnya', function () {
    expect($this->reports->incomeStatement('2026-12-01', '2026-12-31'))->toMatchArray(['total_revenue' => 0, 'total_expense' => 2_000_000, 'net_income' => -2_000_000])
        ->and($this->reports->incomeStatement('2026-01-01', '2026-12-31')['net_income'])->toBe(6_000_000);
});

it('neraca seimbang dan memisahkan laba ditahan dari laba tahun berjalan', function () {
    issuedInvoice();

    expect($this->reports->balanceSheet('2026-12-31'))->toMatchArray([
        'total_assets' => 59_000_000 + 11_100_000, 'total_liabilities' => 1_100_000, 'retained_earnings' => 3_000_000, 'current_earnings' => 16_000_000, 'is_balanced' => true,
    ]);
});

it('neraca saldo: total debit sama dengan total kredit', function () {
    issuedInvoice();
    $trial = $this->reports->trialBalance('2026-12-31');
    expect($trial['total_debit'])->toBe($trial['total_credit'])->toBeGreaterThan(0);
});

it('buku besar menampilkan saldo awal dan saldo berjalan', function () {
    $ledger = $this->reports->ledger(Account::where('code', '1120')->sole(), '2026-11-01', '2026-12-31');
    expect($ledger['opening'])->toBe(53_000_000)->and(array_column($ledger['rows'], 'balance'))->toBe([61_000_000, 59_000_000])->and($ledger['closing'])->toBe(59_000_000);
});

it('umur piutang cocok dengan saldo akun piutang', function () {
    issuedInvoice(price: 1_000_000);
    issuedInvoice(price: 2_000_000, extra: ['issue_date' => '2026-10-01', 'due_date' => '2026-11-01']); // telat 43 hari
    $totals = $this->reports->receivableAging()['totals'];

    expect($totals)->toMatchArray(['current' => 1_110_000, 'd30' => 0, 'd60' => 2_220_000, 'total' => 3_330_000])->and($totals['total'])->toBe(balanceOf('1210'));
});

it('dashboard merangkum kas, piutang, laba, dan antrean persetujuan', function () {
    app(ExpenseService::class)->submit(['date' => '2026-12-14', 'vendor' => 'Toko', 'description' => 'ATK', 'account_id' => acc('5170'), 'cash_account_id' => acc('1110'), 'amount' => 1], $this->manager);

    $this->actingAs($this->manager)->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')->where('summary.cash', 59_000_000)->where('summary.net_income', -2_000_000)
        ->has('monthly', 6)->where('monthly.4.revenue', 8_000_000)
        ->where('pending_count', 1)->where('pending_expenses.0.can_review', false)); // diajukan sendiri
});

it('setiap tab laporan bisa dibuka dan rentang tanggal tidak valid diabaikan', function (string $tab) {
    $this->actingAs(staff())->get("/reports?tab={$tab}&from=ngawur&to=2026-02-31")
        ->assertInertia(fn (Assert $page) => $page->where('filters.from', '2026-12-01')->where('filters.to', '2026-12-14')->whereNot($tab, null));
})->with(['income', 'balance', 'trial', 'aging']);

it('ekspor jurnal CSV aman dari formula injection', function () {
    app(LedgerService::class)->post('2026-12-10', '=HYPERLINK("http://jahat")', [['account_id' => acc('1120'), 'debit' => 5], ['account_id' => acc('3110'), 'credit' => 5]], $this->manager);

    $csv = $this->actingAs($this->manager)->get('/reports/journals.csv?from=2026-12-01&to=2026-12-31')->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->toContain('No. Jurnal')->not->toContain('2026-11-10');
});
