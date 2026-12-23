<?php

use App\Models\Customer;
use App\Models\FiscalPeriod;
use App\Models\Invoice;
use App\Services\ExpenseService;
use App\Services\FinancialReports;
use App\Services\LedgerService;
use App\Services\PeriodService;

beforeEach(function () {
    $this->manager = manager();
    $this->post = fn (string $date) => app(LedgerService::class)->post($date, 'Setoran modal', [['account_id' => acc('1120'), 'debit' => 100], ['account_id' => acc('3110'), 'credit' => 100]], $this->manager);
    $this->close = fn (string $period) => $this->actingAs($this->manager)->post('/periods/close', ['period' => $period]);
});

it('bulan yang ditutup menolak semua transaksi baru', function () {
    ($this->post)('2026-11-05');
    ($this->close)('2026-11')->assertSessionHasNoErrors();

    $this->actingAs($this->manager)->post('/journals', ['date' => '2026-11-30', 'description' => 'Terlambat catat', 'lines' => [
        ['account_id' => acc('1120'), 'debit' => 1], ['account_id' => acc('3110'), 'credit' => 1],
    ]])->assertSessionHasErrors('date');
    $this->actingAs(staff())->post('/expenses', ['date' => '2026-11-30', 'vendor' => 'Toko', 'description' => 'Telat', 'account_id' => acc('5170'), 'cash_account_id' => acc('1110'), 'amount' => 1])->assertSessionHasErrors('date');
});

it('simpan & terbitkan di bulan tertutup gagal total, draf juga tidak tersimpan', function () {
    ($this->post)('2026-11-05');
    ($this->close)('2026-11');

    $this->actingAs(staff())->post('/invoices', invoicePayload(Customer::factory()->create(), extra: ['issue_date' => '2026-11-20', 'and_issue' => true]))->assertSessionHasErrors('date');
    expect(Invoice::count())->toBe(0);
});

it('membatalkan faktur bulan tertutup dijurnal di bulan berjalan, laporan lama tidak berubah', function () {
    $invoice = issuedInvoice(extra: ['issue_date' => '2026-11-20', 'due_date' => '2026-12-20']);
    ($this->close)('2026-11')->assertSessionHasNoErrors();
    $reports = app(FinancialReports::class);
    $before = $reports->incomeStatement('2026-11-01', '2026-11-30');

    $this->actingAs($this->manager)->post("/invoices/{$invoice->id}/void", ['reason' => 'Kontrak batal'])->assertSessionHasNoErrors();

    expect($reports->incomeStatement('2026-11-01', '2026-11-30'))->toBe($before)
        ->and($reports->incomeStatement('2026-12-01', '2026-12-31')['net_income'])->toBe(-10_000_000);
});

it('harus ditutup berurutan dan hanya bulan yang sudah lewat', function () {
    ($this->post)('2026-10-05');
    ($this->post)('2026-11-05');

    ($this->close)('2026-11')->assertSessionHasErrors(['period' => 'Tutup dulu bulan 2026-10.']);
    ($this->close)('2026-12')->assertSessionHasErrors('period');
    ($this->close)('2026-10')->assertSessionHasNoErrors();
    ($this->close)('2026-11')->assertSessionHasNoErrors();
});

it('tidak bisa ditutup selama ada draf faktur atau pengeluaran yang menunggu', function () {
    $draft = draftInvoice(extra: ['issue_date' => '2026-11-20', 'due_date' => '2026-12-20']);
    app(ExpenseService::class)->submit(['date' => '2026-11-21', 'vendor' => 'Toko', 'description' => 'ATK', 'account_id' => acc('5170'), 'cash_account_id' => acc('1110'), 'amount' => 1], staff());

    ($this->close)('2026-11')->assertSessionHasErrors(['period' => 'Masih ada 1 faktur draf. Masih ada 1 pengeluaran menunggu persetujuan.']);
    expect($draft->exists)->toBeTrue()->and(FiscalPeriod::query()->whereNotNull('closed_at')->count())->toBe(0);
});

it('hanya bulan tertutup terakhir yang bisa dibuka kembali', function () {
    ($this->post)('2026-10-05');
    ($this->close)('2026-10');
    app(PeriodService::class)->close('2026-11', $this->manager);

    $reopen = fn (string $p) => $this->actingAs($this->manager)->post('/periods/reopen', ['period' => $p]);
    $reopen('2026-10')->assertSessionHasErrors('period');
    $reopen('2026-11')->assertSessionHasNoErrors();
    expect(FiscalPeriod::isClosed('2026-11-15'))->toBeFalse()->and(FiscalPeriod::isClosed('2026-10-15'))->toBeTrue();
});
