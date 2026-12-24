<?php

namespace App\Http\Requests;

use App\Models\Barber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreBarberInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $barber = $this->route('barber');

        return $barber instanceof Barber
            && ($this->user()?->can('update', $barber) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail para acesso.',
            'email.email' => 'Informe um e-mail válido.',
        ];
    }
}
