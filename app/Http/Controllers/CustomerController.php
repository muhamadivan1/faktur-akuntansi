<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Support\Present;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();

        return Inertia::render('Customers/Index', [
            'customers' => Customer::query()
                // Sisa tagihan per pelanggan dalam satu query (tanpa N+1)
                ->withSum(['invoices as billed' => fn (Builder $i) => $i->outstanding()], 'total')
                ->withSum(['invoices as settled' => fn (Builder $i) => $i->outstanding()], 'paid_amount')
                ->when($q, fn ($query) => $query->where('name', 'like', "%{$q}%"))
                ->orderBy('name')->paginate(20)->withQueryString()
                ->through(fn (Customer $c) => $c->only('id', 'name', 'email', 'phone', 'address', 'tax_number', 'payment_terms', 'is_active') + ['outstanding' => (int) $c->billed - (int) $c->settled]),
            'filters' => ['q' => $q],
            'default_terms' => config('accounting.default_terms'),
        ]);
    }

    public function show(Customer $customer): Response
    {
        $invoices = $customer->invoices()->with('customer:id,name')->orderByDesc('issue_date')->orderByDesc('id')->get();

        return Inertia::render('Customers/Show', [
            'customer' => $customer->only('id', 'name', 'email', 'phone', 'address', 'tax_number', 'payment_terms', 'is_active'),
            'invoices' => $invoices->map(fn ($i) => Present::invoice($i)),
            'payments' => $customer->payments()->with('customer:id,name', 'account:id,name')->orderByDesc('date')->orderByDesc('id')->get()->map(fn ($p) => Present::payment($p)),
            'outstanding' => $invoices->sum(fn ($i) => $i->outstanding()),
            'overdue' => $invoices->filter->isOverdue()->sum(fn ($i) => $i->outstanding()),
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        Customer::create($request->validated());

        return back()->with('success', 'Pelanggan ditambahkan.');
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());

        return back()->with('success', 'Pelanggan diperbarui.');
    }
}
