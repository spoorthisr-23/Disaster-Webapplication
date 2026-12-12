<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdminCampRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shelter_name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'camp_type' => ['sometimes', 'nullable', 'in:shelter,relief_camp,medical_camp'],
            'area' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:50000'],
            'current_occupancy' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'status' => ['sometimes', 'required', 'in:OPEN,FULL,CLOSED'],
            'has_food' => ['sometimes', 'boolean'],
            'has_water' => ['sometimes', 'boolean'],
            'has_medical' => ['sometimes', 'boolean'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:100'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'organization_id' => ['sometimes', 'nullable', 'integer', 'exists:organizations,id'],
        ];
    }
}
