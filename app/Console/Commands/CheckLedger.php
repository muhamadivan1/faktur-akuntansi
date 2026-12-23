<?php

namespace App\Console\Commands;

use App\Services\LedgerAudit;
use Illuminate\Console\Command;

/** Pemeriksaan keutuhan buku besar tiap malam. Exit code 1 bila ada masalah (bisa dipantau monitoring). */
class CheckLedger extends Command
{
    protected $signature = 'ledger:check';

    protected $description = 'Periksa jurnal seimbang, jumlah dibayar = alokasi, dan piutang = sisa faktur';

    public function handle(LedgerAudit $audit): int
    {
        $issues = $audit->run();
        foreach ($issues as $issue) {
            $this->error($issue);
        }
        if ($issues) {
            return self::FAILURE;
        }
        $this->info('Buku besar sehat: semua jurnal seimbang dan piutang cocok dengan faktur.');

        return self::SUCCESS;
    }
}
