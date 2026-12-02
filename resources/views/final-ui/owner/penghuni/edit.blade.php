@extends('layouts.glass')
@section('title', 'Ubah Data Penghuni')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Manajemen Penghuni" title="Ubah Data Penghuni" :description="'Perbarui kontak ' . $tenant->name . '. Kata sandi dikelola sendiri oleh penghuni melalui tautan aktivasi.'">
        <x-slot:breadcrumb>
            <a href="{{ route('penghuni.index') }}">Data Penghuni</a> /
            <a href="{{ route('penghuni.show', $tenant) }}">{{ $tenant->name }}</a> / <span>Ubah</span>
        </x-slot:breadcrumb>
    </x-glass-page-header>

    @if($errors->any())
        <div class="fi-alert" role="alert">Periksa kembali isian yang ditandai.</div>
    @endif

    <section class="fi-panel">
        <form action="{{ route('penghuni.update', $tenant) }}" method="POST" class="space-y-4" novalidate>
            @csrf
            @method('PUT')
            <div class="fi-form-grid">
                <label class="fi-field">Nama lengkap
                    <input class="fi-input" name="name" required maxlength="255" autocomplete="name"
                           value="{{ old('name', $tenant->name) }}"
                           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<span id="name-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Email
                    <input class="fi-input" type="email" name="email" required maxlength="255" autocomplete="email"
                           value="{{ old('email', $tenant->email) }}"
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<span id="email-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Nomor WhatsApp
                    <input class="fi-input" name="phone" required inputmode="tel" placeholder="081234567890"
                           value="{{ old('phone', $tenant->phone) }}"
                           @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                    @error('phone')<span id="phone-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
            </div>
            @unless($tenant->activated_at)
                <p class="fi-muted">Penghuni belum aktivasi. Jika email diubah, kirim ulang undangan dari halaman detail.</p>
            @endunless
            <div class="fi-actions">
                <button type="submit" class="fi-btn fi-btn-primary">Simpan Perubahan</button>
                <a class="fi-link" href="{{ route('penghuni.show', $tenant) }}">Batal</a>
            </div>
        </form>
    </section>
</div>
@endsection
