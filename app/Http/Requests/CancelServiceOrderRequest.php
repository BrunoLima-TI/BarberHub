<?php

namespace App\Http\Requests;

use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;

class CancelServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $serviceOrder = $this->route('serviceOrder');

        return $serviceOrder instanceof ServiceOrder
            && ($this->user()?->can('cancel', $serviceOrder) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Informe o motivo do estorno.',
            'reason.max' => 'O motivo do estorno deve ter no máximo 500 caracteres.',
        ];
    }
}
