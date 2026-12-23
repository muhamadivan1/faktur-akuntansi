<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('customers', 'name')->ignore($this->route('customer'))],
            'email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:30'],
            'payment_terms' => ['required', 'integer', 'min:0', 'max:180'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama pelanggan', 'phone' => 'telepon', 'address' => 'alamat', 'tax_number' => 'NPWP', 'payment_terms' => 'termin'];
    }
}
