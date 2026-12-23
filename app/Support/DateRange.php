<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Membaca ?from=&to= dengan aman. Nilai yang tidak valid diganti default: awal bulan ini s.d. hari ini. */
class DateRange
{
    /** @return array{0:string, 1:string} */
    public static function from(Request $request): array
    {
        $to = self::valid($request->query('to')) ?? today()->toDateString();
        $from = self::valid($request->query('from')) ?? substr($to, 0, 7).'-01';

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    private static function valid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
