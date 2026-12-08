@extends('layouts.glass')

@section('title', 'Komparasi Inspeksi')

@section('content')
@php
    use App\Support\StatusLabel;

    $rows = collect($rentals)->map(function ($r) {
        $ready = $r->checkout_id !== null && $r->checkout_status === 'completed';
        $state = $ready ? 'ready' : ($r->checkout_status === 'draft' ? 'draft' : 'waiting');

        return [
            'id' => $r->id,
            'kamar' => $r->room_number,
            'penghuni' => $r->tenant_name,
            'kode' => $r->rental_code,
            'ready' => $ready,
            'state' => $state,
            'keterangan' => match ($state) {
                'ready' => 'Check-in dan Check-out final tersedia',
                'draft' => 'Check-out masih draft',
                default => 'Menunggu Check-out final',
            },
            'badge' => match ($state) {
                'ready' => ['Siap Komparasi', 'info'],
                'draft' => ['Draft Check-out', 'warning'],
                default => ['Menunggu Check-out', 'neutral'],
            },
            'deposit' => $ready ? StatusLabel::deposit($r->deposit_status) : null,
            'beban' => $r->deposit_status ? StatusLabel::rupiah($r->deduction_total) : null,
        ];
    });

    $count = fn (string $state) => $rows->where('state', $state)->count();
@endphp

<x-glass-page-header
    eyebrow="Audit Check-in vs Check-out"
    title="Komparasi Inspeksi"
    description="Bandingkan kondisi setiap item saat check-in dan check-out beserta foto buktinya, sebelum menghitung deposit." />

<section aria-label="Ringkasan komparasi" class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:gap-6">
    <x-glass-stat-card label="Siap Komparasi" :value="$count('ready')" unit="Kontrak" icon="compare" tone="brand" subtitle="Kedua inspeksi final" />
    <x-glass-stat-card label="Check-out Draft" :value="$count('draft')" unit="Kontrak" icon="edit_note" tone="warning" subtitle="Belum difinalisasi" />
    <x-glass-stat-card label="Menunggu Check-out" :value="$count('waiting')" unit="Kontrak" icon="hourglass_top" tone="neutral" subtitle="Penghuni masih menempati" class="col-span-2 lg:col-span-1" />
</section>

@if ($rows->isEmpty())
<x-glass-empty-state icon="inventory_2" title="Belum ada kontrak dengan Check-in final">
    Setelah Check-in selesai, kontrak akan tampil di sini. Hasil komparasi memerlukan Check-out final juga.

    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.index')" variant="primary" :block="false">Buka Daftar Inspeksi</x-glass-button>
    </x-slot:actions>
</x-glass-empty-state>
@else
<x-glass-table
    id="komparasi-table"
    title="Riwayat Pemeriksaan Kontrak"
    description="Hanya kontrak milik akun ini yang sudah memiliki Check-in final."
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25]"
    search-placeholder="Cari kamar, penghuni, atau kode..."
    info-label="kontrak"
    :filters="['all' => 'Semua (' . $rows->count() . ')', 'ready' => 'Siap (' . $count('ready') . ')', 'draft' => 'Draft', 'waiting' => 'Menunggu']">
    <x-slot:head>
        <tr>
            <th scope="col">Kamar &amp; Penghuni</th>
            <th scope="col">Status Inspeksi</th>
            <th scope="col">Audit Deposit</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>

    @foreach ($rows as $row)
    <tr data-tags="{{ $row['state'] }}">
        <td>
            <div class="flex items-center gap-3">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand">
                    <span class="material-symbols-outlined" aria-hidden="true">meeting_room</span>
                </span>
                <div class="min-w-0">
                    <p class="font-semibold leading-tight">Kamar {{ $row['kamar'] }} · {{ $row['penghuni'] }}</p>
                    <p class="ui-caption break-all">{{ $row['kode'] }}</p>
                </div>
            </div>
        </td>
        <td data-label="Status">
            <x-glass-badge :tone="$row['badge'][1]">{{ $row['badge'][0] }}</x-glass-badge>
            <span class="ui-caption mt-1 block">{{ $row['keterangan'] }}</span>
        </td>
        <td data-label="Deposit">
            @if ($row['deposit'])
            <x-glass-badge :status="$row['deposit']" />
            @if ($row['beban'])
            <span class="ui-caption mt-1 block">Potongan {{ $row['beban'] }}</span>
            @endif
            @else
            <span class="ui-text-muted">&mdash;</span>
            @endif
        </td>
        <td class="ui-cell-end">
            @if ($row['ready'])
            <x-glass-button :href="route('inspeksi.komparasi.show', ['rental' => $row['id']])" variant="primary" size="sm" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">compare</span>
                Lihat Komparasi
            </x-glass-button>
            @else
            <span class="ui-caption">Belum tersedia</span>
            @endif
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif
@endsection
