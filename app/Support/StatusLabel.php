<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Label status berbahasa Indonesia yang konsisten di semua halaman.
 * Label yang dihasilkan cocok dengan pemetaan warna di <x-glass-badge>.
 */
final class StatusLabel
{
    public static function rental(?string $status): string
    {
        return match ($status) {
            'draft' => 'Draf',
            'scheduled' => 'Terjadwal',
            'active' => 'Aktif',
            'checkout_done' => 'Check-out Selesai',
            'settling' => 'Penyelesaian Deposit',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => ucfirst((string) $status),
        };
    }

    /** Status kasus deposit dari sudut pandang Owner. */
    public static function deposit(?string $status): string
    {
        return match ($status) {
            'draft' => 'Menunggu Verifikasi',
            'awaiting_tenant' => 'Menunggu Persetujuan',
            'disputed' => 'Ada Keberatan',
            'approved' => 'Disetujui Penghuni',
            'paid' => 'Deposit Dikembalikan',
            null, '' => 'Belum Diaudit',
            default => ucfirst((string) $status),
        };
    }

    /** Status kasus deposit dari sudut pandang Penghuni. */
    public static function depositForTenant(?string $status): string
    {
        return match ($status) {
            'awaiting_tenant' => 'Perlu Review',
            'disputed' => 'Dalam Diskusi',
            'approved' => 'Disetujui',
            'paid' => 'Deposit Dikembalikan',
            default => 'Menunggu Audit',
        };
    }

    public static function condition(?string $condition): string
    {
        return match ($condition) {
            'baik' => 'Baik',
            'lecet' => 'Lecet',
            'rusak' => 'Rusak',
            'tidak_ada' => 'Hilang',
            default => 'Belum Dinilai',
        };
    }

    public static function room(?string $status): string
    {
        return match ($status) {
            'terisi' => 'Terisi',
            'butuh_perbaikan' => 'Perbaikan',
            default => 'Kosong',
        };
    }

    /** Tipe kamar: nilai berlabel ("AC + KM Dalam") dipertahankan, slug diubah jadi label. */
    public static function roomType(string|\BackedEnum|null $type): string
    {
        $value = trim((string) ($type instanceof \BackedEnum ? $type->value : $type));

        return match (strtolower($value)) {
            'ac' => 'AC',
            'non_ac', 'non-ac' => 'Non-AC',
            default => preg_match('/^[a-z0-9_\-]+$/', $value) ? \Illuminate\Support\Str::headline($value) : $value,
        };
    }

    public static function rupiah(int|float|string|null $amount): string
    {
        return 'Rp ' . number_format((int) $amount, 0, ',', '.');
    }
}
