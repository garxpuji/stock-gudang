<?php

namespace App\Http\Requests;

use App\Enums\AuditPresenceStatus;
use App\Enums\ToolAuditType;
use App\Enums\ToolCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreToolAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'technician_team_id' => ['required', 'integer', 'exists:technician_teams,id'],
            'audit_type' => ['required', 'string', Rule::in(array_column(ToolAuditType::cases(), 'value'))],
            'audited_at' => ['nullable', 'date'],
            'summary_notes' => ['nullable', 'string', 'max:1500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tool_id' => ['required', 'integer', 'distinct', 'exists:tools,id'],
            'items.*.presence_status' => ['required', 'string', Rule::in(array_column(AuditPresenceStatus::cases(), 'value'))],
            'items.*.condition_status' => ['nullable', 'string', Rule::in(array_column(ToolCondition::cases(), 'value'))],
            'items.*.photo_proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'items.*.technical_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            foreach ($items as $index => $item) {
                $presence = $item['presence_status'] ?? null;
                $condition = $item['condition_status'] ?? null;

                if ($presence !== AuditPresenceStatus::MISSING->value) {
                    if (empty($condition)) {
                        $validator->errors()->add(
                            "items.{$index}.condition_status",
                            'Kondisi fisik wajib dipilih jika peralatan tidak berstatus Hilang.'
                        );

                        continue;
                    }

                    $conditionEnum = ToolCondition::tryFrom((string) $condition);
                    if ($conditionEnum?->requiresPhotoProof() && ! $this->hasFile("items.{$index}.photo_proof")) {
                        $validator->errors()->add(
                            "items.{$index}.photo_proof",
                            'Foto bukti wajib diunggah untuk peralatan yang rusak atau perlu perawatan.'
                        );
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'technician_team_id.required' => 'Pilih tim teknisi yang akan diaudit.',
            'audit_type.required' => 'Pilih jenis audit.',
            'items.required' => 'Daftar peralatan yang diaudit tidak boleh kosong.',
            'items.*.photo_proof.image' => 'Foto bukti harus berupa file gambar (JPG, PNG, atau WebP).',
            'items.*.photo_proof.max' => 'Ukuran foto bukti maksimal 4 MB.',
        ];
    }
}
