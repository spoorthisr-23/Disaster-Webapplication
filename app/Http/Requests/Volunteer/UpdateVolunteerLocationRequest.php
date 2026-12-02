<?php

namespace App\Http\Requests\Volunteer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVolunteerLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'clear' => ['nullable', 'boolean'],
            'latitude' => ['required_if:clear,false', 'required_without:clear', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:clear,false', 'required_without:clear', 'nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
