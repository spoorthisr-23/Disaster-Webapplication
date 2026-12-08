<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmergencyAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_message_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'alert_type' => ['nullable', 'string', 'in:SOS'],
            'emergency_type' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', 'string', 'in:low,medium,high,critical'],
            'severity' => ['nullable', 'string', 'in:low,medium,high,critical'],
            'people_affected' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'required_resources' => ['nullable', 'array', 'max:10'],
            'required_resources.*' => ['string', 'in:food,water,medical,medicine,shelter,rescue,clothing,blankets,hygiene'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
            'disaster_event_id' => ['nullable', 'integer', 'exists:disaster_events,id'],
            'requester_name' => ['nullable', 'string', 'max:120'],
            'requester_phone' => ['nullable', 'string', 'max:30'],
            'captured_at' => ['nullable', 'date'],
        ];
    }
}
