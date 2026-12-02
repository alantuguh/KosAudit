@extends('layouts.glass')

@section('title', 'Kontrak Sewa')

@section('content')
@php
    $rows = collect($sewaList)->map(fn ($s) => $s + [
        'tags' => $s['status'],
    ]);

    $jumlahTerjadwal = $rows->where('status', 'scheduled')->count();

    $reopenModal = $errors->hasAny([
        'tenant_id',
        'room_id',
        'start_date',
        'end_date',
        'deposit_amount',
        'notes',
    ]);
@endphp

{{--
    PERBAIKAN 1:
    Flash message success tidak ditampilkan ulang di sini.
    Layout utama layouts.glass sudah menangani notifikasi.
--}}

{{--
    PERBAIKAN 2:
    Styling khusus dropdown agar teks terbaca
    pada tema Glass UI, termasuk dark mode.
--}}
<style>
    #modal-tambah-sewa .rental-select {
        display: block;
        width: 100%;
        min-height: 42px;
        padding: 10px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;

        background-color: #ffffff !important;
        color: #18352a !important;
        -webkit-text-fill-color: #18352a !important;

        font-family: inherit;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.5;
        color-scheme: light;
        appearance: auto;
        cursor: pointer;
    }

    #modal-tambah-sewa .rental-select option {
        background-color: #ffffff;
        color: #18352a;
        -webkit-text-fill-color: #18352a;
        font-weight: 400;
    }

    #modal-tambah-sewa .rental-select:focus {
        outline: 2px solid #71ae89;
        outline-offset: 2px;
        border-color: #28744b;
    }

    #modal-tambah-sewa .rental-select:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    #modal-tambah-sewa .rental-select[aria-invalid="true"] {
        border-color: #dc6464;
    }

    #modal-tambah-sewa .rental-field-error {
        color: #fca5a5;
        font-size: 12px;
        margin-top: 6px;
    }
</style>

<x-glass-page-header
    eyebrow="Kontrak & Deposit"
    title="Kontrak Sewa"
    description="Kelola kontrak penghuni, periode sewa, dan nominal deposit sebelum inspeksi check-in.">

    <x-slot:actions>
        <x-glass-button
            type="button"
            variant="primary"
            :block="false"
            data-modal-open="modal-tambah-sewa">

            <span
                class="material-symbols-outlined"
                aria-hidden="true">
                add
            </span>

            Buat Kontrak
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

{{-- DAFTAR KONTRAK SEWA --}}
<x-glass-table
    id="sewa-table"
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25]"
    search-placeholder="Cari kode, penghuni, atau kamar..."
    info-label="kontrak"
    :filters="[
        'all' => 'Semua (' . $rows->count() . ')',
        'scheduled' => 'Terjadwal (' . $jumlahTerjadwal . ')',
    ]">

    <x-slot:head>
        <tr>
            <th scope="col">Penghuni</th>
            <th scope="col">Kamar</th>
            <th scope="col">Periode</th>

            <th scope="col" class="ui-cell-num">
                Deposit
            </th>

            <th scope="col">Status Kontrak</th>

            <th scope="col" class="ui-cell-end">
                Aksi
            </th>
        </tr>
    </x-slot:head>

    @forelse ($rows as $s)
        <tr data-tags="{{ $s['tags'] }}">

            <td>
                <p class="font-semibold leading-tight">
                    {{ $s['penghuni'] }}
                </p>

                <p class="ui-caption ui-num">
                    {{ $s['kode'] }}
                </p>
            </td>

            <td data-label="Kamar">
                <a
                    href="{{ route('kamar.show', $s['kamar']) }}"
                    class="ui-link">

                    Kamar {{ $s['kamar'] }}
                </a>
            </td>

            <td data-label="Periode" class="ui-num">
                {{ $s['periode'] }}
            </td>

            <td
                data-label="Deposit"
                class="ui-cell-num font-semibold">

                {{ $s['deposit'] }}
            </td>

            <td data-label="Status Kontrak">
                <span class="ui-caption font-semibold">
                    {{ $s['status_label'] }}
                </span>
            </td>

            <td class="ui-cell-end">
                <span class="ui-caption">
                    Inspeksi belum aktif
                </span>
            </td>

        </tr>
    @empty
        <tr>
            <td colspan="6" class="py-8 text-center">

                <p class="font-semibold">
                    Belum ada kontrak sewa
                </p>

                <p class="ui-caption">
                    Klik Buat Kontrak untuk
                    menambahkan kontrak pertama.
                </p>

            </td>
        </tr>
    @endforelse

</x-glass-table>

{{-- MODAL PEMBUATAN KONTRAK --}}
<x-glass-modal
    id="modal-tambah-sewa"
    title="Buat Kontrak Sewa"
    description="Pilih penghuni dan kamar, lalu tentukan periode serta nominal deposit."
    :open="$reopenModal">

    <form
        method="POST"
        action="{{ route('sewa.store') }}"
        class="ui-modal-form"
        data-submit-once>

        @csrf

        <div class="ui-form-grid">

            {{-- DROPDOWN PENGHUNI --}}
            <div class="ui-field">

                <label
                    for="tenant_id"
                    class="block mb-2 font-medium">
                    Nama Penghuni
                </label>

                <select
                    id="tenant_id"
                    name="tenant_id"
                    class="rental-select"
                    required
                    aria-invalid="{{ $errors->has('tenant_id') ? 'true' : 'false' }}">

                    <option value="">
                        Pilih Penghuni
                    </option>

                    @foreach ($tenants as $tenant)
                        <option
                            value="{{ $tenant->id }}"
                            @selected(old('tenant_id') == $tenant->id)>

                            {{ $tenant->name }} — {{ $tenant->email }}

                        </option>
                    @endforeach

                </select>

                @error('tenant_id')
                    <p class="rental-field-error">
                        {{ $message }}
                    </p>
                @enderror

            </div>

            {{-- DROPDOWN KAMAR --}}
            <div class="ui-field">

                <label
                    for="room_id"
                    class="block mb-2 font-medium">
                    Nomor Kamar
                </label>

                <select
                    id="room_id"
                    name="room_id"
                    class="rental-select"
                    required
                    aria-invalid="{{ $errors->has('room_id') ? 'true' : 'false' }}">

                    <option value="">
                        Pilih Kamar
                    </option>

                    @foreach ($rooms as $room)
                        <option
                            value="{{ $room->id }}"
                            @selected(old('room_id') == $room->id)>

                            Kamar {{ $room->room_number }}

                        </option>
                    @endforeach

                </select>

                @error('room_id')
                    <p class="rental-field-error">
                        {{ $message }}
                    </p>
                @enderror

            </div>

            {{-- TANGGAL MULAI --}}
            <div class="ui-field">

                <x-glass-input
                    label="Tanggal Mulai Sewa"
                    id="start_date"
                    name="start_date"
                    type="date"
                    :value="old('start_date')"
                    required />

                @error('start_date')
                    <p class="rental-field-error">
                        {{ $message }}
                    </p>
                @enderror

            </div>

            {{-- TANGGAL SELESAI --}}
            <div class="ui-field">

                <x-glass-input
                    label="Tanggal Selesai Sewa (Opsional)"
                    id="end_date"
                    name="end_date"
                    type="date"
                    :value="old('end_date')" />

                @error('end_date')
                    <p class="rental-field-error">
                        {{ $message }}
                    </p>
                @enderror

            </div>

            {{-- NOMINAL DEPOSIT --}}
            <div class="ui-field">

                <x-glass-input
                    label="Nominal Deposit (Rp)"
                    id="deposit_amount"
                    name="deposit_amount"
                    type="number"
                    :value="old('deposit_amount', 500000)"
                    required
                    min="0"
                    step="1"
                    inputmode="numeric" />

                <p class="ui-hint">
                    Masukkan angka tanpa titik.
                </p>

                @error('deposit_amount')
                    <p class="rental-field-error">
                        {{ $message }}
                    </p>
                @enderror

            </div>

        </div>

        {{-- TOMBOL MODAL --}}
        <div class="ui-modal-footer">

            <x-glass-button
                type="button"
                variant="secondary"
                :block="false"
                data-modal-close>
                Batal
            </x-glass-button>

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false">

                Simpan Kontrak

                <span
                    class="material-symbols-outlined"
                    aria-hidden="true">
                    save
                </span>

            </x-glass-button>

        </div>
    </form>

</x-glass-modal>
@endsection
