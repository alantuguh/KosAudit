<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pengaturan properti yang dapat diubah Owner dari halaman Pengaturan.
 * Disimpan sebagai pasangan key-value; nilai bawaan dipakai bila belum diatur.
 */
final class AppSettings
{
    public const DEFAULT_DEPOSIT_POLICY = <<<'TXT'
1. Deposit dikembalikan setelah Check-out final dan audit kondisi kamar selesai.
2. Potongan hanya untuk kerusakan atau kehilangan yang dibuktikan dengan foto Check-in dan Check-out.
3. Setiap potongan disertai nominal, alasan, dan estimasi biaya perbaikan/penggantian.
4. Total potongan tidak pernah melebihi nominal deposit; sisa deposit tidak pernah negatif.
5. Penghuni dapat menyetujui atau mengajukan keberatan atas rincian deposit sebelum batas waktu respons.
6. Pengembalian dicatat bersama bukti transfer ke rekening yang didaftarkan Penghuni.
TXT;

    public const DEFAULT_WEAR_POLICY = <<<'TXT'
Keausan wajar akibat pemakaian normal TIDAK dipotong dari deposit, misalnya: cat sedikit pudar, lecet halus pada lantai atau furnitur, kain gorden memudar, dan penurunan fungsi karena usia barang.
Potongan hanya untuk kerusakan di luar pemakaian normal (pecah, patah, sobek, noda permanen, terbakar) atau barang yang dikonfirmasi hilang.
TXT;

    private const DEFAULTS = [
        'tenant_response_days' => '3',
        'reminder_hours_before' => '24',
        'auto_approve_on_timeout' => '1',
        'deposit_policy' => self::DEFAULT_DEPOSIT_POLICY,
        'wear_policy' => self::DEFAULT_WEAR_POLICY,
    ];

    /** @var array<string, string|null>|null */
    private ?array $cache = null;

    /** @return array<string, string|null> */
    public function all(): array
    {
        if ($this->cache === null) {
            $stored = [];
            try {
                if (Schema::hasTable('app_settings')) {
                    $stored = DB::table('app_settings')->pluck('value', 'key')->all();
                }
            } catch (Throwable) {
                $stored = [];
            }
            $this->cache = array_merge(self::DEFAULTS, $stored);
        }

        return $this->cache;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param array<string, string|int|bool|null> $values */
    public function put(array $values): void
    {
        $now = now();
        foreach ($values as $key => $value) {
            $value = is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value);
            DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => $now, 'created_at' => $now]);
        }
        $this->cache = null;
    }

    public function responseDays(): int
    {
        return max(1, min(30, (int) $this->get('tenant_response_days', '3')));
    }

    public function reminderHours(): int
    {
        return max(1, min(240, (int) $this->get('reminder_hours_before', '24')));
    }

    public function autoApprove(): bool
    {
        return $this->get('auto_approve_on_timeout', '1') === '1';
    }

    public function depositPolicy(): string
    {
        return trim((string) $this->get('deposit_policy')) ?: self::DEFAULT_DEPOSIT_POLICY;
    }

    public function wearPolicy(): string
    {
        return trim((string) $this->get('wear_policy')) ?: self::DEFAULT_WEAR_POLICY;
    }

    /** Teks kebijakan lengkap yang disalin ke kontrak saat dibuat. */
    public function contractPolicy(): string
    {
        $days = $this->responseDays();
        $timeout = $this->autoApprove()
            ? "Jika Penghuni tidak merespons dalam {$days} hari sejak rincian deposit diterbitkan, rincian dianggap disetujui."
            : "Jika Penghuni tidak merespons dalam {$days} hari, Pengelola akan menghubungi Penghuni sebelum melanjutkan proses.";

        return "KEBIJAKAN DEPOSIT\n" . $this->depositPolicy()
            . "\n\nBATAS WAKTU RESPONS\n" . $timeout
            . "\n\nKEAUSAN WAJAR\n" . $this->wearPolicy();
    }
}
