<?php

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Payment;

beforeEach(function () {
    $this->staff = staff();
    $this->customer = Customer::factory()->create();
    $this->invoice = issuedInvoice($this->customer); // total 11.100.000
    $this->pay = fn (array $allocations, array $extra = []) => $this->actingAs($this->staff)->post('/payments', [
        'customer_id' => $this->customer->id, 'account_id' => acc('1120'), 'date' => '2026-12-14', 'reference' => 'TRF001', 'allocations' => $allocations, ...$extra,
    ]);
});

it('pembayaran sebagian lalu pelunasan mengubah status dan saldo', function () {
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 5_000_000]])->assertSessionHasNoErrors();
    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Partial)->and(balanceOf('1210'))->toBe(6_100_000)->and(balanceOf('1120'))->toBe(5_000_000);

    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 6_100_000]])->assertSessionHasNoErrors();
    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)->and(balanceOf('1210'))->toBe(0);
});

it('satu transfer bisa melunasi beberapa faktur dengan satu jurnal', function () {
    $second = issuedInvoice($this->customer, 2_000_000);
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 11_100_000], ['invoice_id' => $second->id, 'amount' => 1_000_000]])->assertSessionHasNoErrors();

    expect(Payment::sole()->amount)->toBe(12_100_000)
        ->and($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($second->refresh()->outstanding())->toBe(1_220_000);
});

it('menolak pembayaran melebihi sisa tagihan tanpa menyimpan apa pun', function () {
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 11_100_001]])->assertSessionHasErrors('allocations');
    expect(Payment::count())->toBe(0)->and($this->invoice->refresh()->paid_amount)->toBe(0);
});

it('menolak faktur milik pelanggan lain, draf, dan jumlah kosong', function () {
    $other = issuedInvoice();
    ($this->pay)([['invoice_id' => $other->id, 'amount' => 1]])->assertSessionHasErrors('allocations');
    ($this->pay)([['invoice_id' => draftInvoice($this->customer)->id, 'amount' => 1]])->assertSessionHasErrors('allocations');
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 0]])->assertSessionHasErrors('allocations');
});

it('menolak tanggal bayar sebelum tanggal faktur dan akun yang bukan kas/bank', function () {
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 1]], ['date' => '2026-12-13'])->assertSessionHasErrors('date');
    ($this->pay)([['invoice_id' => $this->invoice->id, 'amount' => 1]], ['account_id' => acc('4110')])->assertSessionHasErrors('account_id');
});

it('manajer membatalkan pembayaran: sisa tagihan kembali dan kas dikoreksi', function () {
    $payment = payInvoice($this->invoice, 11_100_000);

    $this->actingAs($this->staff)->post("/payments/{$payment->id}/void", ['reason' => 'Transfer ditolak'])->assertForbidden();
    $this->actingAs(manager())->post("/payments/{$payment->id}/void", ['reason' => 'Transfer ditolak'])->assertSessionHasNoErrors();
    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Issued)->and(balanceOf('1120'))->toBe(0)->and(balanceOf('1210'))->toBe(11_100_000);

    $this->actingAs(manager())->post("/payments/{$payment->id}/void", ['reason' => 'Dua kali batal'])->assertSessionHasErrors('reason');
});
