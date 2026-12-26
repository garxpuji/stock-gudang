<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSetting extends Model
{
    protected $fillable = [
        'address',
        'phone',
        'email',
        'stock_out_signer_name',
        'stock_out_signer_title',
        'return_signer_name',
        'return_signer_title',
    ];

    /** Printed until a superadmin saves the settings for the first time. */
    protected $attributes = [
        'address' => 'Jl. Jaringan Optik Utama No. 88, Gedung Cyber Network Lt. 2',
        'phone' => '(021) 5566-7788',
        'email' => 'logistic@gayuhmedia.id',
        'stock_out_signer_name' => 'Tegar Pratama',
        'stock_out_signer_title' => 'Principal NOC & Ops',
        'return_signer_name' => 'Budi Santoso',
        'return_signer_title' => 'Head of Logistics & Ops',
    ];

    public static function current(): self
    {
        return static::find(1) ?? new static;
    }

    /** Address, phone and email on one line, without the parts left empty. */
    public function contactLine(): string
    {
        return collect([
            $this->address,
            $this->phone ? 'Telp: '.$this->phone : null,
            $this->email ? 'Email: '.$this->email : null,
        ])->filter()->implode(' • ');
    }
}
