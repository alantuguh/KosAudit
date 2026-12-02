@extends('layouts.glass')

@section('title', 'Komparasi Inspeksi')

@section('content')
<x-glass-page-header
    eyebrow="Tahap 10 • Audit Kondisi"
    title="Komparasi Inspeksi"
    description="Hasil Check-in dan Check-out final dari database. Tidak ada perhitungan deposit otomatis." />

<x-glass-card level="subtle" class="p-6 space-y-4">
    <div class="space-y-1">
        <h2 class="ui-heading-md">Riwayat Pemeriksaan Kontrak</h2>
        <p class="ui-caption">Hanya kontrak milik akun Owner ini yang memiliki Check-in final. Komparasi tersedia setelah Check-out juga selesai.</p>
    </div>

    @forelse ($rentals as $rental)
        @php
            $ready = $rental->checkout_id !== null && $rental->checkout_status === 'completed';
        @endphp
        <div class="ui-inset p-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0 space-y-1">
                <p class="font-semibold">Kamar {{ $rental->room_number }} · {{ $rental->tenant_name }}</p>
                <p class="ui-caption break-all">{{ $rental->rental_code }}</p>
                <p class="ui-caption">
                    {{ $ready ? 'Check-in dan Check-out final tersedia' : ($rental->checkout_status === 'draft' ? 'Check-out masih draft' : 'Menunggu Check-out final') }}
                </p>
            </div>
            <div>
                @if ($ready)
                    <x-glass-button :href="route('inspeksi.komparasi.show', ['rental' => $rental->id])" variant="primary" :block="false">
                        Lihat Komparasi
                    </x-glass-button>
                @else
                    <span class="ui-caption">Belum tersedia untuk dibandingkan</span>
                @endif
            </div>
        </div>
    @empty
        <div class="ui-inset p-5" role="status">
            <p class="font-semibold">Belum ada kontrak dengan Check-in final.</p>
            <p class="ui-caption">Setelah Check-in selesai, kontrak akan tampil di sini. Hasil komparasi memerlukan Check-out final juga.</p>
        </div>
    @endforelse

    @if ($rentals->hasPages())
        <div class="pt-4">{{ $rentals->links() }}</div>
    @endif
</x-glass-card>
@endsection
