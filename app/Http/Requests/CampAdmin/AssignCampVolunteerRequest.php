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
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
