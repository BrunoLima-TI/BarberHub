<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCommissionRuleRequest;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\CommissionRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CommissionRuleController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manageRules', Commission::class);

        $defaultRule = CommissionRule::query()->whereNull('barber_id')->first();
        $barberRules = CommissionRule::query()
            ->whereNotNull('barber_id')
            ->get()
            ->keyBy('barber_id');

        return view('commissions.rules', [
            'defaultRule' => $defaultRule,
            'barberRules' => $barberRules,
            'barbers' => Barber::query()->orderBy('name')->get(),
        ]);
    }

    public function updateDefault(UpdateCommissionRuleRequest $request): RedirectResponse
    {
        Gate::authorize('manageRules', Commission::class);

        $percentage = $request->validated('percentage');
        if ($percentage === null || $percentage === '') {
            throw ValidationException::withMessages([
                'percentage' => 'Informe o percentual da regra padrão.',
            ]);
        }

        $existingRule = CommissionRule::query()->whereNull('barber_id')->first();
        $isActive = $request->has('is_active')
            ? $request->boolean('is_active')
            : ($existingRule?->is_active ?? true);

        CommissionRule::query()->updateOrCreate(
            ['barber_id' => null],
            [
                'percentage' => $percentage,
                'is_active' => $isActive,
            ],
        );

        return redirect()
            ->route('commissions.rules')
            ->with('status', 'Regra padrão atualizada com sucesso.');
    }

    public function updateBarber(UpdateCommissionRuleRequest $request, Barber $barber): RedirectResponse
    {
        Gate::authorize('manageRules', Commission::class);

        $percentage = $request->validated('percentage');
        $existingRule = CommissionRule::query()->where('barber_id', $barber->getKey())->first();
        $isActive = $request->has('is_active')
            ? $request->boolean('is_active')
            : ($existingRule?->is_active ?? true);

        if ($percentage === null || $percentage === '') {
            if ($existingRule !== null) {
                $existingRule->forceFill(['is_active' => false])->save();
            }

            return redirect()
                ->route('commissions.rules')
                ->with('status', 'Regra específica do barbeiro removida da vigência.');
        }

        CommissionRule::query()->updateOrCreate(
            ['barber_id' => $barber->getKey()],
            [
                'percentage' => $percentage,
                'is_active' => $isActive,
            ],
        );

        return redirect()
            ->route('commissions.rules')
            ->with('status', 'Regra do barbeiro atualizada com sucesso.');
    }
}
