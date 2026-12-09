@extends($mobile ? 'layouts.glass-mobile' : 'layouts.glass')

@section('title', 'Profil Saya')

@section('content')
@php
    $peran = $user->isOwner() ? 'Pemilik Kos' : 'Penghuni';
@endphp

<x-glass-page-header
    eyebrow="Akun"
    title="Profil Saya"
    description="Kelola nama, nomor HP, dan password akun Anda. Perubahan hanya berlaku untuk akun Anda sendiri." />

<div @class(['grid grid-cols-1 items-start gap-6', 'xl:grid-cols-2' => ! $mobile])>
    {{-- Data profil --}}
    <x-glass-card level="subtle" class="space-y-5 p-6">
        <div class="flex items-center gap-4">
            <x-glass-avatar :name="$user->name" />
            <div class="min-w-0">
                <p class="font-semibold leading-tight">{{ $user->name }}</p>
                <p class="ui-caption truncate">{{ $peran }} • {{ $user->email }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('profil.update') }}" class="space-y-4" data-submit-once novalidate>
            @csrf
            @method('PUT')

            <x-glass-input label="Nama lengkap" id="name" name="name" :value="old('name', $user->name)" required maxlength="255" autocomplete="name" />

            <div class="ui-field">
                <x-glass-input label="Nomor HP / WhatsApp{{ $user->isOwner() ? ' (opsional)' : '' }}" id="phone" name="phone" type="tel"
                    :value="old('phone', $user->phone)" inputmode="tel" autocomplete="tel" placeholder="081234567890" />
                <p class="ui-hint">
                    {{ $user->isOwner() ? 'Ditampilkan ke Penghuni sebagai kontak WhatsApp pengelola.' : 'Dipakai pengelola untuk menghubungi Anda lewat WhatsApp.' }}
                </p>
            </div>

            <div class="ui-field">
                <x-glass-input label="Email" id="email" :value="$user->email" disabled />
                <p class="ui-hint">Email dipakai untuk masuk dan tidak dapat diubah di sini.{{ $user->isTenant() ? ' Hubungi pengelola bila perlu diganti.' : '' }}</p>
            </div>

            <div class="flex justify-end">
                <x-glass-button type="submit" variant="primary" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">save</span>
                    Simpan Profil
                </x-glass-button>
            </div>
        </form>
    </x-glass-card>

    {{-- Ganti password --}}
    <x-glass-card level="subtle" class="space-y-5 p-6">
        <div class="space-y-1">
            <h2 class="ui-heading-md">Ganti Password</h2>
            <p class="ui-caption">Setelah diganti, akun Anda otomatis keluar dari perangkat lain. Perangkat ini tetap masuk.</p>
        </div>

        <form method="POST" action="{{ route('profil.password') }}" class="space-y-4" data-submit-once novalidate>
            @csrf
            @method('PUT')

            <x-glass-input label="Password lama" id="current_password" name="current_password" type="password" required autocomplete="current-password" />
            <div class="ui-field">
                <x-glass-input label="Password baru" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" />
                <p class="ui-hint">Minimal 8 karakter dan berbeda dari password lama.</p>
            </div>
            <x-glass-input label="Ulangi password baru" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" />

            <div class="flex justify-end">
                <x-glass-button type="submit" variant="primary" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>
                    Ganti Password
                </x-glass-button>
            </div>
        </form>
    </x-glass-card>
</div>

@if ($mobile)
<form method="POST" action="{{ route('logout') }}" class="mt-6">
    @csrf
    <x-glass-button type="submit" variant="secondary">
        <span class="material-symbols-outlined" aria-hidden="true">logout</span>
        Keluar dari Akun
    </x-glass-button>
</form>
@endif
@endsection
