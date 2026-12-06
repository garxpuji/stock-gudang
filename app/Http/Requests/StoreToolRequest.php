<?php

namespace App\Http\Requests;

use App\Enums\ToolCategory;
use App\Enums\ToolCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreToolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_code' => ['nullable', 'string', 'max:40', 'unique:tools,asset_code'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_column(ToolCategory::cases(), 'value'))],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'condition' => ['required', 'string', Rule::in(array_column(ToolCondition::cases(), 'value'))],
            'current_team_id' => ['nullable', 'integer', 'exists:technician_teams,id'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'calibration_due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ];
    }

    public function messages(): array
    {
        return [
            'asset_code.unique' => 'Kode aset peralatan sudah terdaftar.',
            'name.required' => 'Nama peralatan wajib diisi.',
            'category.required' => 'Kategori peralatan wajib dipilih.',
            'condition.required' => 'Kondisi awal peralatan wajib dipilih.',
        ];
    }
}
