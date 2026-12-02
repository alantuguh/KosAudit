@extends('layouts.glass')

@section('title', 'Bukti Inspeksi Check-in')

@section('content')
@php
    $formatDate = fn ($date) => $date
        ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y H:i')
        : '—';

    $conditionLabels = [
        'baik' => 'Baik',
        'lecet' => 'Lecet',
        'rusak' => 'Rusak',
        'tidak_ada' => 'Tidak Ada',
    ];
@endphp

<x-glass-page-header
    eyebrow="Tahap 8E • Dokumentasi"
    title="Foto Bukti Check-in"
    description="Tambahkan dokumentasi foto untuk inspeksi yang telah selesai, tanpa mengubah kondisi awal barang." />

@if (session('evidence_success'))
    <x-glass-alert type="success" title="Berhasil">
        {{ session('evidence_success') }}
    </x-glass-alert>
@endif

@error('photo')
    <div class="ui-inset p-4 mb-4" role="alert">
        <p class="text-sm text-red-600 dark:text-red-300">{{ $message }}</p>
    </div>
@enderror

<x-glass-card level="subtle" class="p-6 space-y-4">
    <h2 class="ui-heading-md">Ringkasan Pemeriksaan</h2>

    <dl class="ui-dl">
        <div><dt>Inspeksi</dt><dd class="ui-num">#{{ $inspection->id }} • Check-in selesai</dd></div>
        <div><dt>Kode Kontrak</dt><dd class="ui-num">{{ $rental->rental_code }}</dd></div>
        <div><dt>Penghuni</dt><dd>{{ $tenant->name }}</dd></div>
        <div><dt>Kamar</dt><dd>{{ $room->room_number }}</dd></div>
        <div><dt>Final Check-in</dt><dd>{{ $formatDate($inspection->completed_at) }}</dd></div>
        <div><dt>Item Diperiksa</dt><dd>{{ $inspection->items->count() }} jenis</dd></div>
    </dl>

    <div class="ui-inset p-4 space-y-2" role="note">
        <p class="font-semibold text-sm">Bukti tambahan setelah final</p>
        <p class="ui-caption">
            Foto di halaman ini ditambahkan setelah hasil Check-in diselesaikan.
            Waktu unggah masing-masing foto dicatat secara terpisah; foto ini
            tidak dianggap sebagai bukti yang sudah ada pada saat pemeriksaan final.
            Kondisi, catatan, dan waktu final inspeksi tidak dapat diedit di halaman ini.
        </p>
    </div>
</x-glass-card>

<div class="mt-6 space-y-4">
    <h2 class="ui-heading-md">Dokumentasi per Item</h2>

    @forelse ($inspection->items as $item)
        @php
            $photoCount = $item->photos->count();
            $canUpload = $photoCount < $maxPhotosPerItem;
        @endphp

        <x-glass-card level="subtle" class="p-6 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h3 class="font-semibold">
                        {{ $item->sort_order }}. {{ $item->item_name_snapshot }}
                    </h3>
                    <p class="ui-caption">
                        Jumlah saat Check-in: {{ $item->quantity_snapshot }} •
                        Kondisi: {{ $conditionLabels[$item->condition] ?? $item->condition ?? 'Tidak tercatat' }}
                    </p>
                    @if ($item->notes)
                        <p class="text-sm">Catatan: {{ $item->notes }}</p>
                    @endif
                </div>
                <span class="ui-caption ui-num">{{ $photoCount }}/{{ $maxPhotosPerItem }} foto</span>
            </div>

            @if ($photoCount)
                <ul class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3" aria-label="Foto bukti {{ $item->item_name_snapshot }}">
                    @foreach ($item->photos as $photo)
                        <li class="ui-inset p-2 space-y-2">
                            <a
                                href="{{ route('inspeksi.evidence.image', ['inspection' => $inspection->id, 'photo' => $photo->id]) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="block"
                                aria-label="Lihat foto bukti {{ $item->item_name_snapshot }} nomor {{ $loop->iteration }}">
                                <img
                                    src="{{ route('inspeksi.evidence.image', ['inspection' => $inspection->id, 'photo' => $photo->id]) }}"
                                    alt="Bukti {{ $item->item_name_snapshot }} nomor {{ $loop->iteration }}"
                                    loading="lazy"
                                    decoding="async"
                                    class="w-full h-32 object-cover rounded-lg border border-white/20">
                            </a>
                            <p class="ui-caption">Diunggah: {{ $formatDate($photo->created_at) }}</p>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="ui-caption">Belum ada foto bukti tambahan untuk item ini.</p>
            @endif

            @if ($canUpload)
                <form
                    method="POST"
                    action="{{ route('inspeksi.evidence.upload', ['inspection' => $inspection->id, 'item' => $item->id]) }}"
                    enctype="multipart/form-data"
                    class="flex flex-col sm:flex-row sm:items-end gap-3"
                    data-submit-once>
                    @csrf
                    <div class="flex-1 min-w-0 space-y-2">
                        <label for="evidence-file-{{ $item->id }}" class="block text-sm font-medium">
                            Pilih satu foto (JPG / PNG / WebP, maks. 3 MB)
                        </label>
                        <input
                            id="evidence-file-{{ $item->id }}"
                            type="file"
                            name="photo"
                            accept="image/jpeg,image/png,image/webp"
                            required
                            class="checkin-evidence-input w-full rounded-xl border border-white/20 p-3 text-sm">
                    </div>
                    <x-glass-button type="submit" variant="primary" :block="false">
                        <span class="material-symbols-outlined" aria-hidden="true">upload</span>
                        Unggah Foto
                    </x-glass-button>
                </form>
            @else
                <p class="ui-caption">Batas {{ $maxPhotosPerItem }} foto untuk item ini sudah tercapai.</p>
            @endif
        </x-glass-card>
    @empty
        <x-glass-card level="subtle" class="p-6">
            <p class="ui-caption">Belum ada snapshot inventaris pada inspeksi ini.</p>
        </x-glass-card>
    @endforelse
</div>

<div class="mt-6">
    <x-glass-button :href="url('/sewa')" variant="secondary" :block="false">
        <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
        Kembali ke Kontrak
    </x-glass-button>
</div>
@endsection

@push('styles')
<style>
    .checkin-evidence-input {
        background: #ffffff !important;
        color: #1f2937 !important;
    }
    .checkin-evidence-input::file-selector-button {
        margin-right: 12px;
        padding: 6px 10px;
        border: 1px solid #b9c7bc;
        border-radius: 8px;
        background: #eef3ef;
        color: #234734;
        cursor: pointer;
    }
    .checkin-evidence-input:focus-visible {
        outline: 2px solid #86b99a;
        outline-offset: 2px;
    }
</style>
@endpush
