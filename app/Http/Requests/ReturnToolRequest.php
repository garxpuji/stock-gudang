<?php

namespace App\Http\Requests;

use App\Enums\ToolCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnToolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'condition_at_handover' => ['required', 'string', Rule::in(array_column(ToolCondition::cases(), 'value'))],
            'assigned_at' => ['nullable', 'date'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'send_to_maintenance' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'condition_at_handover.required' => 'Pilih kondisi alat saat dikembalikan ke gudang.',
        ];
    }
}
