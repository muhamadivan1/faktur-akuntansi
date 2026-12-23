<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Bentuk dasar jurnal umum. Aturan debit = kredit diperiksa LedgerService agar berlaku untuk semua jalur. */
class JournalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'min:5', 'max:200'],
            'lines' => ['required', 'array', 'min:2', 'max:'.config('accounting.max_lines')],
            'lines.*.account_id' => ['required', Rule::exists('accounts', 'id')->where('is_active', true)],
            'lines.*.debit' => ['nullable', 'integer', 'min:0'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return ['date' => 'tanggal', 'description' => 'keterangan', 'lines' => 'baris jurnal', 'lines.*.account_id' => 'akun', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'kredit'];
    }
}
