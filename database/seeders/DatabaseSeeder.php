<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\LedgerService;
use App\Services\PaymentService;
use App\Services\PeriodService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh perusahaan perangkat lunak fiktif "PT Solusi Digital Nusantara".
 *
 * Seeder TIDAK menulis jurnal atau status secara langsung. Ia memutar ulang ±6 bulan pembukuan
 * lewat service yang sama dengan aplikasi (faktur → pembayaran → pengeluaran → tutup buku),
 * sehingga semua laporan dan `ledger:check` konsisten seperti pemakaian sungguhan.
 * Angka acak memakai seed tetap (mt_srand) sehingga hasilnya selalu sama untuk tanggal yang sama.
 */
class DatabaseSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, int> kode akun => id */
    private array $accounts = [];

    /** Jadwal bayar: tanggal => daftar [faktur, porsi]. @var array<string, list<array{0:int,1:float}>> */
    private array $schedule = [];

    public function run(LedgerService $ledger, InvoiceService $invoices, PaymentService $payments, ExpenseService $expenses, PeriodService $periods): void
    {
        mt_srand(42);
        $today = CarbonImmutable::today();
        $start = $today->startOfMonth()->subMonthsNoOverflow(5);
        Carbon::setTestNow($start->setTime(8, 0));

        $this->seedUsers();
        $this->call(AccountSeeder::class);
        $this->accounts = Account::query()->pluck('id', 'code')->all();
        $customers = $this->seedCustomers();

        $ledger->postManual($start->toDateString(), 'Saldo awal pembukuan', [
            $this->line('1110', 5_000_000), $this->line('1120', 420_000_000), $this->line('1130', 150_000_000),
            $this->line('1310', 72_000_000), $this->line('1510', 96_000_000), $this->line('3110', 0, 743_000_000),
        ], $this->users['rina']);

        for ($day = $start; $day->lte($today); $day = $day->addDay()) {
            $isToday = $day->equalTo($today);
            Carbon::setTestNow($day->setTime(9, 0));

            // Tutup buku: dikerjakan manajer tanggal 10, kecuali bulan lalu (dibiarkan terbuka untuk dicoba)
            if ($day->day === 10 && $day->subMonthNoOverflow()->format('Y-m') < $today->subMonthNoOverflow()->format('Y-m') && $day->subMonthNoOverflow()->gte($start)) {
                $periods->close($day->subMonthNoOverflow()->format('Y-m'), $this->users['rina']);
            }
            if ($day->isWeekend()) {
                continue;
            }

            // Tagihan pemeliharaan bulanan di hari kerja pertama untuk tiga pelanggan tetap
            if ($day->day <= 3 && ! Invoice::query()->where('issue_date', 'like', $day->format('Y-m').'-%')->exists()) {
                foreach (array_slice($customers, 0, 3) as $customer) {
                    $this->bill($invoices, $customer, $day, [['4130', 'Pemeliharaan & dukungan sistem '.$day->locale('id')->translatedFormat('F Y'), 1, 6_500_000 + 500_000 * mt_rand(0, 4)]]);
                }
            }
            if (mt_rand(1, 100) <= 34) {
                $this->bill($invoices, $customers[mt_rand(0, count($customers) - 1)], $day, $this->randomItems());
            }

            foreach ($this->schedule[$day->toDateString()] ?? [] as [$invoiceId, $portion]) {
                $this->pay($payments, Invoice::query()->findOrFail($invoiceId), $portion, $day);
            }
            $this->expensesFor($expenses, $day, $isToday);

            // Setor PPN bulan sebelumnya & isi bank payroll di hari kerja pertama setelah tanggal 15
            if ($day->day >= 15 && $day->previousWeekday()->day < 15 && $day->previousWeekday()->month === $day->month) {
                $previous = $day->subMonthNoOverflow()->format('Y-m');
                $tax = (int) Invoice::query()->where('issue_date', 'like', "{$previous}-%")->whereNotIn('status', ['draft', 'void'])->sum('tax_amount');
                if ($tax > 0) {
                    $ledger->postManual($day->toDateString(), "Setor PPN masa {$previous}", [$this->line('2210', $tax), $this->line('1120', 0, $tax)], $this->users['hendra']);
                }
                $ledger->postManual($day->toDateString(), 'Pindah dana ke bank payroll', [$this->line('1130', 92_000_000), $this->line('1120', 0, 92_000_000)], $this->users['hendra']);
            }

            // Penyusutan & amortisasi sewa di hari kerja terakhir bulan
            if ($day->nextWeekday()->month !== $day->month) {
                $ledger->postManual($day->toDateString(), 'Penyusutan peralatan '.$day->format('m/Y'), [$this->line('5180', 2_000_000), $this->line('1590', 0, 2_000_000)], $this->users['hendra']);
                $ledger->postManual($day->toDateString(), 'Amortisasi sewa kantor '.$day->format('m/Y'), [$this->line('5120', 12_000_000), $this->line('1310', 0, 12_000_000)], $this->users['hendra']);
            }
        }

        $this->finalTouches($invoices, $payments, $expenses, $customers, $today);
        Carbon::setTestNow($today->setTime(7, 30));
        Artisan::call('invoices:remind-overdue');
        DB::table('notifications')->where('created_at', '<', $today->subDays(3))->update(['read_at' => DB::raw('created_at')]);
        Carbon::setTestNow();
    }

    private function seedUsers(): void
    {
        $people = [
            'rina' => ['Rina Kusumawati', 'manager@akuntansi.test', Role::Manager, '0812-3300-1001'],
            'hendra' => ['Hendra Wijaya', 'hendra@akuntansi.test', Role::Manager, '0812-3300-1002'],
            'sari' => ['Sari Puspita', 'staf@akuntansi.test', Role::Finance, '0813-3300-2001'],
            'dimas' => ['Dimas Prakoso', 'dimas@akuntansi.test', Role::Finance, '0813-3300-2002'],
        ];
        foreach ($people as $key => [$name, $email, $role, $phone]) {
            $this->users[$key] = User::create(['name' => $name, 'email' => $email, 'password' => 'Password123', 'role' => $role, 'department' => 'Keuangan', 'phone' => $phone]);
        }
    }

    /** @return list<Customer> */
    private function seedCustomers(): array
    {
        $rows = [
            ['PT Sinar Niaga Nusantara', 'Bandung', 30], ['PT Andalas Farma Medika', 'Jakarta', 30], ['RS Ibu dan Anak Kasih Bunda', 'Bandung', 45],
            ['PT Garuda Plastik Indonesia', 'Bekasi', 30], ['PT Mitra Boga Lestari', 'Bandung', 14], ['Yayasan Pendidikan Cendekia Bangsa', 'Bandung', 45],
            ['PT Cahaya Retail Nusantara', 'Jakarta', 14], ['Hotel Puri Asri Lembang', 'Bandung Barat', 30], ['PT Rasa Kopi Priangan', 'Bandung', 14],
            ['CV Karya Mandiri Teknik', 'Cimahi', 30], ['Koperasi Karyawan Sejahtera Abadi', 'Bandung', 30], ['BUMDes Maju Bersama', 'Sumedang', 30],
        ];

        return array_map(function ($row) {
            [$name, $city, $terms] = $row;
            $slug = str($name)->after(' ')->slug();

            return Customer::create([
                'name' => $name, 'email' => "keuangan@{$slug}.example", 'phone' => '022-'.mt_rand(500, 899).'-'.mt_rand(1000, 9999),
                'address' => 'Jl. '.['Asia Afrika', 'Ahmad Yani', 'Diponegoro', 'Merdeka'][mt_rand(0, 3)].' No. '.mt_rand(3, 220).', '.$city, 'payment_terms' => $terms,
            ]);
        }, $rows);
    }

    private function randomItems(): array
    {
        $users = mt_rand(2, 6) * 5;

        return [
            [['4110', "Lisensi ERP Cloud {$users} pengguna", $users, 3_600_000 / 2], ['4120', 'Jasa implementasi & konfigurasi', 1, 18_000_000]],
            [['4110', "Lisensi HRIS {$users}0 karyawan", $users * 10, 120_000], ['4120', 'Pelatihan pengguna (hari)', mt_rand(1, 3), 3_500_000]],
            [['4110', 'Lisensi POS per outlet', mt_rand(3, 10), 2_400_000], ['4120', 'Instalasi & serah terima', 1, 4_500_000]],
            [['4120', 'Integrasi API sistem pihak ketiga', 1, 18_000_000]],
            [['4120', 'Migrasi data dari sistem lama', 1, 7_500_000], ['4120', 'Pendampingan go-live (hari)', mt_rand(2, 5), 2_500_000]],
        ][mt_rand(0, 4)];
    }

    /** Terbitkan faktur dan rencanakan kapan pelanggan membayar (tepat waktu, telat, mencicil, atau macet). */
    private function bill(InvoiceService $service, Customer $customer, CarbonImmutable $day, array $items): Invoice
    {
        $due = $day->addDays($customer->payment_terms);
        $by = $this->users[mt_rand(0, 1) ? 'sari' : 'dimas'];
        $invoice = $service->issue($service->save(null, $this->payload($customer, $day, $due, $items), $by), $by);

        $roll = mt_rand(1, 100);
        $plan = match (true) {
            $roll <= 58 => [[$due->subDays(mt_rand(0, 10)), 1.0]],
            $roll <= 78 => [[$due->addDays(mt_rand(3, 25)), 1.0]],
            $roll <= 92 => [[$due->subDays(mt_rand(0, 5)), 0.5], [$due->addDays(mt_rand(10, 30)), 1.0]],
            default => [], // macet: belum ada kabar
        };
        foreach ($plan as [$date, $portion]) {
            $date = $date->lt($day) ? $day : $date;
            $date = $date->isWeekend() ? $date->nextWeekday() : $date;
            $this->schedule[$date->toDateString()][] = [$invoice->id, $portion];
        }

        return $invoice;
    }

    private function payload(Customer $customer, CarbonImmutable $day, CarbonImmutable $due, array $items): array
    {
        return [
            'customer_id' => $customer->id, 'issue_date' => $day->toDateString(), 'due_date' => $due->toDateString(), 'with_tax' => true,
            'notes' => 'Mohon cantumkan nomor faktur pada berita transfer.',
            'items' => array_map(fn ($i) => ['account_id' => $this->accounts[$i[0]], 'description' => $i[1], 'quantity' => $i[2], 'unit_price' => (int) $i[3]], $items),
        ];
    }

    private function pay(PaymentService $service, Invoice $invoice, float $portion, CarbonImmutable $day): void
    {
        if ($invoice->outstanding() === 0) {
            return;
        }
        $service->record([
            'customer_id' => $invoice->customer_id, 'account_id' => $this->accounts['1120'], 'date' => $day->toDateString(), 'reference' => 'TRF'.$day->format('ymd').mt_rand(1000, 9999),
        ], [['invoice_id' => $invoice->id, 'amount' => (int) floor($invoice->outstanding() * $portion)]], $this->users['sari']);
    }

    private function expensesFor(ExpenseService $service, CarbonImmutable $day, bool $isToday): void
    {
        $list = [];
        if ($day->day >= 25 && ! Expense::query()->where('account_id', $this->accounts['5110'])->where('date', 'like', $day->format('Y-m').'-%')->exists()) {
            $list[] = ['Karyawan', 'Gaji bulan '.$day->format('m/Y'), '5110', '1130', 92_000_000];
        }
        if ($day->day >= 5 && ! Expense::query()->where('account_id', $this->accounts['5130'])->where('date', 'like', $day->format('Y-m').'-%')->exists()) {
            $list[] = ['Penyedia listrik & internet', 'Tagihan listrik, air, internet', '5130', '1120', mt_rand(38, 52) * 100_000];
            $list[] = ['Penyedia Cloud Contoh', 'Sewa server & langganan aplikasi', '5140', '1120', mt_rand(90, 130) * 100_000];
        }
        if (mt_rand(1, 100) <= 16) {
            $list[] = [
                ['Travel Contoh', 'Perjalanan dinas ke lokasi pelanggan', '5160', '1110', mt_rand(3, 9) * 50_000],
                ['Toko ATK Contoh', 'Kertas, tinta, dan alat tulis', '5170', '1110', mt_rand(3, 10) * 30_000],
                ['Agensi Iklan Contoh', 'Iklan digital', '5150', '1120', mt_rand(20, 70) * 100_000],
            ][mt_rand(0, 2)];
        }
        if ($isToday) {
            return; // pengajuan hari ini diatur di finalTouches()
        }
        foreach ($list as [$vendor, $description, $account, $cash, $amount]) {
            $service->approve($service->submit($this->expense($day, $vendor, $description, $account, $cash, $amount), $this->users['dimas']), $this->users[mt_rand(0, 3) ? 'rina' : 'hendra']);
        }
    }

    /** Kondisi "hari ini" agar setiap alur bisa langsung dicoba. */
    private function finalTouches(InvoiceService $invoices, PaymentService $payments, ExpenseService $expenses, array $customers, CarbonImmutable $today): void
    {
        Carbon::setTestNow($today->setTime(10, 0));
        $sari = $this->users['sari'];

        // Dua pengajuan menunggu, satu diajukan manajer sendiri (harus disetujui manajer lain), satu ditolak
        $expenses->submit($this->expense($today, 'Agensi Iklan Contoh', 'Kampanye akhir tahun', '5150', '1120', 12_500_000), $sari);
        $expenses->submit($this->expense($today, 'Travel Contoh', 'Tiket kunjungan pelanggan Jakarta', '5160', '1110', 450_000), $this->users['dimas']);
        $expenses->submit($this->expense($today, 'Hotel Contoh', 'Rapat kerja tim keuangan', '5160', '1120', 6_800_000), $this->users['rina']);
        $expenses->reject($expenses->submit($this->expense($today, 'Toko Elektronik Contoh', 'Kursi pijat ruang istirahat', '5170', '1120', 18_000_000), $this->users['dimas']), 'Tidak ada di anggaran tahun ini.', $this->users['rina']);

        // Satu draf siap diterbitkan
        $invoices->save(null, $this->payload($customers[4], $today, $today->addDays(14), [['4110', 'Lisensi POS per outlet', 6, 2_400_000], ['4120', 'Instalasi & serah terima', 1, 4_500_000]]), $sari);

        // Satu faktur salah harga yang dibatalkan, dan satu pembayaran salah catat yang dibatalkan
        $wrong = $invoices->issue($invoices->save(null, $this->payload($customers[9], $today, $today->addDays(30), [['4120', 'Integrasi API (salah harga)', 1, 180_000_000]]), $sari), $sari);
        $invoices->void($wrong, 'Harga salah ketik, seharusnya 18 juta', $this->users['rina']);
        $right = $invoices->issue($invoices->save(null, $this->payload($customers[9], $today, $today->addDays(30), [['4120', 'Integrasi API sistem pihak ketiga', 1, 18_000_000]]), $sari), $sari);
        $payment = $payments->record(['customer_id' => $right->customer_id, 'account_id' => $this->accounts['1120'], 'date' => $today->toDateString(), 'reference' => 'TRF-SALAH'], [['invoice_id' => $right->id, 'amount' => 5_000_000]], $sari);
        $payments->void($payment, 'Transfer milik pelanggan lain', $this->users['rina']);
    }

    private function expense(CarbonImmutable $day, string $vendor, string $description, string $account, string $cash, int $amount): array
    {
        return ['date' => $day->toDateString(), 'vendor' => $vendor, 'description' => $description, 'account_id' => $this->accounts[$account], 'cash_account_id' => $this->accounts[$cash], 'amount' => $amount];
    }

    private function line(string $code, int $debit, int $credit = 0): array
    {
        return ['account_id' => $this->accounts[$code], 'debit' => $debit, 'credit' => $credit];
    }
}
