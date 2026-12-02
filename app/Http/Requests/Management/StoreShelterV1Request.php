<?php

namespace App\Http\Requests\Management;

use Illuminate\Foundation\Http\FormRequest;

class StoreShelterV1Request extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->isOrganization());
    }

    public function rules(): array
    {
        return [
            'shelter_name' => ['required', 'string', 'min:2', 'max:150'],
            'camp_type' => ['nullable', 'string', 'in:shelter,relief_camp,medical_camp'],
            'area' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'current_occupancy' => ['nullable', 'integer', 'min:0', 'lte:capacity'],
            'status' => ['nullable', 'string', 'in:OPEN,FULL,CLOSED'],
            'has_food' => ['nullable', 'boolean'],
            'has_water' => ['nullable', 'boolean'],
            'has_medical' => ['nullable', 'boolean'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ];
    }
}
