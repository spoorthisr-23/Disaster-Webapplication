<?php

namespace App\Http\Requests\CampAdmin;

use Illuminate\Foundation\Http\FormRequest;

class AssignCampVolunteerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'volunteer_id' => ['required', 'integer', 'exists:volunteers,volunteer_id'],
            'assistance_category' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
