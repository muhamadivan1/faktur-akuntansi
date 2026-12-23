<?php

use App\Enums\AccountType;
use App\Enums\InvoiceStatus;
use App\Services\FinancialReports;
use App\Services\InvoiceService;

it('menghitung saldo menurut saldo normal jenis akun', function () {
    expect(AccountType::Asset->balance(100, 30))->toBe(70)
        ->and(AccountType::Expense->balance(100, 0))->toBe(100)
        ->and(AccountType::Liability->balance(30, 100))->toBe(70)
        ->and(AccountType::Revenue->balance(0, 100))->toBe(100)
        ->and(AccountType::Equity->balance(100, 30))->toBe(-70);
});

it('menghitung total faktur dan membulatkan PPN setengah ke atas', function () {
    $items = [['quantity' => 3, 'unit_price' => 2_400_000], ['quantity' => 1, 'unit_price' => 4_500_000]];

    expect(InvoiceService::totals($items, 11))->toBe(['subtotal' => 11_700_000, 'tax_amount' => 1_287_000, 'total' => 12_987_000])
        ->and(InvoiceService::totals($items, 0)['total'])->toBe(11_700_000)
        // 11% × 1.005 = 110,55 -> 111
        ->and(InvoiceService::totals([['quantity' => 1, 'unit_price' => 1_005]], 11)['tax_amount'])->toBe(111);
});

it('menentukan status faktur dari jumlah yang sudah dibayar', function () {
    expect(InvoiceStatus::fromPayment(100, 0))->toBe(InvoiceStatus::Issued)
        ->and(InvoiceStatus::fromPayment(100, 99))->toBe(InvoiceStatus::Partial)
        ->and(InvoiceStatus::fromPayment(100, 100))->toBe(InvoiceStatus::Paid);
});

it('mengelompokkan umur piutang tepat di batas hari', function (int $days, string $bucket) {
    expect(FinancialReports::agingBucket($days))->toBe($bucket);
})->with([[-5, 'current'], [0, 'current'], [1, 'd30'], [30, 'd30'], [31, 'd60'], [60, 'd60'], [90, 'd90'], [91, 'over90']]);
