<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Notifications\KosAuditNotification;
use Throwable;

/** Pengirim notifikasi yang aman: kegagalan notifikasi tidak menggagalkan proses utama. */
final class Notify
{
    public static function user(?int $userId, string $title, string $body, string $url, string $icon = 'notifications', string $tone = 'brand', string $event = 'umum'): void
    {
        if ($userId === null) {
            return;
        }
        try {
            $user = User::query()->find($userId);
            $user?->notify(new KosAuditNotification($title, $body, $url, $icon, $tone, $event));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
