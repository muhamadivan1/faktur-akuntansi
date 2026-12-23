# UML

## 1. Use case

```mermaid
flowchart LR
    S((Staf Keuangan))
    M((Manajer Keuangan))
    T((Penjadwal))
    subgraph Aplikasi Faktur Akuntansi
        U1([Kelola pelanggan])
        U2([Buat & terbitkan faktur])
        U3([Catat pembayaran])
        U4([Ajukan pengeluaran])
        U5([Lihat jurnal & laporan])
        U6([Setujui / tolak pengeluaran])
        U7([Batalkan faktur / pembayaran])
        U8([Posting jurnal umum])
        U9([Tutup buku])
        U10([Kelola akun & pengguna])
        U11([Ingatkan jatuh tempo])
        U12([Periksa keutuhan buku besar])
    end
    S --> U1 & U2 & U3 & U4 & U5
    M --> U1 & U2 & U3 & U4 & U5
    M --> U6 & U7 & U8 & U9 & U10
    T --> U11 & U12
```

## 2. Class diagram (inti domain)

```mermaid
classDiagram
    class LedgerService {
        +post(date, description, lines, by, source, reversalOf) JournalEntry
        +reverse(entry, reason, by) JournalEntry
        +postManual(date, description, lines, by) JournalEntry
        +ensurePeriodOpen(date)
    }
    class InvoiceService {
        +totals(items, taxRate)$ array
        +save(invoice, data, by) Invoice
        +issue(invoice, by) Invoice
        +void(invoice, reason, by) Invoice
        +duplicate(invoice, by) Invoice
    }
    class PaymentService {
        +record(data, allocations, by) Payment
        +void(payment, reason, by) Payment
    }
    class ExpenseService {
        +submit(data, by) Expense
        +approve(expense, by) Expense
        +reject(expense, note, by) Expense
    }
    class PeriodService {
        +close(period, by) FiscalPeriod
        +reopen(period)
        +blockers(period) array
    }
    class FinancialReports {
        +incomeStatement(from, to)
        +balanceSheet(asOf)
        +trialBalance(asOf)
        +ledger(account, from, to)
        +receivableAging()
    }
    class JournalEntry {
        +number
        +date
        +reversal_of_id
    }
    class JournalLine {
        +debit
        +credit
    }
    class Invoice {
        +status
        +outstanding() int
        +isOverdue() bool
    }
    class AccountType {
        <<enumeration>>
        asset
        liability
        equity
        revenue
        expense
        +balance(debit, credit) int
    }
    InvoiceService --> LedgerService
    PaymentService --> LedgerService
    ExpenseService --> LedgerService
    LedgerService --> JournalEntry
    JournalEntry "1" *-- "2..*" JournalLine
    JournalLine --> Account
    Account --> AccountType
    Payment "1" *-- "1..*" PaymentAllocation
    PaymentAllocation --> Invoice
    FinancialReports ..> JournalLine
```

## 3. Sequence: mencatat pembayaran

```mermaid
sequenceDiagram
    actor S as Staf
    participant C as PaymentController
    participant P as PaymentService
    participant L as LedgerService
    participant DB as MySQL
    S->>C: POST /payments (allocations)
    C->>P: record(data, allocations, by)
    P->>DB: BEGIN, SELECT faktur FOR UPDATE (urut id)
    P->>P: cek pemilik, sisa tagihan, tanggal
    P->>DB: INSERT payment + allocations
    P->>DB: UPDATE paid_amount & status faktur
    P->>L: post(Debit Bank, Kredit Piutang)
    L->>DB: kunci bersama periode, cek masih terbuka
    L->>DB: INSERT journal_entries + journal_lines
    P->>DB: COMMIT
    C-->>S: halaman pembayaran + pesan sukses
```

## 4. State: faktur

```mermaid
stateDiagram-v2
    [*] --> draft: simpan
    draft --> draft: ubah
    draft --> [*]: hapus
    draft --> issued: terbitkan (nomor + jurnal)
    issued --> partial: dibayar sebagian
    issued --> paid: dilunasi
    partial --> paid: dilunasi
    paid --> partial: pembayaran dibatalkan
    partial --> issued: semua pembayaran dibatalkan
    paid --> issued: pembayaran tunggal dibatalkan
    issued --> void: dibatalkan manajer (jurnal pembalik)
    void --> [*]
```

## 5. State: pengeluaran

```mermaid
stateDiagram-v2
    [*] --> submitted: diajukan
    submitted --> approved: manajer lain menyetujui (dijurnal)
    submitted --> rejected: manajer lain menolak + alasan
    approved --> [*]
    rejected --> [*]
```

## 6. Activity: tutup buku

```mermaid
flowchart TD
    A([Mulai: pilih bulan]) --> B{Bulan sudah lewat?}
    B -- Tidak --> X[Tolak]
    B -- Ya --> C{Bulan sebelumnya sudah ditutup?}
    C -- Tidak --> X
    C -- Ya --> D{Ada draf faktur?}
    D -- Ya --> X
    D -- Tidak --> E{Ada pengeluaran menunggu?}
    E -- Ya --> X
    E -- Tidak --> F[Kunci baris periode, isi closed_at]
    F --> G([Transaksi baru di bulan itu ditolak])
```

## 7. Deployment

```mermaid
flowchart LR
    U[Browser] -->|HTTPS| RP[Reverse proxy TLS]
    subgraph Docker host
        RP --> N[Nginx]
        subgraph Kontainer app
            N --> F[PHP-FPM<br/>Laravel]
            SC[schedule:work]
        end
        F --> DB[(MySQL 8<br/>volume mysql)]
        SC --> DB
    end
    GH[GitHub Pages] -.->|demo statis| U
```
