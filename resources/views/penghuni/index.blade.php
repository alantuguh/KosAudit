
@extends('layouts.glass')

@section('title', 'Data Penghuni')

@section('content')
@php
    // Format nomor WhatsApp Indonesia.
    $waLink = function (?string $phone) {
        if (! $phone || ! preg_match(
            '/^(\+62|62|0)8[0-9]{7,12}$/',
            $phone
        )) {
            return null;
        }

        return 'https://wa.me/' . preg_replace(
            '/^(\+62|0)/',
            '62',
            $phone
        );
    };

    // Buka kembali modal jika pendaftaran gagal.
    $reopenModal = $errors->hasAny([
        'name',
        'email',
        'phone',
    ]);
@endphp

{{-- Notifikasi kirim ulang undangan --}}
@if (session('invitation_success'))
    <x-glass-alert type="success" title="Berhasil">
        {{ session('invitation_success') }}
    </x-glass-alert>
@endif

{{-- Validasi pengiriman ulang --}}
@error('invitation')
    <div
        class="ui-inset mb-4 border border-red-500/50 p-4"
        role="alert">
        <p class="text-sm text-red-600 dark:text-red-300">
            {{ $message }}
        </p>
    </div>
@enderror

{{-- Header halaman --}}
<x-glass-page-header
    eyebrow="Manajemen Penghuni"
    title="Data Penghuni"
    description="Kelola akun penghuni, aktivasi akun, kontak WhatsApp, dan data pengembalian deposit.">

    <x-slot:actions>
        <x-glass-button
            type="button"
            variant="primary"
            :block="false"
            data-modal-open="modal-tambah-penghuni">

            <span
                class="material-symbols-outlined"
                aria-hidden="true">
                person_add
            </span>

            Undang Penghuni
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

{{-- Daftar penghuni --}}
@if ($penghuniList->isEmpty())

    <x-glass-empty-state
        icon="group"
        title="Belum ada penghuni terdaftar">

        Undang penghuni baru agar mereka dapat
        mengaktifkan akun dan mengakses portal penghuni.

        <x-slot:actions>
            <x-glass-button
                type="button"
                variant="primary"
                :block="false"
                data-modal-open="modal-tambah-penghuni">

                Undang Penghuni Pertama
            </x-glass-button>
        </x-slot:actions>
    </x-glass-empty-state>

@else

    <x-glass-table
        id="penghuni-table"
        :stack="true"
        :per-page="10"
        :per-page-options="[10, 25, 50]"
        search-placeholder="Cari nama, email, atau nomor HP..."
        info-label="penghuni">

        <x-slot:head>
            <tr>
                <th scope="col">Penghuni</th>
                <th scope="col">Kamar</th>
                <th scope="col">WhatsApp</th>
                <th scope="col">Rekening</th>
                <th scope="col">Status Kontrak</th>
                <th scope="col">Akun & Aktivasi</th>
            </tr>
        </x-slot:head>

        @foreach ($penghuniList as $p)
            @php
                $wa = $waLink($p['telepon']);
            @endphp

            <tr>
                {{-- Nama dan email --}}
                <td>
                    <p class="font-semibold leading-tight">
                        {{ $p['nama'] }}
                    </p>

                    <p class="ui-caption">
                        {{ $p['email'] }}
                    </p>
                </td>

                {{-- Kamar --}}
                <td data-label="Kamar">
                    @if ($p['kamar'])
                        <a
                            href="{{ route('kamar.show', $p['kamar']) }}"
                            class="ui-link">

                            Kamar {{ $p['kamar'] }}
                        </a>
                    @else
                        <span class="ui-text-muted">
                            Belum ditetapkan
                        </span>
                    @endif
                </td>

                {{-- WhatsApp --}}
                <td data-label="WhatsApp" class="ui-num">
                    @if ($wa)
                        <a
                            href="{{ $wa }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="ui-link">

                            {{ $p['telepon'] }}

                            <span class="sr-only">
                                (buka WhatsApp di tab baru)
                            </span>
                        </a>
                    @else
                        <span class="ui-text-muted">
                            {{ $p['telepon'] }}
                        </span>
                    @endif
                </td>

                {{-- Rekening --}}
                <td data-label="Rekening">
                    <span @class([
                        'ui-text-muted' =>
                            $p['rekening'] === 'Belum dicatat'
                    ])>
                        {{ $p['rekening'] }}
                    </span>
                </td>

                {{-- Status kontrak --}}
                <td data-label="Status Kontrak">
                    <x-glass-badge :status="$p['status']" />
                </td>

                {{-- Status akun dan aksi undangan --}}
                <td data-label="Akun & Aktivasi">

                    @include(
                        'penghuni.partials.undangan-aktivasi',
                        ['tenant' => $p]
                    )

                </td>
            </tr>
        @endforeach
    </x-glass-table>

@endif

{{-- Modal undang penghuni --}}
<x-glass-modal
    id="modal-tambah-penghuni"
    title="Undang Penghuni"
    description="Penghuni membuat password sendiri melalui email aktivasi."
    :open="$reopenModal">

    <form
        method="POST"
        action="{{ route('penghuni.store') }}"
        class="ui-modal-form"
        data-submit-once>

        @csrf

        <x-glass-input
            label="Nama Lengkap"
            id="name"
            name="name"
            :value="old('name')"
            required
            maxlength="255"
            autocomplete="off"
            placeholder="Contoh: Nabila Salma" />

        <div class="ui-form-grid">

            <x-glass-input
                label="Email Akun"
                id="email"
                name="email"
                type="email"
                :value="old('email')"
                required
                maxlength="255"
                autocomplete="off"
                placeholder="nama@email.com" />

            <div class="ui-field">

                <x-glass-input
                    label="Nomor WhatsApp"
                    id="phone"
                    name="phone"
                    type="tel"
                    :value="old('phone')"
                    required
                    inputmode="tel"
                    pattern="(\+62|62|0)8[0-9]{7,12}"
                    title="Nomor HP Indonesia"
                    placeholder="081234567890" />

                <p class="ui-hint">
                    Diawali 08, 628, atau +628.
                </p>
            </div>
        </div>

        {{-- Informasi aktivasi --}}
        <div class="ui-inset space-y-2">

            <p class="text-sm font-semibold">
                Aktivasi Akun Penghuni
            </p>

            <p class="ui-caption">
                Penghuni akan menerima undangan
                aktivasi melalui email dan membuat
                password sendiri.
            </p>

            <p class="ui-caption">
                Tautan aktivasi berlaku selama
                48 jam dan hanya dapat digunakan
                satu kali.
            </p>

        </div>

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

                <span
                    class="material-symbols-outlined"
                    aria-hidden="true">
                    send
                </span>

                Buat Akun & Kirim Undangan
            </x-glass-button>
        </div>

    </form>
</x-glass-modal>
@endsection
