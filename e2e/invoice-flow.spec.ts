import { expect, test } from '@playwright/test';
import { login, logout } from './helpers';

/**
 * Alur utama end-to-end: staf menerbitkan faktur → mencatat pembayaran bertahap → lunas →
 * manajer membatalkan pembayaran terakhir → neraca tetap seimbang.
 */
test('faktur sampai lunas, lalu pembayaran dibatalkan manajer', async ({ page }) => {
    await login(page, 'staf@akuntansi.test');
    // Pelanggan baru, supaya tes tidak bergantung pada tagihan dari data contoh
    await page.getByRole('link', { name: 'Pelanggan', exact: true }).click();
    await page.getByRole('button', { name: 'Pelanggan baru' }).click();
    await page.getByLabel('Nama perusahaan').fill('PT Uji E2E');
    await page.getByLabel('Termin (hari)').fill('21');
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByText('Pelanggan ditambahkan.')).toBeVisible();

    await page.getByRole('link', { name: 'Faktur Baru' }).click();
    await page.getByLabel('Pelanggan', { exact: true }).selectOption({ label: 'PT Uji E2E' });
    await expect(page.getByText('Termin 21 hari')).toBeVisible();
    await page.getByLabel('Uraian baris 1').fill('Pendampingan E2E');
    await page.getByLabel('Akun baris 1').selectOption({ label: 'Pendapatan Jasa Implementasi' });
    await page.getByLabel('Jumlah baris 1').fill('2');
    await page.getByLabel('Harga baris 1').fill('2500000');
    await expect(page.getByTestId('grand-total')).toHaveText('Rp 5.550.000');
    await page.getByRole('button', { name: 'Simpan & terbitkan' }).click();
    await expect(page.getByText(/Faktur INV-\d{6}-\d{4} terbit/)).toBeVisible();
    await expect(page.getByTestId('outstanding')).toHaveText('Rp 5.550.000');
    const invoiceUrl = page.url();

    // Bayar sebagian lewat pembagian otomatis (satu-satunya tagihan pelanggan ini)
    await page.getByRole('link', { name: 'Catat pembayaran' }).click();
    await page.getByLabel('Jumlah transfer (opsional)').fill('2000000');
    await expect(page.getByTestId('payment-total')).toHaveText('Rp 2.000.000');
    await page.getByRole('button', { name: 'Simpan pembayaran' }).click();
    await expect(page.getByText(/Pembayaran RCV-\d{6}-\d{4} dicatat/)).toBeVisible();

    // Lunasi sisanya
    await page.goto(invoiceUrl);
    await expect(page.getByTestId('outstanding')).toHaveText('Rp 3.550.000');
    await page.getByRole('link', { name: 'Catat pembayaran' }).click();
    await expect(page.getByTestId('payment-total')).toHaveText('Rp 3.550.000');
    await page.getByRole('button', { name: 'Simpan pembayaran' }).click();
    await expect(page.getByText(/dicatat\./)).toBeVisible();
    const paymentUrl = page.url();
    await expect(page.getByRole('button', { name: 'Batalkan' })).toHaveCount(0); // staf tidak boleh membatalkan
    await page.goto(invoiceUrl);
    await expect(page.locator('[data-status="paid"]')).toBeVisible();
    await logout(page);

    // Manajer membatalkan pembayaran kedua
    await login(page, 'manager@akuntansi.test');
    await page.goto(paymentUrl);
    await page.getByRole('button', { name: 'Batalkan' }).click();
    await page.getByLabel('Alasan').fill('Transfer ditolak bank');
    await page.getByRole('button', { name: 'Batalkan pembayaran' }).click();
    await expect(page.getByText('sisa tagihan faktur dikembalikan', { exact: false }).last()).toBeVisible();
    await page.goto(invoiceUrl);
    await expect(page.getByTestId('outstanding')).toHaveText('Rp 3.550.000');

    await page.goto('/reports?tab=balance');
    await expect(page.getByTestId('balanced')).toContainText('Seimbang');
});
