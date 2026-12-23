# Arsitektur

## 1. Gambaran umum

Aplikasi ini **monolith Laravel** dengan frontend **Vue 3 lewat Inertia.js**. Tidak ada REST API terpisah; controller mengirim props langsung ke halaman Vue ([ADR-0001](adr/0001-monolith-inertia.md)).

```mermaid
flowchart TB
    subgraph Browser
        V[Halaman Vue + komponen]
        L[lib/invoice.ts<br/>pratinjau total]
    end
    subgraph Laravel
        MW[Middleware: auth, role]
        FR[Form Request]
        CT[Controller tipis]
        IS[InvoiceService]
        PS[PaymentService]
        ES[ExpenseService]
        LS[LedgerService]
        PD[PeriodService]
        RP[FinancialReports]
        AU[LedgerAudit]
        PR[Support/Present]
        CMD[Command terjadwal]
    end
    DB[(MySQL 8)]
    V -->|request Inertia| MW --> FR --> CT
    CT --> IS & PS & ES & LS & PD & RP
    IS & PS & ES --> LS
    LS & PD & RP --> DB
    CMD --> AU --> DB
    CT --> PR -->|props| V
```

## 2. Lapisan dan tanggung jawab

| Lapisan            | Isi                                                     | Aturan                                                               |
| ------------------ | ------------------------------------------------------- | -------------------------------------------------------------------- |
| Route + middleware | `routes/web.php`, `EnsureRole`                          | Rute khusus manajer dikelompokkan dalam `role:manager`               |
| Form Request       | `InvoiceRequest`, `JournalRequest`, ...                 | Bentuk input, tanggal, akun yang boleh dipilih                       |
| Controller         | `InvoiceController`, `PaymentController`, ...           | Tipis: panggil service, pilih halaman, pesan flash                   |
| Service dokumen    | `InvoiceService`, `PaymentService`, `ExpenseService`    | Siklus dokumen, kunci baris, menyusun baris jurnal                   |
| Buku besar         | `LedgerService`                                         | Satu-satunya tempat yang membuat `journal_entries`                   |
| Laporan            | `FinancialReports`                                      | Agregasi SQL dari `journal_lines`, tidak menyimpan saldo             |
| Pemeriksa          | `LedgerAudit`                                           | Membandingkan dua sumber angka yang seharusnya sama                  |
| Enum               | `AccountType`, `InvoiceStatus`, `ExpenseStatus`, `Role` | Saldo normal, label, dan aturan status di satu tempat                |
| Presenter          | `Support/Present`                                       | Satu bentuk data per jenis baris untuk semua halaman (dan mode demo) |

## 3. Pemetaan jurnal otomatis

| Kejadian                  | Debit                      | Kredit                                        |
| ------------------------- | -------------------------- | --------------------------------------------- |
| Faktur terbit             | 1210 Piutang Usaha (total) | 4xxx Pendapatan per akun, 2210 Utang PPN      |
| Pembayaran diterima       | 11xx Kas/Bank              | 1210 Piutang Usaha                            |
| Pengeluaran disetujui     | 5xxx Beban                 | 11xx Kas/Bank                                 |
| Pembatalan / jurnal balik | Akun yang tadinya kredit   | Akun yang tadinya debit (bertanggal hari ini) |

Akun Piutang dan Utang PPN ditemukan lewat `accounts.system_key`, bukan kode, sehingga perusahaan bebas mengganti kode dan namanya.

## 4. Alur penting

### 4.1 Tiga lapis pengaman keseimbangan

1. `LedgerService::normalize()` menolak baris tidak sah dan total yang berbeda.
2. CHECK constraint `chk_debit_xor_credit` di MySQL menolak baris yang berisi keduanya atau kosong.
3. `ledger:check` tiap malam memeriksa ulang seluruh data, termasuk perubahan dari luar aplikasi.

### 4.2 Penguncian (konkurensi)

| Situasi                                       | Cara                                                                                             |
| --------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Dua orang menerbitkan draf yang sama          | `lockForUpdate` pada faktur, lalu status diperiksa ulang di dalam transaksi                      |
| Dua orang mencatat pelunasan faktur yang sama | Semua faktur dikunci **berurutan menurut id** (mencegah deadlock), sisa tagihan dihitung ulang   |
| Nomor dokumen bersamaan                       | Baris nomor terakhir bulan itu dikunci, dan kolom `number` UNIQUE sebagai pengaman terakhir      |
| Transaksi masuk saat manajer menutup buku     | Posting mengambil kunci **bersama** pada baris periode, tutup buku mengambil kunci **eksklusif** |

```mermaid
sequenceDiagram
    participant S as Staf (terbitkan faktur)
    participant M as Manajer (tutup November)
    participant P as Baris periode 2026-11
    S->>P: sharedLock, masih terbuka
    M->>P: lockForUpdate
    Note over M,P: menunggu transaksi staf selesai
    S->>S: tulis jurnal, COMMIT
    P-->>M: kunci didapat
    M->>P: periksa draf & pengajuan, isi closed_at, COMMIT
```

### 4.3 Koreksi tanpa menghapus jejak

Membatalkan faktur atau pembayaran memanggil `LedgerService::reverse()`: jurnal baru dengan debit dan kredit ditukar. Tanggalnya **hari ini**, bukan tanggal asal, sehingga laporan bulan yang sudah ditutup tidak berubah. `reversal_of_id` UNIQUE menjamin satu jurnal hanya dibalik satu kali ([ADR-0003](adr/0003-jurnal-tidak-bisa-diubah.md)).

### 4.4 Laporan

| Laporan      | Sumber                                                                                       |
| ------------ | -------------------------------------------------------------------------------------------- |
| Laba rugi    | Saldo akun pendapatan dan beban pada rentang tanggal                                         |
| Neraca       | Saldo sejak awal sampai tanggal; laba ditahan dan laba berjalan **dihitung**, tidak dijurnal |
| Neraca saldo | Saldo tiap akun di sisi debit atau kredit; totalnya harus sama                               |
| Buku besar   | Saldo awal + mutasi + saldo berjalan satu akun                                               |
| Umur piutang | Sisa faktur menurut hari keterlambatan: 0, 1–30, 31–60, 61–90, > 90                          |

## 5. Penjadwal

| Command                   | Jadwal            | Fungsi                                                      |
| ------------------------- | ----------------- | ----------------------------------------------------------- |
| `ledger:check`            | Setiap hari 01.00 | Memeriksa keutuhan buku besar, exit code 1 bila ada masalah |
| `invoices:remind-overdue` | Hari kerja 07.30  | Satu notifikasi ringkas faktur jatuh tempo ke tim keuangan  |

## 6. Mode demo

`resources/js/demo` berisi "server" TypeScript yang meniru controller dan service, memakai halaman Vue yang sama dan data dari `php artisan demo:export` ([ADR-0005](adr/0005-mode-demo-tanpa-server.md)).
