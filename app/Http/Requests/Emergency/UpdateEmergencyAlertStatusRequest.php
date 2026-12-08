<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEmergencyAlertStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:submitted,pending,processing,assigned,accepted,in_progress,resolved,rejected,cancelled'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
