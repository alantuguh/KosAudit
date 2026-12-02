@extends('layouts.glass')

@section('title', 'Portal Penghuni')

@section('content')
@php
    $namaDepan = \Illuminate\Support\Str::before(
        auth()->user()->name,
        ' '
    );

    $rupiah = static fn (int $nominal): string =>
        'Rp ' . number_format($nominal, 0, ',', '.');

    $tanggal = static fn ($value): string =>
        $value
            ? $value->locale('id')->translatedFormat('d F Y')
            : 'Belum ditentukan';
@endphp

<x-glass-page-header
    eyebrow="Portal Penghuni"
    :title="'Halo, ' . $namaDepan"
    description="Pantau informasi kontrak kamar dan riwayat sewa Anda berdasarkan data yang tercatat di KosAudit." />

@if ($highlightRental)

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <div class="flex min-w-0 flex-col gap-6 xl:col-span-2">

        {{-- INFORMASI KONTRAK UTAMA --}}
        <x-glass-card level="subtle" class="space-y-4 p-6">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="ui-heading-md">
                    Informasi Sewa
                </h2>

                <span class="ui-caption font-semibold">
                    {{ $highlightRental->status->label() }}
                </span>
            </div>

            <p class="ui-caption ui-num">
                {{ $highlightRental->rental_code }}
            </p>

            <dl class="ui-dl">

                <div>
                    <dt>Kamar</dt>
                    <dd>
                        @if ($highlightRental->room)
                            Kamar {{ $highlightRental->room->room_number }}
                        @else
                            Data kamar tidak tersedia
                        @endif
                    </dd>
                </div>

                <div>
                    <dt>Tipe Kamar</dt>
                    <dd>
                        {{ $highlightRental->room?->type ?? 'Belum tersedia' }}
                    </dd>
                </div>

                <div>
                    <dt>Tanggal Mulai</dt>
                    <dd class="ui-num">
                        {{ $tanggal($highlightRental->start_date) }}
                    </dd>
                </div>

                <div>
                    <dt>Tanggal Selesai</dt>
                    <dd class="ui-num">
                        {{ $tanggal($highlightRental->end_date) }}
                    </dd>
                </div>

                <div>
                    <dt>Status Kontrak</dt>
                    <dd>
                        {{ $highlightRental->status->label() }}
                    </dd>
                </div>

            </dl>
        </x-glass-card>

        {{-- STATUS INSPEKSI --}}
        <x-glass-card level="subtle" class="space-y-4 p-6">

            <h2 class="ui-heading-md">
                Hasil Inspeksi
            </h2>

            <div class="ui-inset space-y-2">
                <p class="text-sm font-semibold">
                    Data inspeksi belum tersedia
                </p>

                <p class="ui-caption">
                    Hasil pemeriksaan kondisi kamar,
                    foto bukti, dan perbandingan
                    Check-in serta Check-out belum
                    tersedia pada modul ini.
                </p>

                <p class="ui-caption">
                    Informasi inspeksi akan ditampilkan
                    setelah modul inspeksi terhubung
                    dengan kontrak sewa Anda.
                </p>
            </div>

        </x-glass-card>

        {{-- RIWAYAT KONTRAK --}}
        <x-glass-card level="subtle" class="space-y-4 p-6">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="ui-heading-md">
                    Riwayat Kontrak Sewa
                </h2>

                <span class="ui-caption">
                    {{ $rentals->count() }} kontrak
                </span>
            </div>

            <ul class="flex flex-col gap-3">

                @foreach ($rentals as $rental)

                    <li class="ui-inset space-y-3">

                        <div class="flex flex-wrap items-start justify-between gap-3">

                            <div>
                                <p class="text-sm font-semibold">
                                    Kamar
                                    {{ $rental->room?->room_number ?? 'Tidak tersedia' }}
                                </p>

                                <p class="ui-caption ui-num">
                                    {{ $rental->rental_code }}
                                </p>
                            </div>

                            <span class="ui-caption font-semibold">
                                {{ $rental->status->label() }}
                            </span>

                        </div>

                        <dl class="ui-dl">

                            <div>
                                <dt>Mulai Sewa</dt>
                                <dd class="ui-num">
                                    {{ $tanggal($rental->start_date) }}
                                </dd>
                            </div>

                            <div>
                                <dt>Selesai Sewa</dt>
                                <dd class="ui-num">
                                    {{ $tanggal($rental->end_date) }}
                                </dd>
                            </div>

                            <div>
                                <dt>Deposit Awal</dt>
                                <dd class="ui-num">
                                    {{ $rupiah((int) $rental->deposit_amount) }}
                                </dd>
                            </div>

                        </dl>

                    </li>

                @endforeach

            </ul>

        </x-glass-card>

    </div>

    <div class="flex flex-col gap-6 xl:col-span-1">

        {{-- INFORMASI DEPOSIT --}}
        <x-glass-card level="subtle" class="space-y-5 p-6">

            <h2 class="ui-heading-md">
                Informasi Deposit
            </h2>

            <p class="ui-caption">
                Deposit yang tercatat pada kontrak
                {{ $highlightRental->rental_code }}.
            </p>

            <div class="ui-highlight space-y-2">
                <p class="ui-eyebrow">
                    Deposit Awal
                </p>

                <p class="ui-amount">
                    {{ $rupiah((int) $highlightRental->deposit_amount) }}
                </p>
            </div>

            <dl class="ui-dl">

                <div>
                    <dt>Total Potongan</dt>
                    <dd>Belum dihitung</dd>
                </div>

                <div>
                    <dt>Deposit Dikembalikan</dt>
                    <dd>Belum ditentukan</dd>
                </div>

            </dl>

            <p class="ui-caption">
                Perhitungan pengembalian deposit
                baru tersedia setelah inspeksi
                Check-out dan proses verifikasi
                diselesaikan.
            </p>

        </x-glass-card>

        {{-- STATUS PROSES --}}
        <x-glass-card level="subtle" class="space-y-4 p-6">

            <h2 class="ui-heading-md">
                Status Proses
            </h2>

            <div class="ui-inset space-y-2">

                <p class="text-sm font-semibold">
                    {{ $highlightRental->status->label() }}
                </p>

                <p class="ui-caption">
                    Status ini berasal dari kontrak
                    sewa yang tersimpan di database.
                </p>

            </div>

            <p class="ui-caption">
                Fitur persetujuan deposit dan
                pengajuan keberatan akan tersedia
                setelah sistem inspeksi dan
                penyelesaian deposit selesai dibangun.
            </p>

        </x-glass-card>

    </div>
</div>

@else

{{-- EMPTY STATE --}}
<x-glass-card level="subtle" class="space-y-4 p-6">

    <h2 class="ui-heading-md">
        Belum Ada Kontrak Sewa
    </h2>

    <p class="ui-body-sm">
        Belum ada kontrak sewa yang terhubung
        dengan akun Anda.
    </p>

    <p class="ui-caption">
        Silakan menghubungi pemilik kos apabila
        Anda sudah terdaftar sebagai penghuni
        tetapi kontrak belum muncul.
    </p>

</x-glass-card>

@endif

@endsection
