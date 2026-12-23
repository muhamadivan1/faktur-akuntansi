<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Http\Requests\AccountRequest;
use App\Models\Account;
use App\Services\FinancialReports;
use App\Support\DateRange;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Bagan akun dan buku besar per akun. */
class AccountController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Accounts/Index', [
            'accounts' => Account::query()->withSum('lines as d', 'debit')->withSum('lines as c', 'credit')->orderBy('code')->get()
                ->map(fn (Account $a) => Present::accountOption($a) + [
                    'is_cash' => $a->is_cash, 'is_active' => $a->is_active, 'is_system' => $a->system_key !== null,
                    'balance' => $a->type->balance((int) $a->d, (int) $a->c),
                ]),
            'types' => Options::enum(AccountType::class),
        ]);
    }

    public function ledger(Request $request, Account $account, FinancialReports $reports): Response
    {
        [$from, $to] = DateRange::from($request);

        return Inertia::render('Accounts/Ledger', [
            'account' => Present::accountOption($account) + ['type_label' => $account->type->label()],
            'accounts' => Options::accounts(),
            'filters' => ['from' => $from, 'to' => $to],
            'ledger' => $reports->ledger($account, $from, $to),
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        Account::create($request->validated());

        return back()->with('success', 'Akun ditambahkan.');
    }

    public function update(AccountRequest $request, Account $account): RedirectResponse
    {
        $account->update($request->validated());

        return back()->with('success', 'Akun diperbarui.');
    }
}
