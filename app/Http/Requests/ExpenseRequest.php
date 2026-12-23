<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'vendor' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['required', 'string', 'min:3', 'max:200'],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('type', 'expense')->where('is_active', true)],
            'cash_account_id' => ['required', Rule::exists('accounts', 'id')->where('is_cash', true)->where('is_active', true)],
            'amount' => ['required', 'integer', 'min:1', 'max:99999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['date' => 'tanggal', 'vendor' => 'penerima', 'description' => 'keperluan', 'account_id' => 'akun beban', 'cash_account_id' => 'kas/bank', 'amount' => 'jumlah'];
    }
}
