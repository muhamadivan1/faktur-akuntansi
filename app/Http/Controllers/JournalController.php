<?php

namespace App\Http\Controllers;

use App\Http\Requests\JournalRequest;
use App\Models\JournalEntry;
use App\Services\LedgerService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JournalController extends Controller
{
    public function __construct(private LedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();
        $source = $request->string('source')->toString();

        return Inertia::render('Journals/Index', [
            'journals' => JournalEntry::query()->withSum('lines as total', 'debit')
                ->when($source === 'manual', fn ($query) => $query->whereNull('source_type'))
                ->when(in_array($source, ['invoice', 'payment', 'expense'], true), fn ($query) => $query->where('source_type', $source))
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%")))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()->through(fn (JournalEntry $j) => Present::journal($j)),
            'filters' => ['q' => $q, 'source' => $source ?: null],
        ]);
    }

    public function show(Request $request, JournalEntry $journal): Response
    {
        $journal->load('lines.account:id,code,name', 'creator:id,name', 'reversalOf:id,number', 'reversedBy:id,number,reversal_of_id')->loadSum('lines as total', 'debit');

        return Inertia::render('Journals/Show', [
            'journal' => Present::journal($journal) + [
                'creator' => $journal->creator->name,
                'created_at' => $journal->created_at->toIso8601String(),
                'reversal_of' => $journal->reversalOf?->only('id', 'number'),
                'reversed_by' => $journal->reversedBy?->only('id', 'number'),
                'lines' => $journal->lines->map(fn ($l) => $l->only('id', 'debit', 'credit', 'memo') + ['account' => $l->account->only('id', 'code', 'name')]),
            ],
            // Jurnal otomatis dikoreksi lewat dokumennya (batalkan faktur/pembayaran), bukan langsung di sini
            'can' => ['reverse' => $request->user()->isManager() && ! $journal->source_type && ! $journal->reversal_of_id && ! $journal->reversedBy],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Journals/Form', ['accounts' => Options::accounts(), 'today' => today()->toDateString(), 'max_lines' => config('accounting.max_lines')]);
    }

    public function store(JournalRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $journal = $this->ledger->postManual($data['date'], $data['description'], $data['lines'], $request->user());

        return redirect()->route('journals.show', $journal)->with('success', "Jurnal {$journal->number} diposting.");
    }

    public function reverse(Request $request, JournalEntry $journal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:150']], [], ['reason' => 'alasan']);
        if ($journal->source_type !== null) {
            throw ValidationException::withMessages(['reason' => 'Jurnal otomatis dibatalkan lewat dokumen asalnya.']);
        }
        $reversal = $this->ledger->reverse($journal, $data['reason'], $request->user());

        return redirect()->route('journals.show', $reversal)->with('success', "Jurnal pembalik {$reversal->number} dibuat.");
    }
}
