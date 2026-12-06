<?php

namespace App\Http\Requests;

use App\Enums\ToolCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignToolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'technician_team_id' => ['required', 'integer', 'exists:technician_teams,id'],
            'condition_at_handover' => ['required', 'string', Rule::in(array_column(ToolCondition::cases(), 'value'))],
            'assigned_at' => ['nullable', 'date'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'technician_team_id.required' => 'Pilih tim teknisi penerima peralatan.',
            'condition_at_handover.required' => 'Pilih kondisi alat saat serah terima.',
        ];
    }
}
