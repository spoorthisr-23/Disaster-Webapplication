<?php

namespace App\Http\Requests\Volunteer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class VolunteerResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $token = $this->input('token');

        $this->merge([
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
            'token' => is_string($token) ? trim($token) : $token,
        ]);
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'max:128', 'confirmed'],
        ];
    }
}
