@extends('layouts.glass')

@section('title', 'Riwayat Aktivitas')

@section('content')
@php
    $group = fn ($action) => \Illuminate\Support\Str::before($action, '.');
    $icons = ['auth' => 'login', 'kamar' => 'meeting_room', 'penghuni' => 'group', 'sewa' => 'receipt_long', 'inspeksi' => 'assignment_turned_in', 'deposit' => 'account_balance_wallet', 'pengaturan' => 'tune', 'barang' => 'chair', 'akun' => 'manage_accounts'];
    $labels = ['auth' => 'Login', 'kamar' => 'Kamar', 'penghuni' => 'Penghuni', 'sewa' => 'Kontrak', 'inspeksi' => 'Inspeksi', 'deposit' => 'Deposit', 'pengaturan' => 'Pengaturan', 'barang' => 'Barang', 'akun' => 'Akun'];
    $counts = $logs->groupBy(fn ($l) => $group($l->action))->map->count();
    $filters = ['all' => 'Semua (' . $logs->count() . ')'];
    foreach (['deposit', 'inspeksi', 'sewa', 'penghuni', 'kamar', 'barang', 'pengaturan', 'akun', 'auth'] as $g) {
        if ($counts->has($g)) { $filters[$g] = $labels[$g] . ' (' . $counts[$g] . ')'; }
    }
@endphp

<x-glass-page-header
    eyebrow="Sistem"
    title="Riwayat Aktivitas"
    description="Jejak audit seluruh perubahan penting: siapa melakukan apa dan kapan — termasuk tindakan Penghuni dan proses otomatis sistem." />

@if ($logs->isEmpty())
<x-glass-empty-state icon="history" title="Belum ada aktivitas tercatat">
    Aktivitas akan muncul setelah ada perubahan data seperti membuat kontrak, inspeksi, atau audit deposit.
</x-glass-empty-state>
@else
<x-glass-table
    id="activity-table"
    title="Log Aktivitas"
    description="500 aktivitas terbaru."
    :stack="true"
    :per-page="25"
    :per-page-options="[25, 50, 100]"
    search-placeholder="Cari aktivitas, nama, atau kode kontrak..."
    info-label="aktivitas"
    :filters="$filters">
    <x-slot:head>
        <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Pelaku</th>
            <th scope="col">Aktivitas</th>
            <th scope="col">IP</th>
        </tr>
    </x-slot:head>
    @foreach ($logs as $log)
    @php $g = $group($log->action); @endphp
    <tr data-tags="{{ $g }}">
        <td data-label="Waktu" class="whitespace-nowrap">
            <p class="font-semibold">{{ \Carbon\Carbon::parse($log->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}</p>
            <p class="ui-caption">{{ \Carbon\Carbon::parse($log->created_at)->timezone('Asia/Jakarta')->format('H:i:s') }} WIB</p>
        </td>
        <td data-label="Pelaku">
            <p class="font-semibold">{{ $log->user_name ?? 'Sistem' }}</p>
            <x-glass-badge :tone="match ($log->actor_role) { 'owner' => 'brand', 'tenant' => 'info', default => 'neutral' }">
                {{ match ($log->actor_role) { 'owner' => 'Pemilik', 'tenant' => 'Penghuni', default => 'Otomatis' } }}
            </x-glass-badge>
        </td>
        <td data-label="Aktivitas">
            <div class="flex items-start gap-3">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">{{ $icons[$g] ?? 'history' }}</span></span>
                <p class="ui-body-sm">{{ $log->description }}</p>
            </div>
        </td>
        <td data-label="IP"><span class="ui-caption">{{ $log->ip_address ?? '—' }}</span></td>
    </tr>
    @endforeach
</x-glass-table>
@endif
@endsection
