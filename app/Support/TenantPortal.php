<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Turunan tampilan portal penghuni (web & mobile) dari FinalUiReadModel::tenantSnapshot(). */
final class TenantPortal
{
    /** Label & ikon stepper deposit penghuni (sama di web, mobile, dan detail). */
    public const STEPS = ['Audit selesai', 'Persetujuan', 'Ditransfer', 'Dana diterima'];
    public const STEP_ICONS = ['fact_check', 'touch_app', 'payments', 'verified'];

    /** Tahap stepper "Audit selesai → Persetujuan → Ditransfer → Dana diterima" (0..4). */
    public static function stage(?object $deposit): int
    {
        return match ($deposit?->status) {
            'awaiting_tenant', 'disputed' => 1,
            'approved' => 2,
            'paid' => ($deposit->tenant_received_at ?? null) !== null ? 4 : 3,
            default => 0,
        };
    }

    public static function eyebrow(?object $rental, ?object $deposit): string
    {
        if ($rental === null) {
            return 'Portal Penghuni';
        }

        if ($deposit !== null) {
            return 'Audit Check-out • ' . match ($deposit->status) {
                'awaiting_tenant' => 'Perlu Review',
                'disputed' => 'Dalam Diskusi',
                'approved' => 'Disetujui • Menunggu Transfer',
                'paid' => 'Deposit Dikembalikan',
                default => 'Diproses',
            };
        }

        return match ($rental->status) {
            'checkout_done' => 'Audit Check-out • Menunggu Rincian',
            'active' => 'Kontrak Aktif • Masa Sewa Berjalan',
            'scheduled' => 'Kontrak Terjadwal • Menunggu Check-in',
            default => 'Portal Penghuni • ' . StatusLabel::rental($rental->status),
        };
    }

    public static function intro(?object $rental, ?object $deposit): string
    {
        if ($rental === null) {
            return 'Belum ada kontrak yang terhubung dengan akun Anda. Hubungi pengelola apabila Anda sudah terdaftar.';
        }

        return match (true) {
            $deposit?->status === 'awaiting_tenant' => 'Proses check-out kamar Anda sedang berjalan. Periksa hasil inspeksi dan rincian pengembalian deposit di bawah ini.',
            $deposit?->status === 'disputed' => 'Keberatan Anda sedang ditinjau pengelola. Rincian baru akan dikirim setelah ditanggapi.',
            $deposit?->status === 'approved' => 'Terima kasih, persetujuan Anda tercatat. Pengelola akan mentransfer pengembalian deposit.',
            $deposit?->status === 'paid' => 'Pengembalian deposit telah dicatat. Simpan rincian ini sebagai bukti.',
            $rental->status === 'checkout_done' => 'Check-out selesai. Pengelola sedang memverifikasi kondisi kamar sebelum mengirim rincian deposit.',
            $rental->status === 'active' => 'Pantau kondisi kamar, dokumen serah terima, dan deposit Anda selama masa sewa.',
            $rental->status === 'scheduled' => 'Kontrak Anda sudah terjadwal. Inspeksi check-in dilakukan saat serah terima kunci.',
            default => 'Pantau sewa, hasil inspeksi, dan deposit berdasarkan data kontrak Anda.',
        };
    }

    /** Durasi sewa, mis. "12 bulan (selesai)" atau "21 hari (berjalan)". */
    public static function duration(object $rental): string
    {
        $start = CarbonImmutable::parse($rental->start_date);

        if (! $rental->end_date) {
            return 'Tanpa tanggal akhir';
        }

        $end = CarbonImmutable::parse($rental->end_date);
        $months = (int) $start->diffInMonths($end);
        $length = $months >= 1 ? $months . ' bulan' : max(1, (int) $start->diffInDays($end)) . ' hari';

        $state = match (true) {
            in_array($rental->status, ['checkout_done', 'settling', 'completed'], true) => 'selesai',
            $rental->status === 'scheduled' => 'terjadwal',
            default => 'berjalan',
        };

        return "{$length} ({$state})";
    }

    public static function date(?string $date, string $format = 'd F Y'): string
    {
        return $date ? CarbonImmutable::parse($date)->timezone('Asia/Jakarta')->locale('id')->translatedFormat($format) : '—';
    }

    public static function floor(string $roomNumber): string
    {
        return 'Lantai ' . substr($roomNumber, 0, 1);
    }

    /**
     * Item dari inspeksi final terbaru (check-out bila ada, selain itu check-in).
     *
     * @return Collection<int, object>
     */
    public static function latestItems(Collection $items, ?object $checkIn, ?object $checkOut): Collection
    {
        $inspection = $checkOut ?? $checkIn;

        return $inspection ? collect($items->get($inspection->id, [])) : collect();
    }
}
