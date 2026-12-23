<?php

use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\LedgerAudit;
use App\Services\PaymentService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/*
| Tes Feature memakai database MySQL "akuntansi_test" (lihat phpunit.xml) dan dibungkus transaksi.
| Bagan akun standar selalu tersedia, dan setelah SETIAP tes keutuhan buku besar diperiksa
| dengan LedgerAudit: jurnal seimbang, dibayar = alokasi, piutang = sisa faktur.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    ->beforeEach(function () {
        freezeAt('2026-12-14 09:00');
        (new AccountSeeder)->run();
    })
    ->afterEach(fn () => expect((new LedgerAudit)->run())->toBe([]))
    ->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** Bekukan waktu, contoh: freezeAt('2026-12-14 09:00'). */
function freezeAt(string $datetime): void
{
    Carbon::setTestNow(Carbon::parse($datetime, 'Asia/Jakarta'));
}

function manager(): User
{
    return User::factory()->manager()->create();
}

function staff(): User
{
    return User::factory()->finance()->create();
}

/** Id akun dari kodenya, mis. acc('1120') = Bank Operasional. */
function acc(string $code): int
{
    return Account::query()->where('code', $code)->valueOrFail('id');
}

/** Saldo akun menurut saldo normalnya, dihitung langsung dari jurnal. */
function balanceOf(string $code): int
{
    $account = Account::query()->where('code', $code)->withSum('lines as d', 'debit')->withSum('lines as c', 'credit')->firstOrFail();

    return $account->type->balance((int) $account->d, (int) $account->c);
}

/** Isi form faktur: satu baris jasa senilai $price, default kena PPN 11%. */
function invoicePayload(Customer $customer, int $price = 10_000_000, array $extra = []): array
{
    return [
        'customer_id' => $customer->id, 'issue_date' => '2026-12-14', 'due_date' => '2027-01-13', 'with_tax' => true, 'notes' => null,
        'items' => [['account_id' => acc('4120'), 'description' => 'Jasa', 'quantity' => 1, 'unit_price' => $price]],
        ...$extra,
    ];
}

function draftInvoice(?Customer $customer = null, int $price = 10_000_000, array $extra = []): Invoice
{
    return app(InvoiceService::class)->save(null, invoicePayload($customer ?? Customer::factory()->create(), $price, $extra), staff());
}

function issuedInvoice(?Customer $customer = null, int $price = 10_000_000, array $extra = []): Invoice
{
    return app(InvoiceService::class)->issue(draftInvoice($customer, $price, $extra), staff());
}

function payInvoice(Invoice $invoice, int $amount, string $date = '2026-12-14'): Payment
{
    return app(PaymentService::class)->record(
        ['customer_id' => $invoice->customer_id, 'account_id' => acc('1120'), 'date' => $date],
        [['invoice_id' => $invoice->id, 'amount' => $amount]],
        staff(),
    );
}
