<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class ApproveSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.id' => ['required_with:items', 'integer', 'min:1'],
            'items.*.approved_quantity' => ['required_with:items', 'integer', 'min:1', 'max:50000'],
        ];
    }
}
