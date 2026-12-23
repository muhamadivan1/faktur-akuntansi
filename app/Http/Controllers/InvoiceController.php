<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Http\Requests\InvoiceRequest;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Services\InvoiceService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $service) {}

    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();
        $q = $request->string('q')->trim()->toString();

        return Inertia::render('Invoices/Index', [
            'invoices' => Invoice::query()->with('customer:id,name')
                ->when($status === 'overdue', fn ($query) => $query->overdue())
                ->when(InvoiceStatus::tryFrom($status), fn ($query, $s) => $query->where('status', $s->value))
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%"))))
                ->orderByDesc('issue_date')->orderByDesc('id')
                ->paginate(20)->withQueryString()->through(fn (Invoice $i) => Present::invoice($i)),
            'filters' => ['status' => $status ?: null, 'q' => $q],
            'statuses' => Options::enum(InvoiceStatus::class),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request->integer('customer') ?: null);
    }

    public function edit(Invoice $invoice): Response
    {
        abort_unless($invoice->status === InvoiceStatus::Draft, 403);

        return $this->form($invoice->load('items'), null);
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(InvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        return $this->save($request, $invoice);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load('customer', 'items.account:id,code,name', 'creator:id,name', 'allocations.payment.account:id,name');
        $isManager = $request->user()->isManager();

        return Inertia::render('Invoices/Show', [
            'invoice' => $this->detail($invoice) + [
                'creator' => $invoice->creator->name,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'voided_at' => $invoice->voided_at?->toIso8601String(),
                'void_reason' => $invoice->void_reason,
            ],
            'customer' => $invoice->customer->only('id', 'name', 'address', 'email', 'phone'),
            'payments' => $invoice->allocations->sortBy('id')->map(fn ($a) => [
                'id' => $a->payment->id, 'number' => $a->payment->number, 'date' => $a->payment->date->toDateString(),
                'account' => $a->payment->account->name, 'amount' => $a->amount, 'is_void' => $a->payment->voided_at !== null,
            ])->values(),
            'journals' => JournalEntry::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->withSum('lines as total', 'debit')->orderBy('id')->get()->map(fn ($j) => Present::journal($j)),
            'can' => [
                'edit' => $invoice->status === InvoiceStatus::Draft,
                'pay' => $invoice->status->isOutstanding(),
                'void' => $isManager && $invoice->status === InvoiceStatus::Issued,
            ],
        ]);
    }

    /** Versi cetak (tanpa sidebar) untuk disimpan sebagai PDF lewat dialog cetak browser. */
    public function print(Invoice $invoice): Response
    {
        $invoice->load('customer', 'items.account:id,code,name');

        return Inertia::render('Invoices/Print', [
            'invoice' => $this->detail($invoice),
            'customer' => $invoice->customer->only('name', 'address', 'email', 'phone', 'tax_number'),
            'company' => config('accounting.company'),
        ]);
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $invoice = $this->service->issue($invoice, $request->user());

        return back()->with('success', "Faktur {$invoice->number} terbit dan sudah dijurnal.");
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:150']], [], ['reason' => 'alasan']);
        $this->service->void($invoice, $data['reason'], $request->user());

        return back()->with('success', "Faktur {$invoice->number} dibatalkan, jurnal pembalik dibuat.");
    }

    public function duplicate(Request $request, Invoice $invoice): RedirectResponse
    {
        $copy = $this->service->duplicate($invoice, $request->user());

        return redirect()->route('invoices.edit', $copy)->with('success', 'Draf baru dibuat dari faktur ini. Periksa lalu terbitkan.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->service->deleteDraft($invoice);

        return redirect()->route('invoices.index')->with('success', 'Draf faktur dihapus.');
    }

    private function save(InvoiceRequest $request, ?Invoice $invoice): RedirectResponse
    {
        // Satu transaksi: bila penerbitan gagal (mis. buku sudah ditutup), draf baru juga tidak tersimpan dobel
        $saved = DB::transaction(function () use ($request, $invoice) {
            $saved = $this->service->save($invoice, $request->validated(), $request->user());

            return $request->boolean('and_issue') ? $this->service->issue($saved, $request->user()) : $saved;
        });

        return redirect()->route('invoices.show', $saved)
            ->with('success', $saved->number ? "Faktur {$saved->number} terbit dan sudah dijurnal." : 'Draf faktur disimpan.');
    }

    private function form(?Invoice $invoice, ?int $presetCustomer): Response
    {
        return Inertia::render('Invoices/Form', [
            'invoice' => $invoice ? [
                'id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'issue_date' => $invoice->issue_date->toDateString(),
                'due_date' => $invoice->due_date->toDateString(), 'with_tax' => $invoice->tax_rate > 0, 'notes' => $invoice->notes,
                'items' => $invoice->items->map(fn ($i) => $i->only('account_id', 'description', 'quantity', 'unit_price')),
            ] : null,
            'preset_customer' => $presetCustomer,
            'today' => today()->toDateString(),
            'customers' => Options::customers(),
            'accounts' => Options::accounts('revenue'),
            'tax_rate' => $invoice && $invoice->tax_rate > 0 ? $invoice->tax_rate : config('accounting.tax_rate'),
            'max_lines' => config('accounting.max_lines'),
        ]);
    }

    private function detail(Invoice $invoice): array
    {
        return Present::invoice($invoice) + $invoice->only('subtotal', 'tax_rate', 'tax_amount', 'notes') + [
            'items' => $invoice->items->map(fn ($i) => $i->only('id', 'description', 'quantity', 'unit_price', 'line_total') + ['account' => "{$i->account->code} {$i->account->name}"]),
        ];
    }
}
