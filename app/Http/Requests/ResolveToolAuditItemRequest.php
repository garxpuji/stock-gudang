<?php

namespace App\Http\Requests;

use App\Enums\AuditFollowupStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveToolAuditItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'followup_status' => [
                'required',
                'string',
                Rule::in([
                    AuditFollowupStatus::IN_REPAIR->value,
                    AuditFollowupStatus::REPLACED->value,
                    AuditFollowupStatus::WRITTEN_OFF->value,
                    AuditFollowupStatus::RESOLVED->value,
                ]),
            ],
            'followup_notes' => ['required', 'string', 'max:1500'],
        ];
    }

    public function messages(): array
    {
        return [
            'followup_status.required' => 'Pilih status tindak lanjut.',
            'followup_notes.required' => 'Catatan tindak lanjut wajib diisi.',
        ];
    }
}
