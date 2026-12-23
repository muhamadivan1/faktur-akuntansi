<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AccountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'regex:/^\d{4}$/', Rule::unique('accounts', 'code')->ignore($this->route('account'))],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'is_cash' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $account = $this->route('account');
            if ($this->boolean('is_cash') && $this->input('type') !== 'asset') {
                $validator->errors()->add('is_cash', 'Akun kas/bank harus berjenis Aset.');
            }
            if (! $account) {
                return;
            }
            // Mengganti jenis akun yang sudah dipakai akan mengubah laporan masa lalu
            if ($account->type->value !== $this->input('type') && $account->lines()->exists()) {
                $validator->errors()->add('type', 'Jenis akun yang sudah punya jurnal tidak bisa diubah.');
            }
            if ($account->system_key && ($account->type->value !== $this->input('type') || ! $this->boolean('is_active', true))) {
                $validator->errors()->add('type', 'Akun sistem dipakai jurnal otomatis, jadi jenis dan status aktifnya tidak bisa diubah.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['code' => 'kode', 'name' => 'nama akun', 'type' => 'jenis'];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Kode akun harus 4 angka, contoh 5110.'];
    }
}
