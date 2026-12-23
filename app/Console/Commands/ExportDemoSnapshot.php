<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ekspor isi database (hasil seeder) menjadi JSON untuk mode demo di browser,
 * sehingga demo memakai data yang sama persis dengan aplikasi aslinya.
 * Waktu disimpan sebagai epoch milidetik, tanggal (tanpa jam) sebagai "YYYY-MM-DD".
 */
class ExportDemoSnapshot extends Command
{
    protected $signature = 'demo:export {path=resources/js/demo/snapshot.json}';

    protected $description = 'Ekspor data database ke JSON untuk mode demo (artefak / GitHub Pages)';

    public function handle(): int
    {
        $ms = fn ($dt) => $dt ? (int) Carbon::parse($dt)->getTimestampMs() : null;

        $snapshot = [
            'exported_at' => now()->getTimestampMs(),
            'config' => config('accounting'),
            'users' => User::orderBy('id')->get()->map(fn (User $u) => $u->only('id', 'name', 'email', 'department', 'phone', 'is_active') + [
                'role' => $u->role->value,
                'password' => 'Password123', // semua akun demo memakai password ini
            ]),
            'accounts' => Account::orderBy('id')->get()->map(fn (Account $a) => $a->only('id', 'code', 'name', 'is_cash', 'is_active', 'system_key') + ['type' => $a->type->value]),
            'customers' => Customer::orderBy('id')->get(['id', 'name', 'email', 'phone', 'address', 'tax_number', 'payment_terms', 'is_active']),
            'invoices' => Invoice::orderBy('id')->get()->map(fn (Invoice $i) => $i->only('id', 'number', 'customer_id', 'subtotal', 'tax_rate', 'tax_amount', 'total', 'paid_amount', 'notes', 'void_reason', 'created_by') + [
                'status' => $i->status->value, 'issue_date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date->toDateString(),
                'issued_at' => $ms($i->issued_at), 'voided_at' => $ms($i->voided_at),
            ]),
            'invoice_items' => InvoiceItem::orderBy('id')->get(['id', 'invoice_id', 'account_id', 'description', 'quantity', 'unit_price', 'line_total']),
            'payments' => Payment::orderBy('id')->get()->map(fn (Payment $p) => $p->only('id', 'number', 'customer_id', 'account_id', 'amount', 'reference', 'void_reason', 'created_by') + [
                'date' => $p->date->toDateString(), 'voided_at' => $ms($p->voided_at), 'created_at' => $ms($p->created_at),
            ]),
            'allocations' => PaymentAllocation::orderBy('id')->get(['id', 'payment_id', 'invoice_id', 'amount']),
            'expenses' => Expense::orderBy('id')->get()->map(fn (Expense $e) => $e->only('id', 'number', 'vendor', 'description', 'account_id', 'cash_account_id', 'amount', 'created_by', 'reviewed_by', 'review_note') + [
                'status' => $e->status->value, 'date' => $e->date->toDateString(),
            ]),
            'journals' => JournalEntry::orderBy('id')->get()->map(fn (JournalEntry $j) => $j->only('id', 'number', 'description', 'source_type', 'source_id', 'reversal_of_id', 'created_by') + [
                'date' => $j->date->toDateString(), 'created_at' => $ms($j->created_at),
            ]),
            'lines' => JournalLine::orderBy('id')->get(['id', 'journal_entry_id', 'account_id', 'debit', 'credit', 'memo']),
            'notifications' => DB::table('notifications')->orderBy('created_at')->get()->map(fn ($n) => [
                'id' => $n->id, 'user_id' => (int) $n->notifiable_id, 'data' => json_decode($n->data, true),
                'read_at' => $ms($n->read_at), 'created_at' => $ms($n->created_at),
            ]),
        ];

        $path = base_path($this->argument('path'));
        file_put_contents($path, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Snapshot demo ditulis ke {$this->argument('path')} (".count($snapshot['invoices']).' faktur, '.count($snapshot['journals']).' jurnal).');

        return self::SUCCESS;
    }
}
