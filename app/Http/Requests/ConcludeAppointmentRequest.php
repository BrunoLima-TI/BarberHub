<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConcludeAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $appointment = $this->route('appointment');

        return $appointment instanceof Appointment
            && ($this->user()?->can('conclude', $appointment) ?? false);
    }

    protected function prepareForValidation(): void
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

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
}
