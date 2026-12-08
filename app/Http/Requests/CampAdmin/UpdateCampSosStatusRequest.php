<?php

namespace App\Http\Requests\CampAdmin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCampSosStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isCampAdmin();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:pending,processing,assigned,accepted,in_progress,resolved,cancelled'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
