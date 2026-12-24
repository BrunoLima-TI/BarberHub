<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Support\SearchPattern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $status = $request->string('status')->toString();

        $customers = Customer::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = SearchPattern::contains($search);

                $query->where(function ($query) use ($like): void {
                    $query->where('name', 'ilike', $like)
                        ->orWhere('phone', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like);
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = Customer::query()->create([
            'name' => $request->validated('name'),
            'phone' => $request->validated('phone'),
            'email' => $request->validated('email'),
            'notes' => $request->validated('notes'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', 'Cliente cadastrado com sucesso.');
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        return view('customers.show', ['customer' => $customer]);
    }

    public function edit(Customer $customer): View
    {
        Gate::authorize('update', $customer);

        return view('customers.edit', ['customer' => $customer]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $isPartial = $request->isMethod('patch');
        $data = [];

        foreach (['name', 'phone', 'email', 'notes'] as $field) {
            if ($isPartial && ! $request->has($field)) {
                continue;
            }

            $data[$field] = $request->validated($field);
        }

        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $customer->update($data);

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', 'Cliente atualizado com sucesso.');
    }

    public function updateStatus(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $request->validate([
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => 'Informe o status desejado.',
            'is_active.boolean' => 'Status inválido.',
        ]);

        $customer->update(['is_active' => $request->boolean('is_active')]);

        return back()->with(
            'status',
            $customer->is_active ? 'Cliente ativado com sucesso.' : 'Cliente desativado com sucesso.',
        );
    }
}
