<?php

use Illuminate\Support\Facades\Schedule;

// Jalankan scheduler di server: * * * * * php artisan schedule:run
Schedule::command('invoices:remind-overdue')->weekdays()->dailyAt('07:30');
Schedule::command('ledger:check')->dailyAt('01:00');
