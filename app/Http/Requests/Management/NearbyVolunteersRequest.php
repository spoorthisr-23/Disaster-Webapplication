<?php

namespace App\Http\Requests\Management;

use Illuminate\Foundation\Http\FormRequest;

class NearbyVolunteersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'emergency_request_id' => ['nullable', 'integer', 'exists:emergency_requests,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'freshness_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'skill' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
        ];
    }
}
