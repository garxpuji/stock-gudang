<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentSettingRequest extends FormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'address' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'stock_out_signer_name' => 'nullable|string|max:100',
            'stock_out_signer_title' => 'nullable|string|max:100',
            'return_signer_name' => 'nullable|string|max:100',
            'return_signer_title' => 'nullable|string|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'address.required' => 'Alamat perusahaan wajib diisi.',
            'email.email' => 'Format email tidak sesuai.',
            '*.max' => 'Isian maksimal :max karakter.',
        ];
    }
}
