<?php

namespace App\Http\Requests;

use App\Enums\RecipientType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStockRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'intent' => 'required|in:draft,submit',
            'recipient_type' => ['required', Rule::enum(RecipientType::class)],
            'picked_up_by' => 'required|string|max:255',
            'recipient_department_or_team' => 'required|string|max:255',
            'recipient_phone' => 'nullable|string|max:50',
            'reference_ticket_no' => 'nullable|string|max:100',
            'purpose' => 'required|string|max:255',
            'keterangan_pengeluaran' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'array:product_id,qty,notes',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.qty' => 'required|numeric|decimal:0,2|min:0.01|max:9999999999.99',
            'items.*.notes' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.distinct' => 'Gabungkan jumlah barang yang sama dalam satu baris.',
            'items.*.qty.decimal' => 'Jumlah barang maksimal dua angka di belakang koma.',
            'items.*.qty.min' => 'Jumlah barang harus lebih dari nol.',
        ];
    }
}
