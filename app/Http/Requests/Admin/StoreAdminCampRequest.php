<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreAdminCampRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shelter_name' => ['required', 'string', 'min:2', 'max:150'],
            'camp_type' => ['nullable', 'in:shelter,relief_camp,medical_camp'],
            'area' => ['required', 'string', 'min:2', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50000'],
            'current_occupancy' => ['nullable', 'integer', 'min:0', 'lte:capacity'],
            'status' => ['nullable', 'in:OPEN,FULL,CLOSED'],
            'has_food' => ['nullable', 'boolean'],
            'has_water' => ['nullable', 'boolean'],
            'has_medical' => ['nullable', 'boolean'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ];
    }
}
