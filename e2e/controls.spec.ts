import { expect, test } from '@playwright/test';
import { login, logout } from './helpers';

test('pengeluaran: pengaju tidak bisa menyetujui sendiri, manajer lain bisa', async ({ page }) => {
    await login(page, 'manager@akuntansi.test');
    await page.getByRole('link', { name: 'Pengeluaran', exact: true }).click();
    await page.getByRole('button', { name: 'Ajukan pengeluaran' }).click();
    await page.getByLabel('Keperluan').fill('Servis AC E2E');
    await page.getByLabel('Dibayarkan kepada').fill('Teknisi Contoh');
    await page.getByLabel('Jumlah (Rp)').fill('350000');
    await page.getByLabel('Akun beban').selectOption({ label: 'Beban Perlengkapan Kantor' });
    await page.getByRole('button', { name: 'Ajukan', exact: true }).click();
    await expect(page.getByText(/EXP-\d{6}-\d{4} diajukan/)).toBeVisible();
    const row = page.locator('tr', { hasText: 'Servis AC E2E' });
    await expect(row.locator('[data-status="submitted"]')).toBeVisible();
    await expect(row.getByRole('button', { name: 'Setujui' })).toHaveCount(0);
    await logout(page);

    await login(page, 'hendra@akuntansi.test');
    await page.goto('/expenses?status=submitted');
    await row.getByRole('button', { name: 'Setujui' }).click();
    await expect(page.getByText('disetujui dan dijurnal.')).toBeVisible();
});

test('jurnal umum hanya bisa diposting bila seimbang, lalu bisa dibalik', async ({ page }) => {
    await login(page, 'manager@akuntansi.test');
    await page.goto('/journals/create');
    await page.getByLabel('Keterangan').fill('Pindah dana E2E');
    await page.getByLabel('Akun baris 1').selectOption({ label: '1110 · Kas Kecil' });
    await page.getByLabel('Debit baris 1').fill('1000000');
    await page.getByLabel('Akun baris 2').selectOption({ label: '1120 · Bank Operasional' });
    await page.getByLabel('Kredit baris 2').fill('900000');
    await expect(page.getByTestId('balance-state')).toContainText('Selisih Rp 100.000');
    await expect(page.getByRole('button', { name: 'Posting jurnal' })).toBeDisabled();
    await page.getByLabel('Kredit baris 2').fill('1000000');
    await page.getByRole('button', { name: 'Posting jurnal' }).click();
    await expect(page.getByText(/Jurnal JRN-\d{6}-\d{4} diposting/)).toBeVisible();

    await page.getByRole('button', { name: 'Balik jurnal' }).click();
    await page.getByLabel('Alasan').fill('Salah rekening');
    await page.getByRole('button', { name: 'Buat jurnal pembalik' }).click();
    await expect(page.getByText('Jurnal pembalik untuk')).toBeVisible();
});

test('tutup buku menolak transaksi bulan itu dan bisa dibuka kembali', async ({ page }) => {
    await login(page, 'manager@akuntansi.test');
    await page.getByRole('link', { name: 'Tutup Buku' }).click();
    const row = page.locator('[data-period]', { has: page.getByRole('button', { name: 'Tutup buku' }) }).first();
    const period = (await row.getAttribute('data-period'))!;
    const target = page.locator(`[data-period="${period}"]`);
    await target.getByRole('button', { name: 'Tutup buku' }).click();
    await target.getByRole('button', { name: 'Ya, tutup buku' }).click();
    await expect(page.getByText(`Buku ${period} ditutup.`)).toBeVisible();

    await page.goto('/expenses');
    await page.getByRole('button', { name: 'Ajukan pengeluaran' }).click();
    await page.getByLabel('Keperluan').fill('Terlambat dicatat');
    await page.getByLabel('Dibayarkan kepada').fill('Toko');
    await page.getByLabel('Jumlah (Rp)').fill('10000');
    await page.getByLabel('Akun beban').selectOption({ label: 'Beban Perlengkapan Kantor' });
    await page.getByLabel('Tanggal').fill(`${period}-15`);
    await page.getByRole('button', { name: 'Ajukan', exact: true }).click();
    await expect(page.getByText('sudah ditutup')).toBeVisible();

    await page.goto('/periods');
    await target.getByRole('button', { name: 'Buka kembali' }).click();
    await target.getByRole('button', { name: 'Ya, buka kembali' }).click();
    await expect(page.getByText(`Buku ${period} dibuka kembali.`)).toBeVisible();
});

test('staf tidak melihat menu manajer dan ditolak membuka tutup buku', async ({ page }) => {
    await login(page, 'staf@akuntansi.test');
    const nav = page.getByRole('navigation', { name: 'Navigasi utama' });
    await expect(nav.getByRole('link', { name: 'Laporan' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Tutup Buku' })).toHaveCount(0);
    expect((await page.goto('/periods'))?.status()).toBe(403);
});
