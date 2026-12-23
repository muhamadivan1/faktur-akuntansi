<?php

namespace App\Enums;

/**
 * Status faktur:
 *
 *   draft ──terbitkan──> issued ──bayar sebagian──> partial ──lunas──> paid
 *     │(boleh dihapus)      └──batalkan (hanya bila belum ada pembayaran)──> void
 *
 * "Jatuh tempo" bukan status tersimpan, melainkan dihitung dari due_date,
 * sehingga tidak perlu proses harian yang mengubah data.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Partial = 'partial';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Issued => 'Terbit',
            self::Partial => 'Dibayar Sebagian',
            self::Paid => 'Lunas',
            self::Void => 'Batal',
        };
    }

    /** Masih ada sisa tagihan yang bisa dibayar. */
    public function isOutstanding(): bool
    {
        return $this === self::Issued || $this === self::Partial;
    }

    /** Status terbit yang tepat untuk jumlah yang sudah dibayar. */
    public static function fromPayment(int $total, int $paid): self
    {
        return match (true) {
            $paid <= 0 => self::Issued,
            $paid < $total => self::Partial,
            default => self::Paid,
        };
    }
}
