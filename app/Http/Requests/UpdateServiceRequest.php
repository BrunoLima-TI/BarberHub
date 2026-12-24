<?php

namespace App\Http\Requests;

use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = $this->route('service');

        return $service instanceof Service
            && ($this->user()?->can('update', $service) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('price')) {
            $price = str_replace(' ', '', trim((string) $this->input('price')));

            if (str_contains($price, ',')) {
                $price = str_replace('.', '', $price);
                $price = str_replace(',', '.', $price);
            }

            $this->merge(['price' => $price]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isMethod('patch')) {
            return [
                'name' => ['sometimes', 'required', 'string', 'max:255'],
                'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'price' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999.99'],
                'duration_minutes' => ['sometimes', 'required', 'integer', 'min:5', 'max:480'],
                'is_active' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do serviço.',
            'price.required' => 'Informe o preço do serviço.',
            'price.numeric' => 'Informe um preço válido.',
            'price.min' => 'O preço deve ser maior que zero (mínimo R$ 0,01).',
            'price.max' => 'O preço informado é muito alto.',
            'duration_minutes.required' => 'Informe a duração em minutos.',
            'duration_minutes.integer' => 'A duração deve ser um número inteiro de minutos.',
            'duration_minutes.min' => 'A duração mínima é de 5 minutos.',
            'duration_minutes.max' => 'A duração máxima é de 480 minutos (8 horas).',
        ];
    }
}
