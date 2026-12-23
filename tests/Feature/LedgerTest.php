<?php

use App\Models\JournalEntry;
use App\Services\LedgerService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->manager = manager();
    $this->lines = [['account_id' => acc('1120'), 'debit' => 5_000_000], ['account_id' => acc('3110'), 'credit' => 5_000_000]];
});

it('manajer memposting jurnal umum yang seimbang', function () {
    $this->actingAs($this->manager)->post('/journals', ['date' => '2026-12-14', 'description' => 'Setoran modal', 'lines' => $this->lines])->assertSessionHasNoErrors();

    expect(JournalEntry::sole()->number)->toBe('JRN-202612-0001')->and(balanceOf('1120'))->toBe(5_000_000)->and(balanceOf('3110'))->toBe(5_000_000);
});

it('menolak jurnal tidak seimbang dan tidak menyimpan apa pun', function () {
    $this->lines[1]['credit'] = 4_999_999;

    $this->actingAs($this->manager)->post('/journals', ['date' => '2026-12-14', 'description' => 'Salah ketik', 'lines' => $this->lines])->assertSessionHasErrors('lines');
    expect(JournalEntry::count())->toBe(0);
});

it('menolak baris yang berisi debit dan kredit sekaligus', function () {
    $this->lines[0]['credit'] = 1;
    expect(fn () => app(LedgerService::class)->post('2026-12-14', 'Tidak sah', $this->lines, $this->manager))->toThrow(ValidationException::class);
});

it('database ikut menolak baris jurnal yang tidak sah (CHECK constraint)', function () {
    $entry = app(LedgerService::class)->post('2026-12-14', 'Modal', $this->lines, $this->manager);

    expect(fn () => DB::table('journal_lines')->insert(['journal_entry_id' => $entry->id, 'account_id' => acc('1120'), 'debit' => 10, 'credit' => 10]))->toThrow(QueryException::class);
});

it('akun piutang tidak bisa diisi lewat jurnal umum', function () {
    $this->lines[0]['account_id'] = acc('1210');
    $this->actingAs($this->manager)->post('/journals', ['date' => '2026-12-14', 'description' => 'Ubah piutang', 'lines' => $this->lines])->assertSessionHasErrors('lines.0.account_id');
});

it('jurnal tidak bisa diubah atau dihapus', function () {
    $entry = app(LedgerService::class)->post('2026-12-14', 'Modal', $this->lines, $this->manager);

    expect(fn () => $entry->update(['description' => 'diubah']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => $entry->lines()->first()->update(['debit' => 1]))->toThrow(LogicException::class);
});

it('jurnal pembalik mengembalikan saldo ke nol dan hanya bisa dibuat sekali', function () {
    $entry = app(LedgerService::class)->post('2026-12-01', 'Modal', $this->lines, $this->manager);

    $this->actingAs($this->manager)->post("/journals/{$entry->id}/reverse", ['reason' => 'Dobel catat'])->assertSessionHasNoErrors();
    $reversal = JournalEntry::query()->where('reversal_of_id', $entry->id)->sole();
    expect(balanceOf('1120'))->toBe(0)->and($reversal->date->toDateString())->toBe('2026-12-14');

    $this->actingAs($this->manager)->post("/journals/{$entry->id}/reverse", ['reason' => 'Coba lagi'])->assertSessionHasErrors('reason');
    $this->actingAs($this->manager)->post("/journals/{$reversal->id}/reverse", ['reason' => 'Balik lagi'])->assertSessionHasErrors('reason');
});

it('jurnal otomatis tidak bisa dibalik langsung, harus lewat dokumennya', function () {
    issuedInvoice();
    $this->actingAs($this->manager)->post('/journals/'.JournalEntry::sole()->id.'/reverse', ['reason' => 'Lewat belakang'])->assertSessionHasErrors('reason');
});

it('nomor jurnal mengikuti bulan tanggal jurnal, bukan bulan input', function () {
    expect(app(LedgerService::class)->post('2026-11-30', 'Akhir November', $this->lines, $this->manager)->number)->toBe('JRN-202611-0001')
        ->and(app(LedgerService::class)->post('2026-12-01', 'Awal Desember', $this->lines, $this->manager)->number)->toBe('JRN-202612-0001');
});
