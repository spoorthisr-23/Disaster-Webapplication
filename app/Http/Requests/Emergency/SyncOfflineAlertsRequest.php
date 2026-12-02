<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;

class SyncOfflineAlertsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'messages' => ['required', 'array', 'min:1', 'max:50'],
            'messages.*.client_message_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'messages.*.alert_type' => ['nullable', 'string', 'in:SOS'],
            'messages.*.message' => ['nullable', 'string', 'max:1000'],
            'messages.*.latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:messages.*.longitude'],
            'messages.*.longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:messages.*.latitude'],
            'messages.*.captured_at' => ['required', 'date'],
            'messages.*.hop_count' => ['nullable', 'integer', 'min:0', 'max:50'],
        ];
    }
}
