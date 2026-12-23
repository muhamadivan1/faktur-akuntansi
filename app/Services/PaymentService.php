<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penerimaan pembayaran:   Debit Kas/Bank   |   Kredit Piutang Usaha
 *
 * Satu pembayaran boleh dibagi ke beberapa faktur milik pelanggan yang sama.
 */
class PaymentService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * @param  array{customer_id:int, account_id:int, date:string, reference?:string|null}  $data
     * @param  list<array{invoice_id:int, amount:int}>  $allocations
     */
    public function record(array $data, array $allocations, User $by): Payment
    {
        $allocations = array_values(array_filter($allocations, fn ($a) => (int) $a['amount'] > 0));
        if ($allocations === []) {
            throw ValidationException::withMessages(['allocations' => 'Isi jumlah bayar minimal untuk satu faktur.']);
        }

        return DB::transaction(function () use ($data, $allocations, $by) {
            $amounts = array_column($allocations, 'amount', 'invoice_id');
            // Kunci semua faktur dengan urutan id yang tetap: dua kasir tidak bisa melunasi faktur yang sama
            // dua kali, dan tidak saling menunggu (deadlock)
            $invoices = Invoice::query()->whereIn('id', array_keys($amounts))->orderBy('id')->lockForUpdate()->get();

            if ($invoices->count() !== count($amounts) || $invoices->contains(fn ($i) => $i->customer_id !== (int) $data['customer_id'])) {
                throw ValidationException::withMessages(['allocations' => 'Ada faktur yang bukan milik pelanggan ini.']);
            }
            foreach ($invoices as $invoice) {
                $amount = (int) $amounts[$invoice->id];
                if ($amount > $invoice->outstanding()) {
                    throw ValidationException::withMessages(['allocations' => "Pembayaran untuk {$invoice->number} melebihi sisa tagihan (Rp ".number_format($invoice->outstanding(), 0, ',', '.').').']);
                }
                if ($invoice->issue_date->toDateString() > $data['date']) {
                    throw ValidationException::withMessages(['date' => "Tanggal bayar lebih awal dari tanggal faktur {$invoice->number}."]);
                }
            }

            $total = (int) array_sum($amounts);
            $payment = Payment::create([
                ...$data, 'number' => DocumentNumber::next(Payment::class, 'RCV', $data['date']), 'amount' => $total, 'created_by' => $by->id,
            ]);
            foreach ($invoices as $invoice) {
                $amount = (int) $amounts[$invoice->id];
                $payment->allocations()->create(['invoice_id' => $invoice->id, 'amount' => $amount]);
                $this->applyPaid($invoice, $invoice->paid_amount + $amount);
            }

            $payment->load('customer');
            $this->ledger->post($data['date'], "Pembayaran {$payment->number} · {$payment->customer->name}", [
                ['account_id' => $data['account_id'], 'debit' => $total],
                ['account_id' => Account::system('receivable')->id, 'credit' => $total],
            ], $by, $payment);

            return $payment;
        });
    }

    /** Batalkan pembayaran (mis. salah catat / transfer ditolak bank): sisa tagihan faktur kembali. */
    public function void(Payment $payment, string $reason, User $by): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $by) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Pembayaran ini sudah dibatalkan.']);
            }

            $amounts = $payment->allocations()->pluck('amount', 'invoice_id');
            foreach (Invoice::query()->whereIn('id', $amounts->keys())->orderBy('id')->lockForUpdate()->get() as $invoice) {
                $this->applyPaid($invoice, $invoice->paid_amount - $amounts[$invoice->id]);
            }

            $entry = JournalEntry::query()->where('source_type', 'payment')->where('source_id', $payment->id)->whereNull('reversal_of_id')->sole();
            $this->ledger->reverse($entry, $reason, $by);
            $payment->update(['voided_at' => now(), 'void_reason' => $reason]);

            return $payment;
        });
    }

    private function applyPaid(Invoice $invoice, int $paid): void
    {
        $invoice->update(['paid_amount' => $paid, 'status' => InvoiceStatus::fromPayment($invoice->total, $paid)]);
    }
}
