<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrgVolunteerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge([
                'email' => strtolower(trim($this->input('email'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'phone' => ['required', 'string', 'min:5', 'max:30'],
            'skills' => ['nullable', 'string', 'max:255'],
            'assigned_area' => ['nullable', 'string', 'max:100'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'preferred_shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'is_available' => ['nullable', 'boolean'],
        ];
    }
}
