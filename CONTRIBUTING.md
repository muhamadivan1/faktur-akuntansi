# Panduan Kontribusi

## Alur kerja

1. Buat branch dari `main`: `git switch -c feat/nama-fitur`.
2. Tulis tes lebih dulu untuk perilaku baru atau bug yang diperbaiki.
3. Jalankan pemeriksaan lokal sebelum commit:

    ```bash
    vendor/bin/pint && npm run format && npm run lint && npm run typecheck
    vendor/bin/pest && npm test
    ```

4. Buka pull request ke `main` memakai template yang tersedia. CI harus hijau sebelum merge.

## Pesan commit

Memakai [Conventional Commits](https://www.conventionalcommits.org/id/v1.0.0/):

| Awalan      | Untuk                                  |
| ----------- | -------------------------------------- |
| `feat:`     | Fitur baru                             |
| `fix:`      | Perbaikan bug                          |
| `test:`     | Menambah atau memperbaiki tes          |
| `docs:`     | Dokumentasi                            |
| `refactor:` | Perubahan kode tanpa mengubah perilaku |
| `chore:`    | Konfigurasi, dependensi, tooling       |
| `ci:`       | Workflow GitHub Actions                |
| `build:`    | Docker, proses build                   |

Contoh: `feat(invoice): kirim pengingat sebelum jatuh tempo`.

## Konvensi kode

- Logika bisnis di `app/Services`, controller tetap tipis. Jurnal hanya boleh dibuat lewat `LedgerService`.
- Validasi di Form Request dengan pesan Bahasa Indonesia (`lang/id`).
- Komponen Vue memakai `<script setup lang="ts">`, URL dibuat dengan `route()` dari Ziggy.
- Komentar kode ditulis dalam Bahasa Indonesia dan menjelaskan _alasan_, bukan mengulang kode.
- Bila mengubah aturan pembukuan atau rumus total, ubah juga versi TypeScript di `resources/js/demo/domain.ts` / `resources/js/lib/invoice.ts` beserta tesnya.
- Bila mengubah rute atau data contoh, perbarui juga mode demo (lihat `docs/DEPLOYMENT.md`).
