<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Skema akuntansi double-entry.
 *
 * Catatan desain:
 *  - Semua uang disimpan sebagai BIGINT rupiah utuh, jadi debit = kredit bisa dicek dengan "===".
 *  - Saldo akun TIDAK disimpan; selalu dihitung dari journal_lines (satu sumber kebenaran).
 *  - journal_entries & journal_lines tidak pernah diubah/dihapus. Koreksi = jurnal pembalik.
 *  - Nomor faktur baru diberikan saat faktur terbit, sehingga draf yang dihapus tidak membuat nomor bolong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->string('type', 12)->index();                  // asset, liability, equity, revenue, expense
            $table->boolean('is_cash')->default(false);           // akun kas/bank: bisa dipilih untuk pembayaran
            $table->string('system_key', 30)->nullable()->unique(); // receivable, tax_payable, ...: dipakai jurnal otomatis
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Satu baris per bulan. closed_at terisi = buku bulan itu terkunci
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7)->unique();                  // "2026-12"
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // JRN-202612-0001
            $table->date('date')->index();
            $table->string('description', 200);
            $table->nullableMorphs('source');                     // invoice, payment, expense; null = jurnal umum
            // UNIQUE: satu jurnal hanya bisa dibalik satu kali
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained();
            $table->foreignId('account_id')->constrained();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 200)->nullable();
        });
        // Pengaman terakhir di database: satu baris harus tepat salah satu, debit ATAU kredit
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_debit_xor_credit CHECK ((debit = 0) <> (credit = 0))');

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('email', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('tax_number', 30)->nullable();         // NPWP perusahaan
            $table->unsignedSmallInteger('payment_terms')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();   // INV-202612-0001, null selama draf
            $table->foreignId('customer_id')->constrained();
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 10)->default('draft');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);        // 0 = tidak kena PPN
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0); // cache dari payment_allocations, dicek ledger:check
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();
            $table->index(['status', 'due_date']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained();        // akun pendapatan
            $table->string('description', 200);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('line_total');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // RCV-202612-0001
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('account_id')->constrained();        // kas/bank penerima
            $table->date('date');
            $table->unsignedBigInteger('amount');
            $table->string('reference', 80)->nullable();          // no. bukti transfer
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();
        });

        // Satu pembayaran bisa melunasi beberapa faktur, satu faktur bisa dicicil
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->foreignId('invoice_id')->constrained();
            $table->unsignedBigInteger('amount');
            $table->unique(['payment_id', 'invoice_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // EXP-202612-0001
            $table->date('date');
            $table->string('vendor', 120);
            $table->string('description', 200);
            $table->foreignId('account_id')->constrained();        // akun beban
            $table->foreignId('cash_account_id')->constrained('accounts');
            $table->unsignedBigInteger('amount');
            $table->string('status', 12)->default('submitted')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'payment_allocations', 'payments', 'invoice_items', 'invoices', 'customers', 'journal_lines', 'journal_entries', 'fiscal_periods', 'accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
