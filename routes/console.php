<?php

use App\Services\DepositAuditService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('kosaudit:deposit-deadlines', function (DepositAuditService $service) {
    $result = $service->sweepDeadlines();
    $this->info("Pengingat terkirim: {$result['reminded']} • Disetujui otomatis: {$result['auto_approved']}");
})->purpose('Kirim pengingat respons deposit dan setujui otomatis kasus yang melewati batas waktu');

// Jalankan dengan: php artisan schedule:work (lokal) atau cron "* * * * * php artisan schedule:run".
Schedule::command('kosaudit:deposit-deadlines')->everyFifteenMinutes()->withoutOverlapping();
