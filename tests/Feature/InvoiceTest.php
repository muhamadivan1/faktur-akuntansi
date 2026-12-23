<?php

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->staff = staff();
    $this->customer = Customer::factory()->create();
});

it('menyimpan draf tanpa nomor dan tanpa jurnal, total dihitung server', function () {
    $this->actingAs($this->staff)->post('/invoices', invoicePayload($this->customer, extra: ['total' => 1]))->assertSessionHasNoErrors();

    $invoice = Invoice::sole();
    expect($invoice->number)->toBeNull()->and($invoice->total)->toBe(11_100_000)->and(JournalEntry::count())->toBe(0);
});

it('menerbitkan faktur: bernomor dan dijurnal ke piutang, pendapatan, dan PPN', function () {
    $this->actingAs($this->staff)->post('/invoices', invoicePayload($this->customer, extra: [
        'and_issue' => true,
        'items' => [
            ['account_id' => acc('4110'), 'description' => 'Lisensi', 'quantity' => 3, 'unit_price' => 2_400_000],
            ['account_id' => acc('4120'), 'description' => 'Instalasi', 'quantity' => 1, 'unit_price' => 4_500_000],
        ],
    ]))->assertSessionHasNoErrors();

    expect(Invoice::sole()->number)->toBe('INV-202612-0001')
        ->and(balanceOf('1210'))->toBe(12_987_000)
        ->and(balanceOf('4110'))->toBe(7_200_000)
        ->and(balanceOf('4120'))->toBe(4_500_000)
        ->and(balanceOf('2210'))->toBe(1_287_000);
});

it('faktur tanpa PPN tidak menyentuh akun utang PPN', function () {
    issuedInvoice($this->customer, extra: ['with_tax' => false]);
    expect(balanceOf('2210'))->toBe(0)->and(balanceOf('1210'))->toBe(10_000_000);
});

it('faktur terbit tidak bisa diubah, dihapus, atau diterbitkan dua kali', function () {
    $invoice = issuedInvoice($this->customer);

    $this->actingAs($this->staff)->put("/invoices/{$invoice->id}", invoicePayload($this->customer, 1))->assertSessionHasErrors('status');
    $this->actingAs($this->staff)->delete("/invoices/{$invoice->id}")->assertSessionHasErrors('status');
    $this->actingAs($this->staff)->post("/invoices/{$invoice->id}/issue")->assertSessionHasErrors('status');
    $this->actingAs($this->staff)->get("/invoices/{$invoice->id}/edit")->assertForbidden();
    expect(JournalEntry::count())->toBe(1);
});

it('draf yang dihapus tidak membuat nomor faktur bolong', function () {
    $draft = draftInvoice($this->customer);
    issuedInvoice($this->customer);
    $this->actingAs($this->staff)->delete("/invoices/{$draft->id}")->assertSessionHasNoErrors();

    expect(issuedInvoice($this->customer)->number)->toBe('INV-202612-0002');
});

it('manajer membatalkan faktur: jurnal dibalik, nomor tetap tercatat', function () {
    $invoice = issuedInvoice($this->customer);

    $this->actingAs($this->staff)->post("/invoices/{$invoice->id}/void", ['reason' => 'Salah harga'])->assertForbidden();
    $this->actingAs(manager())->post("/invoices/{$invoice->id}/void", ['reason' => 'Salah harga'])->assertSessionHasNoErrors();

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Void)->and($invoice->number)->toBe('INV-202612-0001')
        ->and(balanceOf('1210'))->toBe(0)->and(balanceOf('4120'))->toBe(0)->and(balanceOf('2210'))->toBe(0)
        ->and(JournalEntry::count())->toBe(2);
});

it('faktur yang sudah dibayar tidak bisa dibatalkan sebelum pembayarannya dibatalkan', function () {
    $invoice = issuedInvoice($this->customer);
    payInvoice($invoice, 1_000_000);

    $this->actingAs(manager())->post("/invoices/{$invoice->id}/void", ['reason' => 'Salah harga'])
        ->assertSessionHasErrors(['reason' => 'Faktur sudah menerima pembayaran. Batalkan dulu pembayarannya.']);
});

it('perubahan tarif PPN tidak mengubah draf lama', function () {
    $draft = draftInvoice($this->customer);
    config(['accounting.tax_rate' => 12]);

    $this->actingAs($this->staff)->put("/invoices/{$draft->id}", invoicePayload($this->customer, 20_000_000))->assertSessionHasNoErrors();
    expect($draft->refresh()->tax_amount)->toBe(2_200_000)->and(draftInvoice($this->customer)->tax_amount)->toBe(1_200_000);
});

it('menduplikat faktur menjadi draf baru dengan tanggal hari ini', function () {
    $invoice = issuedInvoice($this->customer);
    $this->actingAs($this->staff)->post("/invoices/{$invoice->id}/duplicate")->assertRedirect();

    $copy = Invoice::query()->whereNull('number')->sole();
    expect($copy->total)->toBe($invoice->total)->and($copy->due_date->toDateString())->toBe('2027-01-13');
});

it('memvalidasi tanggal, akun pendapatan, dan baris kosong', function () {
    $post = fn (array $extra) => $this->actingAs($this->staff)->post('/invoices', invoicePayload($this->customer, extra: $extra));

    $post(['issue_date' => '2026-12-15'])->assertSessionHasErrors('issue_date');
    $post(['due_date' => '2026-12-01'])->assertSessionHasErrors('due_date');
    $post(['items' => []])->assertSessionHasErrors('items');
    $post(['items' => [['account_id' => acc('5110'), 'description' => 'Bukan pendapatan', 'quantity' => 1, 'unit_price' => 1]]])->assertSessionHasErrors('items.0.account_id');
});

it('filter jatuh tempo hanya menampilkan faktur yang lewat tanggal dan belum lunas', function () {
    $late = issuedInvoice($this->customer, extra: ['issue_date' => '2026-11-01', 'due_date' => '2026-12-13']);
    issuedInvoice($this->customer, extra: ['due_date' => '2026-12-14']); // jatuh tempo hari ini belum terlambat
    $paid = issuedInvoice($this->customer, extra: ['issue_date' => '2026-11-01', 'due_date' => '2026-12-01']);
    payInvoice($paid, $paid->total);

    $this->actingAs($this->staff)->get('/invoices?status=overdue')->assertInertia(fn (Assert $page) => $page
        ->has('invoices.data', 1)->where('invoices.data.0.id', $late->id)->where('invoices.data.0.is_overdue', true));
});
