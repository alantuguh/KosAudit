<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\DepositAuditService;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Menjalankan pengecekan batas waktu respons deposit secara ringan saat halaman dibuka
 * (maksimal sekali per 30 detik), sehingga pengingat & persetujuan otomatis tetap berjalan
 * walaupun scheduler/cron belum diaktifkan di server.
 */
final class DepositDeadlines
{
    public static function sweepIfDue(): void
    {
        try {
            if (Cache::add('kosaudit:deposit-sweep', 1, 30)) {
                app(DepositAuditService::class)->sweepDeadlines();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
