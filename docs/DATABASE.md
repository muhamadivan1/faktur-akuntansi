# Database

MySQL 8 (InnoDB, `utf8mb4`). Uang disimpan sebagai BIGINT rupiah utuh. Skema bisnis ada di satu migrasi: `database/migrations/2026_12_23_000010_create_accounting_tables.php`.

## 1. ERD

```mermaid
erDiagram
    users ||--o{ journal_entries : membuat
    users ||--o{ invoices : membuat
    users ||--o{ payments : mencatat
    users ||--o{ expenses : "mengajukan / memutuskan"
    users |o--o{ fiscal_periods : menutup
    accounts ||--o{ journal_lines : dipakai
    accounts ||--o{ invoice_items : pendapatan
    accounts ||--o{ payments : "kas/bank"
    accounts ||--o{ expenses : "beban, kas/bank"
    journal_entries ||--|{ journal_lines : berisi
    journal_entries |o--o| journal_entries : dibalik
    customers ||--o{ invoices : ditagih
    customers ||--o{ payments : membayar
    invoices ||--|{ invoice_items : berisi
    invoices ||--o{ payment_allocations : dibayar
    payments ||--|{ payment_allocations : dibagi

    accounts {
        bigint id PK
        string code UK
        string name
        string type
        boolean is_cash
        string system_key UK
        boolean is_active
    }
    fiscal_periods {
        bigint id PK
        char period UK
        timestamp closed_at
        bigint closed_by FK
    }
    journal_entries {
        bigint id PK
        string number UK
        date date
        string description
        string source_type
        bigint source_id
        bigint reversal_of_id UK
        bigint created_by FK
    }
    journal_lines {
        bigint id PK
        bigint journal_entry_id FK
        bigint account_id FK
        bigint debit
        bigint credit
        string memo
    }
    customers {
        bigint id PK
        string name UK
        string tax_number
        smallint payment_terms
        boolean is_active
    }
    invoices {
        bigint id PK
        string number UK
        bigint customer_id FK
        date issue_date
        date due_date
        string status
        decimal tax_rate
        bigint total
        bigint paid_amount
    }
    invoice_items {
        bigint id PK
        bigint invoice_id FK
        bigint account_id FK
        string description
        int quantity
        bigint unit_price
        bigint line_total
    }
    payments {
        bigint id PK
        string number UK
        bigint customer_id FK
        bigint account_id FK
        date date
        bigint amount
        timestamp voided_at
    }
    payment_allocations {
        bigint id PK
        bigint payment_id FK
        bigint invoice_id FK
        bigint amount
    }
    expenses {
        bigint id PK
        string number UK
        date date
        bigint account_id FK
        bigint cash_account_id FK
        bigint amount
        string status
        bigint created_by FK
        bigint reviewed_by FK
    }
```

## 2. Kamus data (kolom yang perlu penjelasan)

| Tabel                 | Kolom                      | Penjelasan                                                                                           |
| --------------------- | -------------------------- | ---------------------------------------------------------------------------------------------------- |
| `accounts`            | `type`                     | `asset`, `liability`, `equity`, `revenue`, `expense`. Menentukan saldo normal dan letak di laporan   |
| `accounts`            | `is_cash`                  | Bisa dipilih sebagai kas/bank di pembayaran dan pengeluaran                                          |
| `accounts`            | `system_key`               | `receivable`, `tax_payable`. Dipakai jurnal otomatis, tidak bisa dinonaktifkan                       |
| `fiscal_periods`      | `period`, `closed_at`      | Satu baris per bulan (`2026-12`). `closed_at` terisi berarti terkunci                                |
| `journal_entries`     | `source_type`, `source_id` | Dokumen asal: `invoice`, `payment`, `expense`. Kosong berarti jurnal umum                            |
| `journal_entries`     | `reversal_of_id`           | Jurnal yang dibalik. UNIQUE, jadi hanya bisa dibalik satu kali                                       |
| `journal_lines`       | `debit`, `credit`          | CHECK `(debit = 0) <> (credit = 0)`: tepat salah satu terisi                                         |
| `invoices`            | `number`                   | Kosong selama draf, diisi saat terbit                                                                |
| `invoices`            | `status`                   | `draft`, `issued`, `partial`, `paid`, `void`. "Jatuh tempo" dihitung dari `due_date`, tidak disimpan |
| `invoices`            | `tax_rate`                 | Salinan tarif PPN saat dibuat. 0 berarti tanpa PPN                                                   |
| `invoices`            | `paid_amount`              | Turunan dari alokasi pembayaran yang tidak batal, dicek `ledger:check`                               |
| `payment_allocations` |                            | UNIQUE (`payment_id`, `invoice_id`). Satu pembayaran ke banyak faktur, satu faktur bisa dicicil      |
| `expenses`            | `status`                   | `submitted`, `approved`, `rejected`. Hanya `approved` yang punya jurnal                              |

## 3. Indeks

| Indeks                                    | Untuk                               |
| ----------------------------------------- | ----------------------------------- |
| `journal_entries.date`                    | Laporan per rentang tanggal         |
| `journal_entries(source_type, source_id)` | Mencari jurnal milik satu dokumen   |
| `invoices(status, due_date)`              | Daftar jatuh tempo dan umur piutang |
| `expenses.status`                         | Antrean persetujuan                 |
| UNIQUE pada semua kolom `number`          | Pengaman terakhir nomor dobel       |

## 4. Data contoh

`php artisan migrate:fresh --seed` memutar ulang ±6 bulan pembukuan sampai hari ini lewat service yang sama dengan aplikasi: tagihan bulanan, proyek, pembayaran tepat waktu/terlambat/dicicil/macet, gaji, sewa, penyusutan, setoran PPN, dan tutup buku setiap tanggal 10. Angka acak memakai seed tetap, sehingga hasilnya sama untuk tanggal yang sama.
