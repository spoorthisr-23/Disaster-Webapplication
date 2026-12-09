<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrgCampRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shelter_name' => ['sometimes', 'required', 'string', 'min:3', 'max:150'],
            'camp_type' => ['sometimes', 'string', 'in:shelter,relief_camp,medical_camp'],
            'area' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'current_occupancy' => ['sometimes', 'required', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', 'in:OPEN,FULL,CLOSED'],
            'has_food' => ['sometimes', 'boolean'],
            'has_water' => ['sometimes', 'boolean'],
            'has_medical' => ['sometimes', 'boolean'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->filled('latitude') && $this->filled('longitude')) {
                if ((float) $this->input('latitude') === 0.0 && (float) $this->input('longitude') === 0.0) {
                    $v->errors()->add('latitude', 'Provide valid non-zero GPS coordinates.');
                }
            }
        });
    }
}
