<?php

namespace App\Http\Requests;

use App\Models\Commission;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageRules', Commission::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('percentage') && is_string($this->input('percentage'))) {
            $percentage = str_replace(' ', '', trim($this->input('percentage')));

            if (str_contains($percentage, ',')) {
                $percentage = str_replace('.', '', $percentage);
                $percentage = str_replace(',', '.', $percentage);
            }

            $this->merge(['percentage' => $percentage]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'percentage.numeric' => 'Informe um percentual válido.',
            'percentage.min' => 'O percentual não pode ser negativo.',
            'percentage.max' => 'O percentual não pode exceder 100%.',
            'percentage.regex' => 'O percentual deve ter no máximo 2 casas decimais.',
        ];
    }
}
