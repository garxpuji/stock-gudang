<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateGoogleSheetSettingRequest extends FormRequest
{
    private const PATTERN = '~^(?:https://docs\.google\.com/spreadsheets/(?:u/\d+/)?d/)?([A-Za-z0-9_-]{20,100})(?:[/?#].*)?$~D';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'spreadsheet' => ['required', 'string', 'max:500', 'regex:'.self::PATTERN],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Masukkan kata sandi Superadmin Anda untuk menyimpan pengaturan Google Sheets.',
            'current_password.current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
            'spreadsheet.required' => 'Tempel link Google Sheets tujuan.',
            'spreadsheet.regex' => 'Link Google Sheets tidak dikenali. Salin link lengkap dari browser.',
        ];
    }

    public function spreadsheetId(): string
    {
        return Str::match(self::PATTERN, $this->validated('spreadsheet'));
    }
}
