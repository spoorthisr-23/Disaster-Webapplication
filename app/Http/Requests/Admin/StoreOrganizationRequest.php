<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return strtolower((string) $this->user()?->role) === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'type' => is_string($this->type) ? strtolower(trim($this->type)) : $this->type,
            'registration_number' => is_string($this->registration_number) ? trim($this->registration_number) : $this->registration_number,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'phone' => is_string($this->phone) ? trim($this->phone) : $this->phone,
            'area' => is_string($this->area) ? trim($this->area) : $this->area,
            'status' => is_string($this->status) && $this->status !== '' ? strtolower(trim($this->status)) : 'active',
            'description' => is_string($this->description) ? trim($this->description) : $this->description,
            'create_coordinator' => filter_var($this->input('create_coordinator', false), FILTER_VALIDATE_BOOLEAN),
            'coordinator_name' => is_string($this->coordinator_name) ? trim($this->coordinator_name) : $this->coordinator_name,
            'coordinator_email' => is_string($this->coordinator_email) ? strtolower(trim($this->coordinator_email)) : $this->coordinator_email,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'in:ngo,hospital,government,rescue_agency'],
            'registration_number' => ['required', 'string', 'max:100', 'unique:organizations,registration_number'],
            'email' => ['required', 'email', 'max:150', 'unique:organizations,email'],
            'phone' => ['required', 'string', 'max:30'],
            'area' => ['required', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,pending_verification,suspended'],
            'description' => ['nullable', 'string', 'max:1000'],
            'create_coordinator' => ['sometimes', 'boolean'],
            'coordinator_name' => ['required_if:create_coordinator,true', 'nullable', 'string', 'max:255'],
            'coordinator_email' => ['required_if:create_coordinator,true', 'nullable', 'email', 'max:255', 'unique:users,email'],
            'coordinator_password' => ['required_if:create_coordinator,true', 'nullable', 'string', 'min:8'],
        ];
    }
}
