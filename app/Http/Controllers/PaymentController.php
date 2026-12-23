<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $service) {}

    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();

        return Inertia::render('Payments/Index', [
            'payments' => Payment::query()->with('customer:id,name', 'account:id,name')
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('reference', 'like', "%{$q}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%"))))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()->through(fn (Payment $p) => Present::payment($p)),
            'filters' => ['q' => $q],
        ]);
    }

    /** Form pembayaran: pilih pelanggan, lalu isi jumlah untuk tiap faktur yang belum lunas. */
    public function create(Request $request): Response
    {
        return Inertia::render('Payments/Form', [
            'customer_id' => $request->integer('customer') ?: null,
            'invoice_id' => $request->integer('invoice') ?: null,
            'today' => today()->toDateString(),
            'cash_accounts' => Options::cashAccounts(),
            'open_invoices' => Invoice::query()->outstanding()->with('customer:id,name')->orderBy('due_date')->orderBy('id')->get()->map(fn ($i) => Present::invoice($i)),
        ]);
    }

    public function store(PaymentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $payment = $this->service->record($request->safe()->only('customer_id', 'account_id', 'date', 'reference'), $data['allocations'], $request->user());

        return redirect()->route('payments.show', $payment)->with('success', "Pembayaran {$payment->number} dicatat.");
    }

    public function show(Request $request, Payment $payment): Response
    {
        $payment->load('customer:id,name', 'account:id,name', 'creator:id,name', 'allocations.invoice');

        return Inertia::render('Payments/Show', [
            'payment' => Present::payment($payment) + [
                'creator' => $payment->creator->name,
                'created_at' => $payment->created_at->toIso8601String(),
                'voided_at' => $payment->voided_at?->toIso8601String(),
                'void_reason' => $payment->void_reason,
            ],
            'allocations' => $payment->allocations->map(fn ($a) => ['invoice_id' => $a->invoice_id, 'number' => $a->invoice->number, 'invoice_total' => $a->invoice->total, 'amount' => $a->amount]),
            'journals' => JournalEntry::query()->where('source_type', 'payment')->where('source_id', $payment->id)->withSum('lines as total', 'debit')->orderBy('id')->get()->map(fn ($j) => Present::journal($j)),
            'can' => ['void' => $request->user()->isManager() && $payment->voided_at === null],
        ]);
    }

    public function void(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:150']], [], ['reason' => 'alasan']);
        $this->service->void($payment, $data['reason'], $request->user());

        return back()->with('success', "Pembayaran {$payment->number} dibatalkan, sisa tagihan faktur dikembalikan.");
    }
}
