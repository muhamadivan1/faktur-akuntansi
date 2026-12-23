# Proses Bisnis (BPMN)

File BPMN 2.0 yang bisa dibuka di [bpmn.io](https://demo.bpmn.io) atau Camunda Modeler: [`faktur-sampai-tutup-buku-to-be.bpmn`](bpmn/faktur-sampai-tutup-buku-to-be.bpmn).

![BPMN to-be](bpmn/faktur-sampai-tutup-buku-to-be.png)

## 1. As-is (sebelum ada aplikasi)

```mermaid
flowchart LR
    subgraph Staf
        A[Buat faktur di Word] --> B[Kirim lewat email]
        B --> C[Catat di Excel piutang]
        D[Cek mutasi rekening] --> E[Tandai lunas di Excel]
        E --> F[Ketik ulang ke Excel jurnal]
    end
    subgraph Pelanggan
        G[Transfer]
    end
    subgraph Manajer
        H[Minta laporan akhir bulan] --> I{Piutang cocok<br/>dengan jurnal?}
        I -- Tidak --> J[Telusuri satu per satu]
    end
    B --> G --> D
    F --> H
    J --> F
```

**Titik masalah:** angka diketik tiga kali, faktur jatuh tempo tidak terlihat, pencocokan akhir bulan memakan waktu, dan file bulan lalu masih bisa diubah.

## 2. To-be (dengan aplikasi)

| Langkah | Pelaku    | Aktivitas                                                    | Otomatis oleh sistem                                |
| ------- | --------- | ------------------------------------------------------------ | --------------------------------------------------- |
| 1       | Staf      | Menyusun dan menerbitkan faktur                              | Nomor, PPN, jurnal piutang dan pendapatan           |
| 2       | Sistem    | Bila lewat jatuh tempo, mengirim pengingat setiap hari kerja | Notifikasi ringkas, lalu staf menagih               |
| 3       | Pelanggan | Membayar lewat transfer                                      |                                                     |
| 4       | Staf      | Mencatat pembayaran                                          | Pembagian ke faktur, status, jurnal kas dan piutang |
| 5       | Manajer   | Memeriksa daftar periksa akhir bulan, menutup buku           | Draf dan pengajuan yang menggantung ditampilkan     |
| 6       | Sistem    | Mengunci bulan dan menyajikan laporan                        | Laba rugi, neraca, umur piutang                     |

## 3. Perbandingan

| Aspek                      | As-is                        | To-be                                   |
| -------------------------- | ---------------------------- | --------------------------------------- |
| Pengetikan angka yang sama | 3 kali (Word, Excel, jurnal) | 1 kali                                  |
| Pencocokan piutang         | Manual di akhir bulan        | Selalu cocok, diperiksa `ledger:check`  |
| Laporan bulan lalu         | Bisa berubah                 | Terkunci setelah tutup buku             |
| Pengeluaran                | Dibayar dulu                 | Disetujui dulu, oleh orang yang berbeda |
