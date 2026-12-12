<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class AssignVolunteerCampRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'preferred_shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
        ];
    }
}
