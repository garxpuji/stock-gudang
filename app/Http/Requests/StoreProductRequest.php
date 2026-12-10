<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $stockRules = ['nullable', 'numeric', 'min:0'];
        if ($this->boolean('has_serial_number')) {
            $stockRules[] = 'max:0';
        }

        return [
            'sku' => 'required|string|max:50|unique:products,sku',
            'barcode' => 'nullable|string|max:100|unique:products,barcode',
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'unit_id' => 'required|exists:units,id',
            'location_id' => 'nullable|exists:locations,id',
            'stock' => $stockRules,
            'damaged_stock' => $stockRules,
            'min_stock' => 'required|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'has_serial_number' => 'nullable|boolean',
            'specification' => 'nullable|string',
            'stock_notes' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'stock.max' => 'Daftarkan stok awal barang berseri melalui Barang Masuk atau Stok Opname.',
            'damaged_stock.max' => 'Daftarkan stok karantina barang berseri melalui Barang Rusak atau Stok Opname.',
        ];
    }
}
