<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;
use App\Notifications\AccountingNotification;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Pengeluaran dengan persetujuan:   Debit Beban   |   Kredit Kas/Bank
 * Pengaju tidak boleh menyetujui pengeluarannya sendiri (pemisahan tugas).
 */
class ExpenseService
{
    public function __construct(private LedgerService $ledger) {}

    /** @param  array{date:string, vendor:string, description:string, account_id:int, cash_account_id:int, amount:int}  $data */
    public function submit(array $data, User $by): Expense
    {
        $expense = DB::transaction(function () use ($data, $by) {
            $this->ledger->ensurePeriodOpen($data['date']);

            return Expense::create([...$data, 'number' => DocumentNumber::next(Expense::class, 'EXP', $data['date']), 'created_by' => $by->id]);
        });

        Notification::send(User::activeWithRole(Role::Manager)->where('id', '!=', $by->id)->get(), new AccountingNotification(
            'expense_submitted', 'Pengeluaran menunggu persetujuan',
            "{$by->name} mengajukan {$expense->number} ({$expense->vendor}) Rp ".number_format($expense->amount, 0, ',', '.').'.',
            'expenses.index', ['status' => 'submitted'],
        ));

        return $expense;
    }

    public function approve(Expense $expense, User $by): Expense
    {
        return DB::transaction(function () use ($expense, $by) {
            $expense = $this->lockSubmitted($expense, $by);
            $expense->update(['status' => ExpenseStatus::Approved, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
            $this->ledger->post($expense->date->toDateString(), "Pengeluaran {$expense->number} · {$expense->vendor}", [
                ['account_id' => $expense->account_id, 'debit' => $expense->amount, 'memo' => $expense->description],
                ['account_id' => $expense->cash_account_id, 'credit' => $expense->amount],
            ], $by, $expense);
            $this->notifyCreator($expense, 'expense_approved', 'Pengeluaran disetujui', "{$by->name} menyetujui {$expense->number}.");

            return $expense;
        });
    }

    public function reject(Expense $expense, string $note, User $by): Expense
    {
        return DB::transaction(function () use ($expense, $note, $by) {
            $expense = $this->lockSubmitted($expense, $by);
            $expense->update(['status' => ExpenseStatus::Rejected, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note]);
            $this->notifyCreator($expense, 'expense_rejected', 'Pengeluaran ditolak', "{$by->name} menolak {$expense->number}: {$note}");

            return $expense;
        });
    }

    private function lockSubmitted(Expense $expense, User $by): Expense
    {
        $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
        if ($expense->status !== ExpenseStatus::Submitted) {
            throw ValidationException::withMessages(['status' => 'Pengeluaran ini sudah diputuskan.']);
        }
        if ($expense->created_by === $by->id) {
            throw ValidationException::withMessages(['status' => 'Anda tidak boleh memutuskan pengeluaran yang Anda ajukan sendiri.']);
        }

        return $expense;
    }

    private function notifyCreator(Expense $expense, string $kind, string $title, string $message): void
    {
        User::query()->find($expense->created_by)?->notify(new AccountingNotification($kind, $title, $message, 'expenses.index', []));
    }
}
