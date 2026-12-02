<?php

namespace App\Http\Requests\Management;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShelterOccupancyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'current_occupancy' => ['required', 'integer', 'min:0', 'max:100000'],
            'has_food' => ['sometimes', 'boolean'],
            'has_water' => ['sometimes', 'boolean'],
            'has_medical' => ['sometimes', 'boolean'],
            'status' => ['nullable', 'string', 'in:OPEN,FULL,CLOSED'],
        ];
    }
}
