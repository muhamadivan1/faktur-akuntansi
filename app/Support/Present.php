<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\User;

/**
 * Mengubah model menjadi array untuk props Inertia. Satu bentuk per jenis baris dipakai di semua
 * halaman (dan ditiru persis oleh mode demo), jadi tipe TypeScript cukup didefinisikan sekali.
 */
class Present
{
    public static function invoice(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'customer' => ['id' => $i->customer->id, 'name' => $i->customer->name],
            'issue_date' => $i->issue_date->toDateString(),
            'due_date' => $i->due_date->toDateString(),
            'status' => $i->status->value,
            'status_label' => $i->status->label(),
            'is_overdue' => $i->isOverdue(),
            'total' => $i->total,
            'paid_amount' => $i->paid_amount,
            'outstanding' => $i->outstanding(),
        ];
    }

    public static function payment(Payment $p): array
    {
        return [
            'id' => $p->id,
            'number' => $p->number,
            'date' => $p->date->toDateString(),
            'customer' => ['id' => $p->customer->id, 'name' => $p->customer->name],
            'account' => $p->account->name,
            'amount' => $p->amount,
            'reference' => $p->reference,
            'is_void' => $p->voided_at !== null,
        ];
    }

    public static function expense(Expense $e, User $viewer): array
    {
        return [
            'id' => $e->id,
            'number' => $e->number,
            'date' => $e->date->toDateString(),
            'vendor' => $e->vendor,
            'description' => $e->description,
            'account' => $e->account->name,
            'cash_account' => $e->cashAccount->name,
            'amount' => $e->amount,
            'status' => $e->status->value,
            'status_label' => $e->status->label(),
            'creator' => $e->creator->name,
            'reviewer' => $e->reviewer?->name,
            'review_note' => $e->review_note,
            'can_review' => $viewer->isManager() && $e->status->value === 'submitted' && $e->created_by !== $viewer->id,
        ];
    }

    /** Memerlukan withSum('lines as total', 'debit'). */
    public static function journal(JournalEntry $j): array
    {
        return [
            'id' => $j->id,
            'number' => $j->number,
            'date' => $j->date->toDateString(),
            'description' => $j->description,
            'source_type' => $j->source_type,
            'source_id' => $j->source_id,
            'is_reversal' => $j->reversal_of_id !== null,
            'total' => (int) $j->total,
        ];
    }

    public static function accountOption(Account $a): array
    {
        return ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type->value];
    }
}
