<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Customer;

/** Daftar pilihan (dropdown) yang dipakai banyak halaman. */
class Options
{
    /** Akun aktif menurut jenis, mis. accounts('revenue'). */
    public static function accounts(string ...$types): array
    {
        return Account::query()->where('is_active', true)->when($types, fn ($q) => $q->whereIn('type', $types))->orderBy('code')->get()
            ->map(fn ($a) => Present::accountOption($a))->all();
    }

    public static function cashAccounts(): array
    {
        return Account::query()->where('is_active', true)->where('is_cash', true)->orderBy('code')->get()->map(fn ($a) => Present::accountOption($a))->all();
    }

    public static function customers(): array
    {
        return Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'payment_terms'])->toArray();
    }

    /** @param  class-string<\BackedEnum>  $enum */
    public static function enum(string $enum): array
    {
        return array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], $enum::cases());
    }
}
