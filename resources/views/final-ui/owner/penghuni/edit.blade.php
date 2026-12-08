@extends('layouts.glass')

@section('title', 'Ubah Data Penghuni')

@section('content')
@php
    $bankFields = ['bank_name', 'bank_account_number', 'bank_account_holder'];
    $bankForm = old('_form') === 'bank';
@endphp

<x-glass-page-header
    eyebrow="Manajemen Penghuni"
    title="Ubah Data Penghuni"
    :description="'Perbarui kontak ' . $tenant->name . '. Kata sandi dikelola sendiri oleh penghuni melalui tautan aktivasi.'">
    <x-slot:breadcrumb>
        <a href="{{ route('penghuni.index') }}">Data Penghuni</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <a href="{{ route('penghuni.show', $tenant) }}">{{ $tenant->name }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Ubah</span>
    </x-slot:breadcrumb>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <x-glass-card level="subtle" class="space-y-4 p-6 xl:col-span-2">
        <h2 class="ui-heading-md">Profil &amp; Kontak</h2>

        <form action="{{ route('penghuni.update', $tenant) }}" method="POST" class="ui-modal-form" novalidate data-submit-once>
            @csrf
            @method('PUT')

            <x-glass-input label="Nama lengkap" id="name" name="name" required maxlength="255" autocomplete="name"
                :value="old('name', $tenant->name)" :error="$bankForm ? null : $errors->first('name')" />

            <div class="ui-form-grid">
                <x-glass-input label="Email" id="email" name="email" type="email" required maxlength="255" autocomplete="email"
                    :value="old('email', $tenant->email)" :error="$bankForm ? null : $errors->first('email')" />

                <x-glass-input label="Nomor WhatsApp" id="phone" name="phone" required inputmode="tel" placeholder="081234567890"
                    :value="old('phone', $tenant->phone)" :error="$bankForm ? null : $errors->first('phone')" />
            </div>

            @unless ($tenant->activated_at)
            <p class="ui-caption">Penghuni belum aktivasi. Jika email diubah, kirim ulang undangan dari halaman detail.</p>
            @endunless

            <div class="flex flex-wrap justify-end gap-3 pt-2">
                <x-glass-button :href="route('penghuni.show', $tenant)" variant="secondary" :block="false">Batal</x-glass-button>
                <x-glass-button type="submit" variant="primary" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">save</span>
                    Simpan Perubahan
                </x-glass-button>
            </div>
        </form>
    </x-glass-card>

    <x-glass-card level="subtle" class="space-y-4 p-6">
        <div class="space-y-1">
            <h2 class="ui-heading-md">Rekening Pengembalian</h2>
            <p class="ui-caption">Dipakai saat mencatat transfer pengembalian deposit.</p>
        </div>

        <form action="{{ route('penghuni.bank.update', ['tenant' => $tenant->id]) }}" method="POST" class="ui-modal-form" data-submit-once>
            @csrf
            <input type="hidden" name="_form" value="bank">

            <x-glass-input label="Nama Bank" id="bank_name" name="bank_name" required maxlength="50" list="bank-list" placeholder="BCA / BRI / Mandiri"
                :value="$bankForm ? old('bank_name') : $tenant->bank_name" :error="$bankForm ? $errors->first('bank_name') : null" />
            <x-glass-input label="Nomor Rekening" id="bank_account_number" name="bank_account_number" required inputmode="numeric" maxlength="30"
                :value="$bankForm ? old('bank_account_number') : $tenant->bank_account_number" :error="$bankForm ? $errors->first('bank_account_number') : null" />
            <x-glass-input label="Atas Nama" id="bank_account_holder" name="bank_account_holder" maxlength="100"
                :value="$bankForm ? old('bank_account_holder') : $tenant->bank_account_holder" />

            <x-glass-button type="submit" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Rekening
            </x-glass-button>
        </form>
    </x-glass-card>
</div>

@include('partials.bank-datalist')
@endsection
