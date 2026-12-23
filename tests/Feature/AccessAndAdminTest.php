<?php

use App\Enums\Role;
use App\Models\Account;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('menjaga hak akses staf keuangan', function (string $method, string $url, bool $allowed) {
    $response = $this->actingAs(staff())->{$method}($url);
    $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();
})->with([
    'tidak bisa membuka form jurnal umum' => ['get', '/journals/create', false],
    'tidak bisa memposting jurnal umum' => ['post', '/journals', false],
    'tidak bisa membuka tutup buku' => ['get', '/periods', false],
    'tidak bisa menutup buku' => ['post', '/periods/close', false],
    'tidak bisa menambah akun' => ['post', '/accounts', false],
    'tidak bisa kelola pengguna' => ['get', '/admin/users', false],
    'bisa melihat jurnal' => ['get', '/journals', true],
    'bisa melihat laporan' => ['get', '/reports', true],
    'bisa membuat faktur' => ['get', '/invoices/create', true],
    'bisa mencatat pembayaran' => ['get', '/payments/create', true],
]);

it('tamu diarahkan ke login', fn (string $url) => $this->get($url)->assertRedirect('/login'))->with(['/', '/invoices', '/journals', '/reports/journals.csv']);

it('manajer menambah pengguna dan tidak bisa menurunkan perannya sendiri', function () {
    $manager = manager();
    $this->actingAs($manager)->post('/admin/users', ['name' => 'Staf Baru', 'email' => 'baru@contoh.test', 'role' => 'finance', 'password' => 'Rahasia123', 'is_active' => true])->assertSessionHasNoErrors();
    expect(User::where('email', 'baru@contoh.test')->sole()->role)->toBe(Role::Finance);

    $this->actingAs($manager)->put("/admin/users/{$manager->id}", ['name' => 'Saya', 'email' => $manager->email, 'role' => 'finance', 'is_active' => true])->assertSessionHasErrors('role');
});

it('jenis akun yang sudah dipakai dan akun sistem dilindungi', function () {
    issuedInvoice();
    $manager = manager();
    $put = fn (string $code, array $data) => $this->actingAs($manager)->put('/accounts/'.acc($code), $data);

    $put('4120', ['code' => '4120', 'name' => 'Jasa', 'type' => 'expense'])->assertSessionHasErrors('type');
    $put('1210', ['code' => '1210', 'name' => 'Piutang', 'type' => 'asset', 'is_active' => false])->assertSessionHasErrors('type');
    $put('4120', ['code' => '4120', 'name' => 'Pendapatan Proyek', 'type' => 'revenue', 'is_active' => true])->assertSessionHasNoErrors();
    expect(Account::where('code', '4120')->sole()->name)->toBe('Pendapatan Proyek');
});

it('akun baru: kode 4 angka, unik, dan kas/bank harus aset', function () {
    $post = fn (array $data) => $this->actingAs(manager())->post('/accounts', ['name' => 'Akun Baru', 'type' => 'expense', ...$data]);
    $post(['code' => '51'])->assertSessionHasErrors('code');
    $post(['code' => '5110'])->assertSessionHasErrors('code');
    $post(['code' => '5190', 'is_cash' => true])->assertSessionHasErrors('is_cash');
    $post(['code' => '5190'])->assertSessionHasNoErrors();
});

it('nama pelanggan tidak boleh dobel dan halaman detail merangkum tagihan', function () {
    $customer = Customer::factory()->create(['name' => 'PT Contoh']);
    $invoice = issuedInvoice($customer);
    payInvoice($invoice, 1_100_000);

    $this->actingAs(staff())->post('/customers', ['name' => 'PT Contoh', 'payment_terms' => 30])->assertSessionHasErrors('name');
    $this->actingAs(staff())->get("/customers/{$customer->id}")->assertInertia(fn ($page) => $page->where('outstanding', 10_000_000)->where('overdue', 0)->has('payments', 1));
});

it('pengingat jatuh tempo mengirim satu notifikasi ringkas per pengguna', function () {
    issuedInvoice(extra: ['issue_date' => '2026-11-01', 'due_date' => '2026-12-01']);
    issuedInvoice(extra: ['issue_date' => '2026-11-01', 'due_date' => '2026-12-02']);
    $user = staff();

    $this->artisan('invoices:remind-overdue')->assertSuccessful();
    expect($user->notifications)->toHaveCount(1)->and($user->notifications->first()->data['message'])->toContain('2 faktur');
});

it('ledger:check melaporkan data yang dirusak dari luar aplikasi', function () {
    $invoice = issuedInvoice();
    $this->artisan('ledger:check')->assertSuccessful();

    DB::table('invoices')->where('id', $invoice->id)->update(['paid_amount' => 5]);
    $this->artisan('ledger:check')->expectsOutputToContain('berbeda dengan alokasi')->assertFailed();
    DB::table('invoices')->where('id', $invoice->id)->update(['paid_amount' => 0]); // pulihkan untuk pemeriksaan afterEach
});
