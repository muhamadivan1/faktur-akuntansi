<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseStatus;
use App\Http\Requests\ExpenseRequest;
use App\Models\Expense;
use App\Services\ExpenseService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $service) {}

    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();
        $q = $request->string('q')->trim()->toString();

        return Inertia::render('Expenses/Index', [
            'expenses' => Expense::query()->with('account:id,name', 'cashAccount:id,name', 'creator:id,name', 'reviewer:id,name')
                ->when(ExpenseStatus::tryFrom($status), fn ($query, $s) => $query->where('status', $s->value))
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('vendor', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%")))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()->through(fn (Expense $e) => Present::expense($e, $request->user())),
            'filters' => ['status' => $status ?: null, 'q' => $q],
            'statuses' => Options::enum(ExpenseStatus::class),
            'accounts' => Options::accounts('expense'),
            'cash_accounts' => Options::cashAccounts(),
            'today' => today()->toDateString(),
        ]);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $expense = $this->service->submit($request->validated(), $request->user());

        return back()->with('success', "{$expense->number} diajukan dan menunggu persetujuan manajer.");
    }

    public function approve(Request $request, Expense $expense): RedirectResponse
    {
        $this->service->approve($expense, $request->user());

        return back()->with('success', "{$expense->number} disetujui dan dijurnal.");
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:200']], [], ['note' => 'alasan']);
        $this->service->reject($expense, $data['note'], $request->user());

        return back()->with('success', "{$expense->number} ditolak.");
    }
}
