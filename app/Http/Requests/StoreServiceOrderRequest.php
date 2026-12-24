<?php

namespace App\Http\Requests;

use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Models\ServiceOrder;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceOrder::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePayments();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $company = app(TenantContext::class)->company();
        $companyId = $company?->getKey();
        $isBarber = $company !== null && ($this->user()?->hasRoleIn($company, CompanyRole::Barber) ?? false);

        return [
            'barber_id' => $isBarber
                ? ['nullable', 'integer']
                : [
                    'required',
                    'integer',
                    Rule::exists('barbers', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
                ],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'services' => ['nullable', 'required_without:service_id', 'array', 'min:1', 'max:10'],
            'services.*' => [
                'integer',
                'distinct',
                Rule::exists('services', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'service_id' => [
                'nullable',
                'required_without:services',
                'integer',
                Rule::exists('services', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payments' => ['required', 'array', 'min:1', 'max:4'],
            'payments.*.method' => ['required', 'string', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'barber_id.required' => 'Selecione o barbeiro.',
            'barber_id.exists' => 'O barbeiro selecionado não pertence à empresa ativa.',
            'customer_id.exists' => 'O cliente selecionado não pertence à empresa ativa.',
            'services.required_without' => 'Selecione ao menos um serviço.',
            'services.array' => 'Selecione ao menos um serviço.',
            'services.min' => 'Selecione ao menos um serviço.',
            'services.max' => 'Selecione no máximo 10 serviços por atendimento.',
            'services.*.integer' => 'Serviço inválido.',
            'services.*.distinct' => 'Serviço duplicado no atendimento.',
            'services.*.exists' => 'O serviço selecionado não pertence à empresa ativa.',
            'service_id.required_without' => 'Selecione ao menos um serviço.',
            'service_id.exists' => 'O serviço selecionado não pertence à empresa ativa.',
            'idempotency_key.max' => 'Identificador de requisição inválido.',
            'payments.required' => 'Informe ao menos uma forma de pagamento.',
            'payments.min' => 'Informe ao menos uma forma de pagamento.',
            'payments.max' => 'Informe no máximo 4 formas de pagamento.',
            'payments.*.method.required' => 'Selecione a forma de pagamento.',
            'payments.*.method.in' => 'Forma de pagamento inválida.',
            'payments.*.amount.required' => 'Informe o valor do pagamento.',
            'payments.*.amount.numeric' => 'Informe um valor válido.',
            'payments.*.amount.gt' => 'O valor deve ser maior que zero.',
            'payments.*.amount.regex' => 'Informe o valor com até 2 casas decimais.',
        ];
    }

    private function normalizePayments(): void
    {
        $payments = $this->input('payments');

        if (! is_array($payments)) {
            return;
        }

        $normalized = [];

        foreach ($payments as $payment) {
            if (! is_array($payment)) {
                $normalized[] = $payment;

                continue;
            }

            $method = $payment['method'] ?? null;
            $method = is_string($method) ? trim($method) : $method;
            $amount = $payment['amount'] ?? null;

            if (is_int($amount) || is_float($amount)) {
                $amount = (string) $amount;
            }

            if (is_string($amount)) {
                $amount = str_replace(' ', '', trim($amount));

                if (str_contains($amount, ',')) {
                    $amount = str_replace('.', '', $amount);
                    $amount = str_replace(',', '.', $amount);
                }
            }

            $isEmptyMethod = $method === null || $method === '';
            $isEmptyAmount = $amount === null || $amount === '';

            if ($isEmptyMethod && $isEmptyAmount) {
                continue;
            }

            $normalized[] = ['method' => $method, 'amount' => $amount];
        }

        $this->merge(['payments' => $normalized]);
    }
}
