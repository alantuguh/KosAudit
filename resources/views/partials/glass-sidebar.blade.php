@php
    $user = auth()->user();
@endphp

{{--
    KosAudit — Sidebar klasik: brand, kartu properti, dan navigasi.
    Identitas akun, tema, dan tombol keluar ada di menu akun header.
--}}

<div class="ui-sidebar-backdrop" data-sidebar-close></div>

<aside id="app-sidebar" class="ui-glass ui-glass-subtle ui-sidebar" aria-label="Navigasi utama">

    <div class="ui-sidebar-brand">
        <span class="ui-icon-tile ui-tone-brand">
            <span class="material-symbols-outlined" aria-hidden="true">verified_user</span>
        </span>

        <div class="ui-sidebar-label">
            <p class="ui-sidebar-title">KosAudit</p>
            <p class="ui-eyebrow">Asset &amp; Audit</p>
        </div>
    </div>

    @if ($user->isOwner())
    <div class="ui-sidebar-property">
        <a href="{{ route('kamar.index') }}" class="ui-inset ui-property" title="{{ $shell->propertyName() }}">
            <span class="material-symbols-outlined" aria-hidden="true">apartment</span>

            <div class="ui-sidebar-label min-w-0">
                <p class="ui-user-name truncate">{{ $shell->propertyName() }}</p>
                <p class="ui-caption">Properti aktif • {{ $shell->totalRooms() }} kamar</p>
            </div>
        </a>
    </div>
    @endif

    <nav class="ui-sidebar-nav">
        @if ($user->isOwner())
        <x-glass-nav-item :href="route('dashboard')" icon="space_dashboard" :active="request()->routeIs('dashboard')">
            Dashboard
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('kamar.index')" icon="meeting_room" :active="request()->routeIs('kamar.*')">
            Data Kamar
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('penghuni.index')" icon="group" :active="request()->routeIs('penghuni.*')">
            Penghuni
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('sewa.index')" icon="receipt_long" :active="request()->routeIs('sewa.*')">
            Kontrak Sewa
        </x-glass-nav-item>

        <div class="ui-nav-section">
            <span class="ui-eyebrow">Audit &amp; Inspeksi</span>
        </div>

        <x-glass-nav-item
            :href="route('inspeksi.index')"
            icon="assignment_turned_in"
            :active="request()->routeIs('inspeksi.index', 'inspeksi.create', 'inspeksi.checkin.*', 'inspeksi.checkout.*', 'inspeksi.evidence.*', 'inspeksi.bast')">
            Daftar Inspeksi
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('inspeksi.komparasi')" icon="inventory_2" :active="request()->routeIs('inspeksi.komparasi*')">
            Komparasi Inspeksi
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('deposit.perhitungan')" icon="account_balance_wallet" :active="request()->routeIs('deposit.*')">
            Audit Deposit
        </x-glass-nav-item>
        @endif

        @if ($user->isTenant())
        <div class="ui-nav-section">
            <span class="ui-eyebrow">Portal Penghuni</span>
        </div>

        <x-glass-nav-item :href="route('portal.dashboard')" icon="person_pin" :active="request()->routeIs('portal.dashboard', 'portal.bast')">
            Dashboard Penghuni
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('deposit.tenant.index')" icon="account_balance_wallet" :active="request()->routeIs('deposit.tenant.*')">
            Deposit Saya
        </x-glass-nav-item>

        <x-glass-nav-item :href="route('mobile.beranda')" icon="smartphone">
            Tampilan Mobile
        </x-glass-nav-item>
        @endif
    </nav>

</aside>
