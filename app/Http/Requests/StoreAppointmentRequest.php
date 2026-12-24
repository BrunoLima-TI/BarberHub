<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Appointment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'barber_id' => [
                'required',
                'integer',
                Rule::exists('barbers', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'service_id' => [
                'required',
                'integer',
                Rule::exists('services', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'starts_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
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
            'customer_id.required' => 'Selecione o cliente.',
            'customer_id.exists' => 'O cliente selecionado não pertence à empresa ativa.',
            'service_id.required' => 'Selecione o serviço.',
            'service_id.exists' => 'O serviço selecionado não pertence à empresa ativa.',
            'starts_at.required' => 'Informe a data e hora do agendamento.',
            'starts_at.date' => 'Informe uma data e hora válidas.',
        ];
    }
}
