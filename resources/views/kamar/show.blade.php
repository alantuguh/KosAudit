
@extends('layouts.glass')

@section('title', 'Kamar ' . $kamar['nomor'])

@section('content')
@php
    $latestCheckout = collect($riwayatInspeksi)
        ->first(fn ($log) => $log['jenis'] === 'Check-out');

    $comparisonUrl = $latestCheckout
        ? route('inspeksi.komparasi.show', [
            'rental' => $latestCheckout['rental_id']
        ])
        : route('inspeksi.komparasi');
@endphp

<x-glass-page-header
    :title="'Kamar ' . $kamar['nomor']"
    :description="'Lantai ' . $kamar['lantai']
        . ' • Tipe ' . $kamar['tipe']
        . ' • ' . $kamar['ukuran']">

    <x-slot:breadcrumb>
        <a href="{{ route('kamar.index') }}">
            Data Kamar
        </a>
        <span
            class="material-symbols-outlined"
            aria-hidden="true">chevron_right</span>
        <span aria-current="page">
            Kamar {{ $kamar['nomor'] }}
        </span>
    </x-slot:breadcrumb>

    <x-slot:actions>
        <x-glass-button
            :href="$comparisonUrl"
            variant="secondary"
            :block="false">
            {{ $latestCheckout
                ? 'Komparasi Terakhir'
                : 'Daftar Komparasi' }}
        </x-glass-button>

        <x-glass-button
            :href="route('inspeksi.create', [
                'kamar' => $kamar['nomor']
            ])"
            variant="primary"
            :block="false">
            <span
                class="material-symbols-outlined"
                aria-hidden="true">add</span>
            Buat Inspeksi
        </x-glass-button>

        @if ($canEdit)
        <x-glass-button :href="route('kamar.edit', $roomModel)" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">edit</span>
            Ubah Kamar
        </x-glass-button>
        @endif
        @if ($canDelete)
        <x-glass-button type="button" variant="danger" :block="false" data-modal-open="modal-hapus-kamar">
            <span class="material-symbols-outlined" aria-hidden="true">delete</span>
            Hapus Kamar
        </x-glass-button>
        @endif
    </x-slot:actions>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    {{-- Ringkasan unit --}}
    <div class="flex flex-col gap-6">

        <x-glass-card level="subtle" class="space-y-5 p-6">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="ui-eyebrow">Tarif Sewa</p>
                    <p class="ui-amount">
                        {{ $kamar['harga'] }}
                        <span class="ui-stat-unit">/ bulan</span>
                    </p>
                </div>

                <x-glass-badge :status="$kamar['status']" />
            </div>

            <div class="ui-glass-divider"></div>

            <div class="space-y-3">
                <h2 class="ui-heading-md">
                    Penghuni &amp; Deposit
                </h2>

                <dl class="ui-dl">
                    <div>
                        <dt>Penghuni aktif</dt>
                        <dd>{{ $kamar['penghuni'] }}</dd>
                    </div>
                    <div>
                        <dt>Periode kontrak aktif</dt>
                        <dd class="ui-num">
                            {{ $kamar['periode'] }}
                        </dd>
                    </div>
                    <div>
                        <dt>Deposit kontrak aktif</dt>
                        <dd class="ui-num">
                            {{ $kamar['deposit'] }}
                        </dd>
                    </div>
                </dl>
            </div>

            <a
                href="{{ route('deposit.perhitungan') }}"
                class="ui-link inline-flex items-center gap-1 text-sm">
                Buka kalkulasi deposit
                <span
                    class="material-symbols-outlined text-[16px]"
                    aria-hidden="true">arrow_forward</span>
            </a>
        </x-glass-card>

        {{-- Item kondisi --}}
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="ui-heading-md">Item Kondisi</h2>

                <x-glass-badge tone="neutral">
                    {{ count($kamar['fasilitas']) }} item
                </x-glass-badge>
            </div>

            @if ($kamar['fasilitas'])
                <ul
                    class="flex flex-wrap gap-2"
                    aria-label="Daftar item kondisi">
                    @foreach ($kamar['fasilitas'] as $item)
                        <li>
                            <x-glass-badge tone="brand">
                                {{ $item }}
                            </x-glass-badge>
                        </li>
                    @endforeach
                </ul>

                <p class="ui-caption">
                    Menjadi daftar periksa saat inspeksi
                    Check-in dan Check-out.
                </p>
            @else
                <p class="ui-body-sm">
                    Belum ada item kondisi yang terdaftar.
                </p>
            @endif
        </x-glass-card>
    </div>

    {{-- Riwayat inspeksi --}}
    <div class="min-w-0 xl:col-span-2">

        @if (count($riwayatInspeksi))
            <x-glass-table
                id="riwayat-kamar-table"
                title="Riwayat Inspeksi"
                :stack="true"
                :per-page="6"
                :per-page-options="[6]"
                search-placeholder="Cari riwayat..."
                info-label="inspeksi">

                <x-slot:head>
                    <tr>
                        <th scope="col">Inspeksi</th>
                        <th scope="col">Tanggal Final</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Ringkasan</th>
                        <th scope="col" class="ui-cell-end">
                            <span class="sr-only">Aksi</span>
                        </th>
                    </tr>
                </x-slot:head>

                @foreach ($riwayatInspeksi as $log)
                    <tr>
                        <td data-label="Inspeksi">
                            <p class="ui-num font-semibold">
                                {{ $log['kode'] }}
                            </p>
                            <p class="ui-caption">
                                {{ $log['penghuni'] }}
                            </p>
                        </td>

                        <td data-label="Tanggal Final" class="ui-num">
                            {{ $log['tanggal'] }}
                        </td>

                        <td data-label="Jenis">
                            <x-glass-badge tone="brand">
                                {{ $log['jenis'] }}
                            </x-glass-badge>
                        </td>

                        <td data-label="Ringkasan">
                            {{ $log['ringkasan'] }}
                        </td>

                        <td data-label="Aksi" class="ui-cell-end">
                            @if ($log['jenis'] === 'Check-out')
                                <x-glass-button
                                    :href="route(
                                        'inspeksi.komparasi.show',
                                        ['rental' => $log['rental_id']]
                                    )"
                                    variant="secondary"
                                    size="sm"
                                    :block="false">
                                    Lihat Komparasi
                                </x-glass-button>
                            @else
                                <span class="ui-caption">
                                    Check-in final
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach

            </x-glass-table>

            <div class="mt-3">
                <p class="ui-caption">
                    Riwayat memuat inspeksi final dari
                    kontrak yang terhubung dengan kamar ini,
                    termasuk kontrak yang sudah selesai.
                </p>
            </div>

        @else
            <x-glass-empty-state
                icon="history"
                title="Belum ada riwayat inspeksi">

                Belum ditemukan inspeksi final untuk
                Kamar {{ $kamar['nomor'] }}.

                <x-slot:actions>
                    <x-glass-button
                        :href="route('inspeksi.create', [
                            'kamar' => $kamar['nomor']
                        ])"
                        variant="primary"
                        :block="false">
                        <span
                            class="material-symbols-outlined"
                            aria-hidden="true">add</span>
                        Buat Inspeksi
                    </x-glass-button>
                </x-slot:actions>
            </x-glass-empty-state>
        @endif

    </div>
</div>
@if (! $canEdit || ! $canDelete)
<p class="ui-caption">
    @if (! $canEdit){{ $editLock }} @endif
    @if (! $canDelete && $canEdit){{ $deleteLock }}@endif
</p>
@endif

@if ($canDelete)
<x-glass-modal id="modal-hapus-kamar" title="Hapus Kamar"
    :description="'Kamar ' . $kamar['nomor'] . ' akan dihapus (diarsipkan) dan tidak muncul lagi di Data Kamar maupun pilihan kontrak. Kamar ini belum pernah memiliki kontrak sewa.'"
    :open="$errors->has('room')">
    <form method="POST" action="{{ route('kamar.destroy', $roomModel) }}" class="ui-modal-form" data-submit-once>
        @csrf
        @method('DELETE')
        @error('room')<p class="ui-field-error">{{ $message }}</p>@enderror
        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Kembali</x-glass-button>
            <x-glass-button type="submit" variant="danger" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">delete</span>
                Hapus Kamar
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>
@endif
@endsection
