<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\AccountingNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Pagi hari kerja: SATU notifikasi ringkas tentang faktur jatuh tempo untuk seluruh tim keuangan. */
class RemindOverdueInvoices extends Command
{
    protected $signature = 'invoices:remind-overdue';

    protected $description = 'Ingatkan tim keuangan tentang faktur yang lewat jatuh tempo';

    public function handle(): int
    {
        $invoices = Invoice::query()->overdue()->get();
        if ($invoices->isEmpty()) {
            $this->info('Tidak ada faktur jatuh tempo.');

            return self::SUCCESS;
        }

        $total = number_format($invoices->sum(fn ($i) => $i->outstanding()), 0, ',', '.');
        Notification::send(User::query()->where('is_active', true)->get(), new AccountingNotification(
            'invoice_overdue', 'Faktur lewat jatuh tempo', "{$invoices->count()} faktur senilai Rp {$total} belum dibayar. Segera tagih pelanggan.",
            'invoices.index', ['status' => 'overdue'],
        ));
        $this->info("Pengingat dikirim: {$invoices->count()} faktur.");

        return self::SUCCESS;
    }
}
