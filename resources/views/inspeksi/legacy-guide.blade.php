@extends('layouts.glass')

@section('title', 'Mulai Inspeksi')

@section('content')
<x-glass-page-header
    eyebrow="Audit Kondisi Kamar"
    title="Mulai Inspeksi"
    description="Inspeksi dilakukan per kontrak sewa yang sudah terdaftar, agar hasilnya tersimpan dan dapat dikomparasikan." />

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    @foreach ([
        ['login', 'Check-in', 'Tersedia untuk kontrak Terjadwal yang sudah memasuki tanggal mulai sewa dan kamarnya Kosong.'],
        ['logout', 'Check-out', 'Tersedia untuk kontrak Aktif pada atau setelah tanggal akhir sewa. Temuan wajib berfoto.'],
        ['compare', 'Komparasi', 'Terbuka otomatis setelah Check-in dan Check-out final, lalu lanjut ke Audit Deposit.'],
    ] as [$icon, $title, $text])
    <x-glass-card level="subtle" class="space-y-3 p-6">
        <span class="ui-icon-tile ui-tone-brand">
            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
        </span>
        <h2 class="ui-heading-md">{{ $title }}</h2>
        <p class="ui-body-sm">{{ $text }}</p>
    </x-glass-card>
    @endforeach
</div>

<x-glass-card level="premium" class="p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div class="space-y-1">
            <h2 class="ui-heading-md">Pilih Kontrak yang Akan Diperiksa</h2>
            <p class="ui-body-sm">Gunakan Daftar Inspeksi untuk Check-in, Check-out, foto bukti, serta Komparasi. Finalisasi tetap mengikuti aturan kontrak dan tanggal pada sistem.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <x-glass-button :href="route('sewa.index')" variant="secondary" :block="false">Lihat Kontrak Sewa</x-glass-button>
            <x-glass-button :href="route('inspeksi.index')" variant="primary" :block="false">
                Buka Daftar Inspeksi
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </x-glass-button>
        </div>
    </div>
</x-glass-card>
@endsection
