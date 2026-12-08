<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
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
            'role' => ['required', 'in:admin,organization,camp_head,camp_admin,volunteer'],
            'is_active' => ['nullable', 'boolean'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'phone' => ['required_if:role,volunteer', 'nullable', 'string', 'min:7', 'max:30'],
            'skills' => ['nullable', 'string', 'max:255'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'assigned_area' => ['nullable', 'string', 'max:100'],
        ];
    }
}
