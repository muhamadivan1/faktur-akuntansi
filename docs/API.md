# Daftar Rute

Aplikasi memakai Inertia, jadi rute berikut mengembalikan halaman (GET) atau redirect dengan pesan flash (POST/PUT/DELETE), bukan JSON publik. Kesalahan aturan bisnis dikembalikan sebagai error validasi pada kolom terkait.

**S** = Staf Keuangan, **M** = Manajer Keuangan.

| Method | URL                             | Nama                     | Peran | Keterangan                                                 |
| ------ | ------------------------------- | ------------------------ | ----- | ---------------------------------------------------------- |
| GET    | `/login`                        | `login`                  | Tamu  | Halaman masuk                                              |
| POST   | `/login`                        | `login.store`            | Tamu  | Masuk, dibatasi 5 kali gagal per email + IP                |
| POST   | `/logout`                       | `logout`                 | S M   | Keluar                                                     |
| GET    | `/`                             | `dashboard`              | S M   | Ringkasan kas, piutang, laba, antrean persetujuan          |
| GET    | `/customers`                    | `customers.index`        | S M   | Daftar pelanggan + sisa tagihan (`q`)                      |
| POST   | `/customers`                    | `customers.store`        | S M   | Tambah pelanggan                                           |
| GET    | `/customers/{customer}`         | `customers.show`         | S M   | Riwayat faktur dan pembayaran                              |
| PUT    | `/customers/{customer}`         | `customers.update`       | S M   | Ubah pelanggan                                             |
| GET    | `/invoices`                     | `invoices.index`         | S M   | Daftar faktur (`status`, termasuk `overdue`, dan `q`)      |
| GET    | `/invoices/create`              | `invoices.create`        | S M   | Form baru (`customer` untuk mengisi awal)                  |
| POST   | `/invoices`                     | `invoices.store`         | S M   | Simpan draf, `and_issue=true` langsung terbit              |
| GET    | `/invoices/{invoice}`           | `invoices.show`          | S M   | Detail, pembayaran, dan jurnal                             |
| GET    | `/invoices/{invoice}/edit`      | `invoices.edit`          | S M   | Hanya draf                                                 |
| PUT    | `/invoices/{invoice}`           | `invoices.update`        | S M   | Hanya draf                                                 |
| DELETE | `/invoices/{invoice}`           | `invoices.destroy`       | S M   | Hanya draf                                                 |
| POST   | `/invoices/{invoice}/issue`     | `invoices.issue`         | S M   | Terbitkan dan jurnal                                       |
| POST   | `/invoices/{invoice}/duplicate` | `invoices.duplicate`     | S M   | Draf baru dengan isi sama                                  |
| GET    | `/invoices/{invoice}/print`     | `invoices.print`         | S M   | Versi cetak A4                                             |
| POST   | `/invoices/{invoice}/void`      | `invoices.void`          | M     | Batalkan, wajib `reason`                                   |
| GET    | `/payments`                     | `payments.index`         | S M   | Daftar pembayaran (`q`)                                    |
| GET    | `/payments/create`              | `payments.create`        | S M   | Form (`invoice` atau `customer` untuk mengisi awal)        |
| POST   | `/payments`                     | `payments.store`         | S M   | `allocations[]` berisi `invoice_id` dan `amount`           |
| GET    | `/payments/{payment}`           | `payments.show`          | S M   | Detail alokasi dan jurnal                                  |
| POST   | `/payments/{payment}/void`      | `payments.void`          | M     | Batalkan, wajib `reason`                                   |
| GET    | `/expenses`                     | `expenses.index`         | S M   | Daftar pengeluaran (`status`, `q`)                         |
| POST   | `/expenses`                     | `expenses.store`         | S M   | Ajukan                                                     |
| POST   | `/expenses/{expense}/approve`   | `expenses.approve`       | M     | Setujui dan jurnal (bukan pengaju)                         |
| POST   | `/expenses/{expense}/reject`    | `expenses.reject`        | M     | Tolak, wajib `note` (bukan pengaju)                        |
| GET    | `/journals`                     | `journals.index`         | S M   | Daftar jurnal (`q`, `source`)                              |
| GET    | `/journals/create`              | `journals.create`        | M     | Form jurnal umum                                           |
| POST   | `/journals`                     | `journals.store`         | M     | Posting jurnal umum                                        |
| GET    | `/journals/{journal}`           | `journals.show`          | S M   | Baris jurnal                                               |
| POST   | `/journals/{journal}/reverse`   | `journals.reverse`       | M     | Balik jurnal umum, wajib `reason`                          |
| GET    | `/accounts`                     | `accounts.index`         | S M   | Bagan akun dan saldo                                       |
| POST   | `/accounts`                     | `accounts.store`         | M     | Tambah akun                                                |
| PUT    | `/accounts/{account}`           | `accounts.update`        | M     | Ubah akun                                                  |
| GET    | `/accounts/{account}/ledger`    | `accounts.ledger`        | S M   | Buku besar (`from`, `to`)                                  |
| GET    | `/reports`                      | `reports.index`          | S M   | `tab`: `income`, `balance`, `trial`, `aging`; `from`, `to` |
| GET    | `/reports/journals.csv`         | `reports.journals`       | S M   | Ekspor baris jurnal                                        |
| GET    | `/periods`                      | `periods.index`          | M     | Daftar bulan dan daftar periksa                            |
| POST   | `/periods/close`                | `periods.close`          | M     | Tutup `period` (`2026-11`)                                 |
| POST   | `/periods/reopen`               | `periods.reopen`         | M     | Buka kembali bulan tertutup terakhir                       |
| GET    | `/notifications`                | `notifications.index`    | S M   | Notifikasi pengguna                                        |
| GET    | `/notifications/{id}`           | `notifications.open`     | S M   | Tandai dibaca lalu buka dokumen                            |
| POST   | `/notifications/read-all`       | `notifications.read-all` | S M   | Tandai semua dibaca                                        |
| GET    | `/profile`                      | `profile.edit`           | S M   | Profil                                                     |
| PUT    | `/profile/password`             | `profile.password`       | S M   | Ganti password                                             |
| GET    | `/admin/users`                  | `admin.users.index`      | M     | Daftar pengguna                                            |
| POST   | `/admin/users`                  | `admin.users.store`      | M     | Tambah pengguna                                            |
| PUT    | `/admin/users/{user}`           | `admin.users.update`     | M     | Ubah pengguna                                              |

Daftar terbaru selalu bisa dilihat dengan `php artisan route:list --except-vendor`.
