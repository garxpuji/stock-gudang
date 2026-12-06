<?php

namespace App\Http\Requests;

use App\Enums\ToolCategory;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\Tool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateToolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Tool|null $tool */
        $tool = $this->route('tool');

        return [
            'asset_code' => ['required', 'string', 'max:40', Rule::unique('tools', 'asset_code')->ignore($tool?->id)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_column(ToolCategory::cases(), 'value'))],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'string', Rule::in(array_column(ToolStatus::cases(), 'value'))],
            'condition' => ['required', 'string', Rule::in(array_column(ToolCondition::cases(), 'value'))],
            'purchase_date' => ['nullable', 'date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'calibration_due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
