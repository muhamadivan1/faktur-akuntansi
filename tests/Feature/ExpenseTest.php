<?php

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Services\ExpenseService;

beforeEach(function () {
    $this->staff = staff();
    $this->manager = manager();
    $this->payload = ['date' => '2026-12-14', 'vendor' => 'Toko ATK', 'description' => 'Kertas A4', 'account_id' => acc('5170'), 'cash_account_id' => acc('1110'), 'amount' => 250_000];
});

it('pengeluaran baru belum memengaruhi buku besar dan manajer diberi tahu', function () {
    $this->actingAs($this->staff)->post('/expenses', $this->payload)->assertSessionHasNoErrors();

    expect(Expense::sole()->number)->toBe('EXP-202612-0001')->and(balanceOf('5170'))->toBe(0)
        ->and($this->manager->notifications()->first()->data['kind'])->toBe('expense_submitted');
});

it('persetujuan manajer menjurnal beban dan kas', function () {
    $expense = app(ExpenseService::class)->submit($this->payload, $this->staff);

    $this->actingAs($this->staff)->post("/expenses/{$expense->id}/approve")->assertForbidden();
    $this->actingAs($this->manager)->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();

    expect($expense->refresh()->status)->toBe(ExpenseStatus::Approved)->and(balanceOf('5170'))->toBe(250_000)->and(balanceOf('1110'))->toBe(-250_000)
        ->and($this->staff->notifications()->first()->data['kind'])->toBe('expense_approved');

    $this->actingAs($this->manager)->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('status');
});

it('manajer tidak bisa menyetujui pengeluaran yang ia ajukan sendiri', function () {
    $expense = app(ExpenseService::class)->submit($this->payload, $this->manager);

    $this->actingAs($this->manager)->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('status');
    $this->actingAs(manager())->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();
});

it('penolakan wajib beralasan dan tidak membuat jurnal', function () {
    $expense = app(ExpenseService::class)->submit($this->payload, $this->staff);

    $this->actingAs($this->manager)->post("/expenses/{$expense->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->manager)->post("/expenses/{$expense->id}/reject", ['note' => 'Di luar anggaran'])->assertSessionHasNoErrors();
    expect($expense->refresh()->status)->toBe(ExpenseStatus::Rejected)->and(balanceOf('5170'))->toBe(0);
});

it('hanya akun beban dan kas/bank yang bisa dipilih', function () {
    $this->actingAs($this->staff)->post('/expenses', [...$this->payload, 'account_id' => acc('4110'), 'cash_account_id' => acc('1210')])->assertSessionHasErrors(['account_id', 'cash_account_id']);
});
