<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBarberRequest;
use App\Http\Requests\UpdateBarberRequest;
use App\Models\Barber;
use App\Support\SearchPattern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BarberController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Barber::class);

        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $status = $request->string('status')->toString();

        $barbers = Barber::query()
            ->with(['user', 'latestInvitation'])
            ->when($search !== '', fn ($query) => $query->whereLike('name', SearchPattern::contains($search)))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('barbers.index', [
            'barbers' => $barbers,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Barber::class);

        return view('barbers.create');
    }

    public function store(StoreBarberRequest $request): RedirectResponse
    {
        $barber = Barber::query()->create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'phone' => $request->validated('phone'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('barbers.show', $barber)
            ->with('status', 'Barbeiro cadastrado com sucesso.');
    }

    public function show(Barber $barber): View
    {
        Gate::authorize('view', $barber);

        $barber->load(['user', 'latestInvitation']);

        return view('barbers.show', ['barber' => $barber]);
    }

    public function edit(Barber $barber): View
    {
        Gate::authorize('update', $barber);

        return view('barbers.edit', ['barber' => $barber]);
    }

    public function update(UpdateBarberRequest $request, Barber $barber): RedirectResponse
    {
        $isPartial = $request->isMethod('patch');
        $data = [];

        foreach (['name', 'email', 'phone'] as $field) {
            if ($isPartial && ! $request->has($field)) {
                continue;
            }

            $data[$field] = $request->validated($field);
        }

        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $barber->update($data);

        return redirect()
            ->route('barbers.show', $barber)
            ->with('status', 'Barbeiro atualizado com sucesso.');
    }

    public function updateStatus(Request $request, Barber $barber): RedirectResponse
    {
        Gate::authorize('update', $barber);

        $request->validate([
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => 'Informe o status desejado.',
            'is_active.boolean' => 'Status inválido.',
        ]);

        $barber->update(['is_active' => $request->boolean('is_active')]);

        return back()->with(
            'status',
            $barber->is_active ? 'Barbeiro ativado com sucesso.' : 'Barbeiro desativado com sucesso.',
        );
    }
}
