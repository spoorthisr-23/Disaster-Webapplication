<?php

namespace App\Http\Requests\Volunteer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVolunteerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'string', 'min:7', 'max:30'],
            'skills' => ['nullable', 'string', 'max:255'],
            'experience_years' => ['sometimes', 'integer', 'min:0', 'max:70'],
            'assigned_area' => ['nullable', 'string', 'max:100'],
        ];
    }
}
