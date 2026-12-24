<?php

namespace App\Http\Requests;

use App\Models\Barber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateBarberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $barber = $this->route('barber');

        return $barber instanceof Barber
            && ($this->user()?->can('update', $barber) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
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
                'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
                'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
                'is_active' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do barbeiro.',
            'email.email' => 'Informe um e-mail válido.',
        ];
    }
}
