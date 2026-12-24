<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Models\Service;
use App\Support\SearchPattern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Service::class);

        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $status = $request->string('status')->toString();

        $sortOptions = [
            'name_asc' => ['name', 'asc'],
            'name_desc' => ['name', 'desc'],
            'price_asc' => ['price', 'asc'],
            'price_desc' => ['price', 'desc'],
            'duration_asc' => ['duration_minutes', 'asc'],
            'duration_desc' => ['duration_minutes', 'desc'],
            'created_desc' => ['created_at', 'desc'],
        ];

        $requestedSort = $request->string('sort')->toString();
        $sort = array_key_exists($requestedSort, $sortOptions) ? $requestedSort : 'name_asc';
        [$sortColumn, $sortDirection] = $sortOptions[$sort];

        $services = Service::query()
            ->when($search !== '', fn ($query) => $query->whereLike('name', SearchPattern::contains($search)))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('services.index', [
            'services' => $services,
            'filters' => ['search' => $search, 'status' => $status, 'sort' => $sort],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Service::class);

        return view('services.create');
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        $service = Service::query()->create([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'price' => $request->validated('price'),
            'duration_minutes' => (int) $request->validated('duration_minutes'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('services.show', $service)
            ->with('status', 'Serviço cadastrado com sucesso.');
    }

    public function show(Service $service): View
    {
        Gate::authorize('view', $service);

        return view('services.show', ['service' => $service]);
    }

    public function edit(Service $service): View
    {
        Gate::authorize('update', $service);

        return view('services.edit', ['service' => $service]);
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $isPartial = $request->isMethod('patch');
        $data = [];

        foreach (['name', 'description', 'price', 'duration_minutes'] as $field) {
            if ($isPartial && ! $request->has($field)) {
                continue;
            }

            $data[$field] = $request->validated($field);
        }

        if (isset($data['duration_minutes'])) {
            $data['duration_minutes'] = (int) $data['duration_minutes'];
        }

        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $service->update($data);

        return redirect()
            ->route('services.show', $service)
            ->with('status', 'Serviço atualizado com sucesso.');
    }

    public function updateStatus(Request $request, Service $service): RedirectResponse
    {
        Gate::authorize('update', $service);

        $request->validate([
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => 'Informe o status desejado.',
            'is_active.boolean' => 'Status inválido.',
        ]);

        $service->update(['is_active' => $request->boolean('is_active')]);

        return back()->with(
            'status',
            $service->is_active ? 'Serviço ativado com sucesso.' : 'Serviço desativado com sucesso.',
        );
    }
}
