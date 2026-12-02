@extends('layouts.glass')

@section('title', 'Inspeksi Check-in')

@section('content')

@php
    // Pilihan kondisi inventaris.
    $conditions = [
        'baik' => 'Baik',
        'lecet' => 'Lecet',
        'rusak' => 'Rusak',
        'tidak_ada' => 'Tidak Ada',
    ];

    // Format tanggal berbahasa Indonesia.
    $tanggalMulai = \Carbon\Carbon::parse(
        $rental->start_date
    )->locale('id')->translatedFormat('d F Y');

    $tanggalSelesai = $rental->end_date
        ? \Carbon\Carbon::parse($rental->end_date)
            ->locale('id')->translatedFormat('d F Y')
        : 'Tanpa tanggal akhir';
@endphp

{{-- ========================================
     HEADER HALAMAN
     ======================================== --}}

<x-glass-page-header
    eyebrow="Audit Kondisi Awal"
    title="Inspeksi Check-in"
    description="Catat kondisi setiap item kamar sebelum penghuni menempati kamar." />

{{-- ========================================
     VALIDASI UMUM
     ======================================== --}}

@error('inspection')
    <div class="ui-inset mb-4 p-4" role="alert">
        <p class="text-sm text-red-600 dark:text-red-300">
            {{ $message }}
        </p>
    </div>
@enderror

@error('items')
    <div class="ui-inset mb-4 p-4" role="alert">
        <p class="text-sm text-red-600 dark:text-red-300">
            {{ $message }}
        </p>
    </div>
@enderror

{{-- ========================================
     INFORMASI KONTRAK
     ======================================== --}}

<x-glass-card level="subtle" class="p-6 space-y-4">

    <div class="flex items-center gap-3">
        <span
            class="material-symbols-outlined"
            aria-hidden="true">
            description
        </span>

        <h2 class="ui-heading-md">
            Kontrak &amp; Kamar
        </h2>
    </div>

    <dl class="ui-dl">

        <div>
            <dt>Kode Kontrak</dt>
            <dd class="ui-num">
                {{ $rental->rental_code }}
            </dd>
        </div>

        <div>
            <dt>Penghuni</dt>
            <dd>
                {{ $tenant->name }}
            </dd>
        </div>

        <div>
            <dt>Nomor Kamar</dt>
            <dd>
                Kamar {{ $room->room_number }}
            </dd>
        </div>

        <div>
            <dt>Periode Sewa</dt>
            <dd class="ui-num">
                {{ $tanggalMulai }}
                –
                {{ $tanggalSelesai }}
            </dd>
        </div>

    </dl>

    <div class="ui-inset p-4">
        <div class="flex items-start gap-3">

            <span
                class="material-symbols-outlined"
                aria-hidden="true">
                info
            </span>

            <div class="space-y-1">
                <p class="text-sm font-semibold">
                    Pemeriksaan Kondisi Awal
                </p>

                <p class="ui-caption">
                    Hasil inspeksi akan disimpan
                    sebagai pemeriksaan final.
                    Setelah berhasil, status kontrak
                    berubah menjadi Aktif dan kamar
                    menjadi Terisi.
                </p>
            </div>
        </div>
    </div>

</x-glass-card>

{{-- ========================================
     FORM INSPEKSI CHECK-IN
     ======================================== --}}

<form
    method="POST"
    action="{{ route('inspeksi.checkin.store', ['rental' => $rental->id]) }}"
    class="checkin-form mt-6 space-y-5"
    data-submit-once
    onsubmit="return confirm('Simpan hasil Check-in sebagai final? Status kontrak dan kamar akan berubah.');">

    @csrf

    <x-glass-card
        level="subtle"
        class="p-6 space-y-5">

        {{-- Header inventaris --}}
        <div class="space-y-2">

            <h2 class="ui-heading-md">
                Pemeriksaan Inventaris
            </h2>

            <p class="ui-caption">
                {{ $items->count() }} jenis inventaris.
                Pilih kondisi untuk setiap item.
                Catatan dapat ditambahkan apabila
                terdapat kerusakan atau kondisi khusus.
            </p>

        </div>

        {{-- ====================================
             DAFTAR ITEM INVENTARIS
             ==================================== --}}

        @forelse ($items as $index => $item)

            <section class="ui-inset p-4 space-y-4">

                {{-- Nama barang dan jumlah --}}
                <div
                    class="flex flex-wrap items-center justify-between gap-3">

                    <div class="flex items-center gap-2">

                        <span
                            class="material-symbols-outlined"
                            aria-hidden="true">
                            inventory_2
                        </span>

                        <h3 class="font-semibold">
                            {{ $index + 1 }}.
                            {{ $item->name }}
                        </h3>

                    </div>

                    <span class="ui-caption ui-num">
                        Jumlah:
                        {{ $item->pivot->quantity }}
                    </span>

                </div>

                {{-- ID item untuk backend --}}
                <input
                    type="hidden"
                    name="items[{{ $index }}][master_item_id]"
                    value="{{ $item->id }}">

                {{-- =================================
                     PILIH KONDISI BARANG
                     ================================= --}}

                <div class="space-y-2">

                    <label
                        for="condition-{{ $item->id }}"
                        class="block text-sm font-semibold">

                        Kondisi Barang
                        <span class="text-red-500">*</span>

                    </label>

                    <select
                        id="condition-{{ $item->id }}"
                        name="items[{{ $index }}][condition]"
                        class="checkin-condition-select"
                        required
                        aria-required="true">

                        <option value="">
                            Pilih kondisi barang
                        </option>

                        @foreach ($conditions as $value => $label)

                            <option
                                value="{{ $value }}"
                                @selected(
                                    old("items.$index.condition") === $value
                                )>

                                {{ $label }}

                            </option>

                        @endforeach

                    </select>

                    @error("items.$index.condition")
                        <p
                            class="text-sm text-red-600 dark:text-red-300"
                            role="alert">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

                {{-- =================================
                     CATATAN ITEM
                     ================================= --}}

                <div class="space-y-2">

                    <label
                        for="note-{{ $item->id }}"
                        class="block text-sm font-medium">

                        Catatan Kondisi
                        <span class="ui-text-muted">
                            (Opsional)
                        </span>

                    </label>

                    <textarea
                        id="note-{{ $item->id }}"
                        name="items[{{ $index }}][notes]"
                        rows="2"
                        maxlength="1000"
                        class="checkin-textarea"
                        placeholder="Contoh: goresan kecil pada bagian kanan...">{{ old("items.$index.notes") }}</textarea>

                    @error("items.$index.notes")
                        <p
                            class="text-sm text-red-600 dark:text-red-300"
                            role="alert">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            </section>

        @empty

            <div class="ui-inset p-6 space-y-2">

                <p class="font-semibold">
                    Inventaris belum tersedia
                </p>

                <p class="ui-caption">
                    Kamar ini belum memiliki
                    daftar inventaris untuk diperiksa.
                    Lengkapi inventaris kamar terlebih dahulu.
                </p>

            </div>

        @endforelse

        {{-- ====================================
             CATATAN UMUM
             ==================================== --}}

        <div class="space-y-3">

            <label
                for="general-notes"
                class="block text-sm font-semibold">

                Catatan Umum Check-in

            </label>

            <textarea
                id="general-notes"
                name="notes"
                rows="3"
                maxlength="3000"
                class="checkin-textarea"
                placeholder="Tuliskan catatan pemeriksaan secara keseluruhan (opsional)...">{{ old('notes') }}</textarea>

            @error('notes')
                <p
                    class="text-sm text-red-600 dark:text-red-300"
                    role="alert">
                    {{ $message }}
                </p>
            @enderror

        </div>

    </x-glass-card>

    {{-- ========================================
         TOMBOL AKSI
         ======================================== --}}

    <div class="flex flex-wrap items-center gap-3">

        @if ($items->isNotEmpty())

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false">

                <span
                    class="material-symbols-outlined"
                    aria-hidden="true">
                    save
                </span>

                Simpan Hasil Check-in

            </x-glass-button>

        @endif

        <x-glass-button
            :href="route('sewa.index')"
            variant="secondary"
            :block="false">

            <span
                class="material-symbols-outlined"
                aria-hidden="true">
                arrow_back
            </span>

            Kembali ke Kontrak

        </x-glass-button>

    </div>

    <p class="ui-caption">
        Foto bukti akan diintegrasikan pada Tahap 8E.
        Form ini belum diperuntukkan bagi inspeksi produksi
        yang mewajibkan dokumentasi foto.
    </p>

</form>

@endsection

{{-- ========================================
     CSS KHUSUS FORM CHECK-IN
     ======================================== --}}

@push('styles')
<style>
    /*
     * Menjaga kontras select dan textarea.
     * Tidak mengubah komponen Glass UI global.
     */

    .checkin-form .checkin-condition-select,
    .checkin-form .checkin-textarea {
        display: block;
        width: 100%;
        min-height: 44px;

        padding: 11px 14px;

        background-color: #ffffff !important;
        color: #1f2937 !important;

        border: 1px solid #cbd5e1;
        border-radius: 12px;

        font-family: inherit;
        font-size: 14px;
        line-height: 1.5;
    }

    .checkin-form .checkin-condition-select {
        appearance: auto !important;
        cursor: pointer;
    }

    .checkin-form .checkin-condition-select option {
        background-color: #ffffff;
        color: #1f2937;
    }

    .checkin-form .checkin-textarea {
        min-height: 80px;
        resize: vertical;
    }

    .checkin-form .checkin-textarea::placeholder {
        color: #64748b;
        opacity: 1;
    }

    .checkin-form .checkin-condition-select:focus,
    .checkin-form .checkin-textarea:focus {
        outline: 2px solid #86b99a;
        outline-offset: 2px;
        border-color: #468965;
    }

    .checkin-form .checkin-condition-select:invalid {
        color: #64748b !important;
    }
</style>
@endpush
