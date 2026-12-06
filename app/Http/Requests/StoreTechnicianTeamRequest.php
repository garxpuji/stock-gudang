<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTechnicianTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', 'unique:technician_teams,code'],
            'name' => ['required', 'string', 'max:120'],
            'leader_name' => ['required', 'string', 'max:120'],
            'members' => ['nullable', 'string', 'max:1000'],
            'area' => ['nullable', 'string', 'max:120'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode tim wajib diisi.',
            'code.unique' => 'Kode tim sudah digunakan tim lain.',
            'name.required' => 'Nama tim wajib diisi.',
            'leader_name.required' => 'Nama koordinator tim wajib diisi.',
        ];
    }
}
