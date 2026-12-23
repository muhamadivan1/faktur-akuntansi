<?php

namespace App\Enums;

/** Lima kelompok akun akuntansi. Menentukan saldo normal dan letaknya di laporan. */
enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Aset',
            self::Liability => 'Liabilitas',
            self::Equity => 'Ekuitas',
            self::Revenue => 'Pendapatan',
            self::Expense => 'Beban',
        };
    }

    /** Aset & beban bertambah di debit; kewajiban, ekuitas, dan pendapatan bertambah di kredit. */
    public function isDebitNormal(): bool
    {
        return $this === self::Asset || $this === self::Expense;
    }

    /** Ubah (total debit, total kredit) menjadi saldo positif menurut saldo normal akun. */
    public function balance(int $debit, int $credit): int
    {
        return $this->isDebitNormal() ? $debit - $credit : $credit - $debit;
    }
}
