<?php

namespace App\Http\Requests\Assignment;

use Illuminate\Foundation\Http\FormRequest;

class StoreActivityReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'assignment_id' => ['nullable', 'integer', 'exists:volunteer_assignments,id'],
            'emergency_request_id' => ['nullable', 'integer', 'exists:emergency_requests,id'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'summary' => ['required', 'string', 'min:5', 'max:2000'],
            'people_assisted' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'resources_used' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
