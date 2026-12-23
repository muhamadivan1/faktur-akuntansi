<?php

namespace App\Providers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Tangkap N+1 query & atribut yang tidak ada saat development dan tes
        Model::shouldBeStrict(! app()->isProduction());

        // Nama pendek di kolom *_type (sumber jurnal, penerima notifikasi), bukan nama class PHP lengkap
        Relation::enforceMorphMap(['user' => User::class, 'invoice' => Invoice::class, 'payment' => Payment::class, 'expense' => Expense::class]);

    }
}
