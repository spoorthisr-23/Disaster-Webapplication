<?php

namespace App\Http\Requests\Volunteer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVolunteerAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'is_available' => ['required', 'boolean'],
            'assignment_status' => ['nullable', 'in:available,busy,offline'],
            'current_activity' => ['nullable', 'string', 'max:255'],
        ];
    }
}
