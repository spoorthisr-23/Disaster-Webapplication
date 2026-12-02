<?php

namespace App\Http\Requests\Assignment;

use Illuminate\Foundation\Http\FormRequest;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->isOrganization());
    }

    public function rules(): array
    {
        return [
            'volunteer_id' => ['required', 'integer', 'exists:volunteers,volunteer_id'],
            'assignment_type' => ['required', 'string', 'in:emergency_request,relief_camp'],
            'emergency_request_id' => ['required_if:assignment_type,emergency_request', 'nullable', 'integer', 'exists:emergency_requests,id'],
            'shelter_id' => ['required_if:assignment_type,relief_camp', 'nullable', 'integer', 'exists:shelters,shelter_id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
