<?php

namespace App\Http\Requests\Management;

use Illuminate\Foundation\Http\FormRequest;

class NearbyVolunteersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('expand_radius')) {
            $parsed = filter_var($this->input('expand_radius'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $this->merge(['expand_radius' => $parsed]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'emergency_request_id' => ['nullable', 'integer', 'exists:emergency_requests,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'expand_radius' => ['nullable', 'boolean'],
            'freshness_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'skill' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'required_resources' => ['nullable', 'array'],
            'required_resources.*' => ['string', 'max:100'],
            'people_affected' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'resource_quantities' => ['nullable', 'array'],
            'resource_quantities.*' => ['integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * Normalized option array shared across nearby-volunteer endpoints.
     *
     * @return array<string, mixed>
     */
    public function nearbyOptions(): array
    {
        $validated = $this->validated();

        return [
            'radius_km' => $validated['radius_km'] ?? null,
            'expand_radius' => filter_var($validated['expand_radius'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'freshness_minutes' => $validated['freshness_minutes'] ?? null,
            'limit' => $validated['limit'] ?? null,
            'skill' => $validated['skill'] ?? null,
            'organization_id' => $validated['organization_id'] ?? null,
            'shelter_id' => $validated['shelter_id'] ?? null,
            'required_resources' => $validated['required_resources'] ?? null,
            'people_affected' => $validated['people_affected'] ?? null,
            'resource_quantities' => $validated['resource_quantities'] ?? null,
        ];
    }
}
