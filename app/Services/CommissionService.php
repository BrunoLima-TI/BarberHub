<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Enums\ServiceOrderStatus;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Company;
use App\Models\ServiceOrder;
use App\Support\TenantContext;
use LogicException;

/**
 * Regras centrais de comissão. Calcula por item de atendimento usando a regra
 * vigente (barbeiro ativo -> padrão da empresa), grava snapshot e trata estorno.
 * Deve ser chamado dentro da transação do ServiceOrderService.
 */
class CommissionService
{
    public function resolveRule(Company $company, int $barberId): ?CommissionRule
    {
        $barberRule = CommissionRule::query()
            ->where('company_id', $company->getKey())
            ->where('barber_id', $barberId)
            ->where('is_active', true)
            ->first();

        if ($barberRule !== null) {
            return $barberRule;
        }

        return CommissionRule::query()
            ->where('company_id', $company->getKey())
            ->whereNull('barber_id')
            ->where('is_active', true)
            ->first();
    }

    public function generateForOrder(ServiceOrder $order): void
    {
        $company = app(TenantContext::class)->company();

        if ($company === null) {
            throw new LogicException('Contexto de empresa ativo é obrigatório para gerar comissões.');
        }

        if ((int) $order->company_id !== (int) $company->getKey()) {
            throw new LogicException('O atendimento não pertence à empresa ativa.');
        }

        if ($order->status !== ServiceOrderStatus::Paid) {
            return;
        }

        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if (Commission::query()
                ->where('company_id', $order->company_id)
                ->where('service_order_item_id', $item->getKey())
                ->exists()) {
                continue;
            }

            $rule = $this->resolveRule($company, (int) $order->barber_id);

            if ($rule === null) {
                continue;
            }

            $percentage = (string) $rule->percentage;
            $percentageHundredths = $this->toCents($percentage);

            if ($percentageHundredths <= 0) {
                continue;
            }

            $baseCents = $this->toCents((string) $item->price);

            if ($baseCents <= 0) {
                continue;
            }

            $amountCents = intdiv($baseCents * $percentageHundredths + 5000, 10000);

            if ($amountCents <= 0) {
                continue;
            }

            $commission = new Commission;
            $commission->forceFill([
                'service_order_id' => $order->getKey(),
                'service_order_item_id' => $item->getKey(),
                'barber_id' => $order->barber_id,
                'service_id' => $item->service_id,
                'service_name' => $item->service_name,
                'commission_rule_id' => $rule->getKey(),
                'rule_source' => $rule->barber_id !== null ? 'barber' : 'default',
                'percentage' => $percentage,
                'base_amount' => (string) $item->price,
                'amount' => $this->formatCents($amountCents),
                'status' => CommissionStatus::Pending,
            ]);
            $commission->save();
        }
    }

    public function cancelForOrder(ServiceOrder $order, ?string $reason = null): void
    {
        $reason = $reason !== null ? trim($reason) : '';
        if ($reason === '') {
            $reason = 'Estorno do atendimento';
        }
        if (mb_strlen($reason) > 500) {
            $reason = mb_substr($reason, 0, 500);
        }

        $commissions = Commission::query()
            ->where('company_id', $order->company_id)
            ->where('service_order_id', $order->getKey())
            ->where('status', CommissionStatus::Pending)
            ->lockForUpdate()
            ->get();

        foreach ($commissions as $commission) {
            $commission->forceFill([
                'status' => CommissionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();
        }
    }

    private function toCents(string $amount): int
    {
        $parts = explode('.', $amount, 2);
        $whole = ltrim($parts[0], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0') : '00';

        if (strlen($whole) > 10) {
            return PHP_INT_MAX;
        }

        return ((int) $whole) * 100 + (int) $fraction;
    }

    private function formatCents(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
