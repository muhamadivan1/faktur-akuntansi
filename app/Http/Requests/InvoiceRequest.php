<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form faktur. Total TIDAK dikirim dari browser; server menghitung sendiri. */
class InvoiceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('is_active', true)],
            'issue_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'with_tax' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('accounting.max_lines')],
            'items.*.account_id' => ['required', Rule::exists('accounts', 'id')->where('type', 'revenue')->where('is_active', true)],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'and_issue' => ['boolean'], // simpan lalu langsung terbitkan
        ];
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'pelanggan', 'issue_date' => 'tanggal faktur', 'due_date' => 'jatuh tempo', 'items' => 'baris faktur',
            'items.*.account_id' => 'akun pendapatan', 'items.*.description' => 'uraian', 'items.*.quantity' => 'jumlah', 'items.*.unit_price' => 'harga',
        ];
    }
}
