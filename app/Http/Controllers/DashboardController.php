<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Invoice;
use App\Services\FinancialReports;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FinancialReports $reports): Response
    {
        $today = CarbonImmutable::today();
        $aging = $reports->receivableAging()['totals'];
        $month = $reports->incomeStatement($today->startOfMonth()->toDateString(), $today->toDateString());
        $cash = $reports->cashBalances();
        $pending = Expense::query()->where('status', ExpenseStatus::Submitted->value);

        return Inertia::render('Dashboard', [
            'summary' => [
                'period' => $today->format('Y-m'),
                'cash' => $cash->sum('balance'),
                'receivable' => $aging['total'],
                'overdue' => $aging['total'] - $aging['current'],
                'revenue' => $month['total_revenue'],
                'net_income' => $month['net_income'],
                'draft_count' => Invoice::query()->where('status', 'draft')->count(),
            ],
            'cash_accounts' => $cash->map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'balance' => $a['balance']]),
            'monthly' => $reports->monthly($today),
            'aging' => $aging,
            'overdue_invoices' => Invoice::query()->overdue()->with('customer:id,name')->orderBy('due_date')->limit(6)->get()->map(fn ($i) => Present::invoice($i)),
            'pending_count' => (clone $pending)->count(),
            'pending_expenses' => $pending->with('account:id,name', 'cashAccount:id,name', 'creator:id,name', 'reviewer:id,name')->orderBy('date')->limit(5)->get()
                ->map(fn ($e) => Present::expense($e, $request->user())),
        ]);
    }
}
