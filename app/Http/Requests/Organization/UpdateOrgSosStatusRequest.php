<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrgSosStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isOrganization();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:pending,processing,assigned,accepted,in_progress,resolved,rejected,cancelled'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
