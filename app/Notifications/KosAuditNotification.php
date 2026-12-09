<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi dalam aplikasi (disimpan di tabel notifications).
 * Satu kelas generik agar setiap peristiwa cukup mengirim judul, isi, dan tautan.
 */
final class KosAuditNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $icon = 'notifications',
        public readonly string $tone = 'brand',
        public readonly string $event = 'umum',
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'icon' => $this->icon,
            'tone' => $this->tone,
            'event' => $this->event,
        ];
    }
}
