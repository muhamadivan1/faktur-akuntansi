<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Siklus faktur: draf bebas diubah, tetapi begitu terbit isinya terkunci dan langsung dijurnal:
 *
 *   Debit  Piutang Usaha        total
 *   Kredit Pendapatan (per akun)       subtotal
 *   Kredit Utang PPN                   PPN (bila ada)
 */
class InvoiceService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Total faktur dalam rupiah utuh. PPN dihitung sekali dari subtotal (bukan per baris).
     * Rumus yang sama ada di resources/js/lib/invoice.ts untuk pratinjau.
     *
     * @param  list<array{quantity:int, unit_price:int}>  $items
     * @return array{subtotal:int, tax_amount:int, total:int}
     */
    public static function totals(array $items, float $taxRate): array
    {
        $subtotal = array_sum(array_map(fn ($i) => (int) $i['quantity'] * (int) $i['unit_price'], $items));
        $tax = (int) round($subtotal * $taxRate / 100);

        return ['subtotal' => $subtotal, 'tax_amount' => $tax, 'total' => $subtotal + $tax];
    }

    /**
     * Simpan draf (baru bila $invoice null).
     *
     * @param  array{customer_id:int, issue_date:string, due_date:string, with_tax:bool, notes?:string|null, items:list<array<string, mixed>>}  $data
     */
    public function save(?Invoice $invoice, array $data, User $by): Invoice
    {
        if ($invoice) {
            $this->ensureDraft($invoice, 'Faktur yang sudah terbit tidak bisa diubah.');
        }

        return DB::transaction(function () use ($invoice, $data, $by) {
            // Draf lama mempertahankan tarifnya; tarif baru hanya untuk faktur baru
            $rate = $data['with_tax'] ? ($invoice && $invoice->tax_rate > 0 ? $invoice->tax_rate : config('accounting.tax_rate')) : 0;
            $fields = [
                'customer_id' => $data['customer_id'], 'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'],
                'tax_rate' => $rate, 'notes' => $data['notes'] ?? null, ...self::totals($data['items'], $rate),
            ];
            if ($invoice) {
                $invoice->update($fields);
                $invoice->items()->delete();
            } else {
                $invoice = Invoice::create([...$fields, 'created_by' => $by->id]);
            }
            foreach ($data['items'] as $item) {
                $invoice->items()->create([
                    'account_id' => $item['account_id'], 'description' => $item['description'], 'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'], 'line_total' => $item['quantity'] * $item['unit_price'],
                ]);
            }

            return $invoice;
        });
    }

    /** Terbitkan: beri nomor, kunci isi, dan catat ke buku besar dalam satu transaksi. */
    public function issue(Invoice $invoice, User $by): Invoice
    {
        return DB::transaction(function () use ($invoice, $by) {
            // Kunci baris: klik ganda / dua orang menerbitkan bersamaan hanya menghasilkan satu jurnal
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureDraft($invoice, 'Faktur ini sudah terbit.');
            if ($invoice->total <= 0) {
                throw ValidationException::withMessages(['items' => 'Total faktur harus lebih dari nol.']);
            }

            $date = $invoice->issue_date->toDateString();
            $invoice->update(['number' => DocumentNumber::next(Invoice::class, 'INV', $date), 'status' => InvoiceStatus::Issued, 'issued_at' => now()]);
            $invoice->load('customer', 'items');

            $lines = [['account_id' => Account::system('receivable')->id, 'debit' => $invoice->total]];
            foreach ($invoice->items->groupBy('account_id') as $accountId => $items) {
                if ($items->sum('line_total') > 0) {
                    $lines[] = ['account_id' => $accountId, 'credit' => $items->sum('line_total')];
                }
            }
            if ($invoice->tax_amount > 0) {
                $lines[] = ['account_id' => Account::system('tax_payable')->id, 'credit' => $invoice->tax_amount];
            }
            $this->ledger->post($date, "Faktur {$invoice->number} · {$invoice->customer->name}", $lines, $by, $invoice);

            return $invoice;
        });
    }

    /** Batalkan faktur terbit: jurnalnya dibalik, nomornya tetap ada di daftar dengan status Batal. */
    public function void(Invoice $invoice, string $reason, User $by): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason, $by) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== InvoiceStatus::Issued) {
                throw ValidationException::withMessages(['reason' => $invoice->status->isOutstanding() || $invoice->status === InvoiceStatus::Paid
                    ? 'Faktur sudah menerima pembayaran. Batalkan dulu pembayarannya.'
                    : 'Hanya faktur terbit yang bisa dibatalkan.']);
            }

            $entry = JournalEntry::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereNull('reversal_of_id')->sole();
            $this->ledger->reverse($entry, $reason, $by);
            $invoice->update(['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason]);

            return $invoice;
        });
    }

    /** Draf belum punya nomor dan belum dijurnal, jadi aman dihapus. */
    public function deleteDraft(Invoice $invoice): void
    {
        $this->ensureDraft($invoice, 'Faktur yang sudah terbit tidak bisa dihapus. Gunakan Batalkan.');
        $invoice->delete();
    }

    /** Draf baru dengan isi yang sama (tagihan rutin bulanan). */
    public function duplicate(Invoice $invoice, User $by): Invoice
    {
        $invoice->loadMissing('items', 'customer');
        $today = CarbonImmutable::today();

        return $this->save(null, [
            'customer_id' => $invoice->customer_id,
            'issue_date' => $today->toDateString(),
            'due_date' => $today->addDays($invoice->customer->payment_terms)->toDateString(),
            'with_tax' => $invoice->tax_rate > 0,
            'notes' => $invoice->notes,
            'items' => $invoice->items->map(fn ($i) => $i->only('account_id', 'description', 'quantity', 'unit_price'))->all(),
        ], $by);
    }

    private function ensureDraft(Invoice $invoice, string $message): void
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
