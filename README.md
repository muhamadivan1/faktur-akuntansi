# Faktur Akuntansi

Aplikasi **faktur dan akuntansi double-entry** untuk perusahaan jasa: faktur penjualan, pembayaran bertahap, pengeluaran dengan **persetujuan manajer**, **jurnal otomatis**, **tutup buku bulanan**, serta laporan **laba rugi, neraca, neraca saldo, dan umur piutang**.

Dibangun dengan **Laravel 13 + Inertia.js v3 + Vue 3 (TypeScript) + MySQL 8 + Tailwind CSS v4**, dites dengan **Pest, Vitest, dan Playwright**, dan dilengkapi **Docker** serta **GitHub Actions**.

> _English summary:_ An invoicing and double-entry accounting app built with Laravel 13, Inertia v3, Vue 3 + TypeScript and MySQL 8. Invoices, payments and approved expenses post to an immutable general ledger through a single service that enforces balanced entries and open periods. A database CHECK constraint backs this up, and mistakes are fixed with reversal entries, never edits. Balances are always derived from journal lines, money is stored as integer rupiah, invoice numbers are assigned on issue so there are no gaps, and expense creators cannot approve their own requests. Months are closed in order and stay locked. Reports include income statement, balance sheet, trial balance and receivable aging. 86 Pest tests run on real MySQL, and a ledger audit runs after every feature test.

![Dashboard](docs/screenshots/02-dashboard.png)

## Coba demonya

- **Demo online (tanpa server):** setelah GitHub Pages diaktifkan, demo ada di `https://muhamadivan1.github.io/faktur-akuntansi/`. Demo memakai halaman Vue yang sama dengan aplikasi asli, tetapi aturan pembukuannya dijalankan di browser. Lihat [ADR-0005](docs/adr/0005-mode-demo-tanpa-server.md).
- **Jalankan lengkap:** lihat [Menjalankan secara lokal](#menjalankan-secara-lokal).

Akun contoh (password semua `Password123`):

| Peran            | Email                    | Nama            |
| ---------------- | ------------------------ | --------------- |
| Manajer Keuangan | `manager@akuntansi.test` | Rina Kusumawati |
| Manajer Keuangan | `hendra@akuntansi.test`  | Hendra Wijaya   |
| Staf Keuangan    | `staf@akuntansi.test`    | Sari Puspita    |
| Staf Keuangan    | `dimas@akuntansi.test`   | Dimas Prakoso   |

## Masalah yang diselesaikan

Banyak usaha kecil menengah membuat faktur di Word dan mencatat keuangan di Excel. Akibatnya faktur jatuh tempo lupa ditagih, saldo piutang tidak cocok dengan daftar faktur, pengeluaran keluar tanpa persetujuan, dan laporan bulan lalu bisa berubah karena ada yang menyunting sel lama. Aplikasi ini mencatat setiap dokumen satu kali, menjurnalnya otomatis, dan mengunci bulan yang sudah dilaporkan.

## Fitur utama

| Fitur                     | Penjelasan singkat                                                                                              |
| ------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Faktur                    | Draf, terbit, dibayar sebagian, lunas, batal. Nomor diberikan saat terbit. PPN opsional. Cetak A4 / PDF         |
| Pembayaran                | Satu transfer bisa dibagi ke beberapa faktur, otomatis mulai dari jatuh tempo paling awal                       |
| Pengeluaran               | Diajukan staf, disetujui manajer. **Pengaju tidak bisa menyetujui pengajuannya sendiri**                        |
| Jurnal otomatis           | Faktur, pembayaran, dan pengeluaran langsung dijurnal. Ada jurnal umum untuk penyusutan, pindah dana, koreksi   |
| Buku besar tidak berubah  | Jurnal tidak bisa disunting atau dihapus. Kesalahan dikoreksi dengan jurnal pembalik                            |
| Tutup buku                | Bulan ditutup berurutan setelah daftar periksa bersih, lalu menolak transaksi baru                              |
| Laporan                   | Laba rugi, neraca, neraca saldo, umur piutang, buku besar per akun, ekspor jurnal CSV                           |
| Pemeriksaan keutuhan data | `ledger:check` tiap malam: jurnal seimbang, jumlah dibayar = alokasi, saldo piutang = sisa faktur               |
| Pengingat                 | `invoices:remind-overdue` setiap hari kerja, satu notifikasi ringkas berisi jumlah dan nilai faktur jatuh tempo |

Tangkapan layar lain ada di [`docs/screenshots`](docs/screenshots).

## Tech stack

| Lapisan       | Teknologi                                                                                 |
| ------------- | ----------------------------------------------------------------------------------------- |
| Backend       | PHP 8.3, Laravel 13, Inertia Laravel v3, Ziggy                                            |
| Frontend      | Vue 3.5 + TypeScript, Inertia Vue v3, Tailwind CSS v4, Chart.js, Lucide icons, Vite 8     |
| Database      | MySQL 8 (InnoDB)                                                                          |
| Testing       | Pest 4 (unit & feature), Vitest + Vue Test Utils, Playwright (E2E)                        |
| Kualitas kode | Laravel Pint, ESLint, Prettier, vue-tsc                                                   |
| DevOps        | Docker (Nginx + PHP-FPM + Supervisor), Docker Compose, GitHub Actions (CI + GitHub Pages) |

## Arsitektur singkat

```mermaid
flowchart LR
    B[Browser<br/>Vue 3 + Inertia] --> R[Middleware<br/>auth, role]
    R --> C[Controller tipis<br/>+ Form Request]
    C --> I[InvoiceService]
    C --> P[PaymentService]
    C --> E[ExpenseService]
    I --> L[LedgerService<br/>satu-satunya pintu ke buku besar]
    P --> L
    E --> L
    C --> L
    L --> M[(MySQL 8<br/>journal_lines)]
    C --> F[FinancialReports] --> M
    C --> T[PeriodService<br/>tutup buku] --> M
```

Semua jurnal melewati `LedgerService::post()`, sehingga aturan "debit = kredit" dan "bulan masih terbuka" tidak bisa terlewat. Penjelasan lengkap di [ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Menjalankan secara lokal

Prasyarat: PHP 8.3 (ekstensi `pdo_mysql`, `intl`), Composer 2, Node.js 22, MySQL 8.

```bash
git clone https://github.com/muhamadivan1/faktur-akuntansi.git
cd faktur-akuntansi
composer install
npm ci
cp .env.example .env
php artisan key:generate

# buat database dulu, contoh:
# CREATE DATABASE akuntansi; CREATE USER 'akuntansi'@'localhost' IDENTIFIED BY 'secret';
# GRANT ALL ON akuntansi.* TO 'akuntansi'@'localhost';
php artisan migrate --seed   # memutar ulang ±6 bulan pembukuan contoh

npm run build                # atau `npm run dev` saat mengembangkan
php artisan serve            # buka http://127.0.0.1:8000
```

Dengan Docker (belum diuji di lingkungan pembuat, lihat [DEPLOYMENT.md](docs/DEPLOYMENT.md)):

```bash
export APP_KEY="base64:$(openssl rand -base64 32)"
docker compose up -d --build                        # buka http://localhost:8080
docker compose exec app php artisan db:seed --force # opsional: data contoh
```

## Testing

```bash
vendor/bin/pest                 # 86 tes unit & feature (butuh DB akuntansi_test)
npm test                        # 27 tes Vitest
npx playwright test             # 5 skenario E2E di browser
vendor/bin/pint --test && npm run lint && npm run format:check && npm run typecheck
```

Strategi dan hasil lengkap ada di [TESTING.md](docs/TESTING.md).

## Dokumentasi

| Dokumen                                      | Isi                                                                                |
| -------------------------------------------- | ---------------------------------------------------------------------------------- |
| [PRD](docs/PRD.md)                           | Latar belakang, persona, kebutuhan, aturan bisnis, kriteria penerimaan             |
| [Arsitektur](docs/ARCHITECTURE.md)           | Lapisan aplikasi, alur jurnal, penguncian, laporan                                 |
| [ADR](docs/adr)                              | Keputusan: monolith Inertia, uang integer, jurnal immutable, tutup buku, mode demo |
| [Database](docs/DATABASE.md)                 | ERD dan kamus data                                                                 |
| [Rute](docs/API.md)                          | Semua rute, method, dan peran yang boleh mengakses                                 |
| [UML](docs/UML.md)                           | Use case, class, sequence, state, activity, deployment                             |
| [BPMN](docs/BPMN.md)                         | Proses as-is dan to-be, file `.bpmn` di [docs/bpmn](docs/bpmn)                     |
| [Testing](docs/TESTING.md)                   | Piramida tes, daftar skenario, cara menjalankan                                    |
| [Keamanan](docs/SECURITY.md)                 | Kontrol keamanan, kontrol internal, dan batasannya                                 |
| [Deployment](docs/DEPLOYMENT.md)             | Docker, server biasa, penjadwal, GitHub Pages                                      |
| [Panduan pengguna](docs/USER_GUIDE.md)       | Cara pakai per peran                                                               |
| [Panduan wawancara](docs/INTERVIEW_GUIDE.md) | Cara menjelaskan proyek ini saat interview                                         |
| [Panduan GitHub](PANDUAN_GITHUB.md)          | Nama, deskripsi, topics repo, dan urutan commit sampai push                        |

## Struktur folder (ringkas)

```text
app/
├── Enums/            # Role, AccountType (saldo normal), InvoiceStatus, ExpenseStatus
├── Http/             # Controller tipis, Form Request, Middleware
├── Models/           # Eloquent model; JournalEntry & JournalLine menolak update/delete
├── Services/         # LedgerService, InvoiceService, PaymentService, ExpenseService,
│                     # PeriodService, FinancialReports, LedgerAudit
└── Support/          # DocumentNumber, DateRange, Options, Present (bentuk props)
resources/js/
├── pages/            # Halaman Inertia (Vue SFC)
├── components/       # InvoiceLinesEditor, MoneyInput, ExpenseList, JournalTable, ...
├── lib/              # format.ts, invoice.ts (rumus total, pembagian pembayaran)
└── demo/             # Mode demo tanpa server (untuk artefak & GitHub Pages)
tests/                # Pest: Unit, Feature
e2e/                  # Playwright
docs/                 # Semua dokumentasi
```

## Lisensi

[MIT](LICENSE) © 2026 Muhamad Ivan Fadilah
