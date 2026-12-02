
@php
    $user = auth()->user();
@endphp

{{--
    KosAudit — Sidebar Navigation
    Owner dan Tenant memiliki menu berbeda.
--}}

<div
    class="ui-sidebar-backdrop"
    data-sidebar-close>
</div>

<x-glass-card
    as="aside"
    level="premium"
    id="app-sidebar"
    class="ui-sidebar"
    aria-label="Navigasi utama">

    {{-- Brand --}}
    <div class="ui-sidebar-brand">

        <span class="ui-icon-tile ui-tone-brand">
            <span
                class="material-symbols-outlined"
                aria-hidden="true">
                verified_user
            </span>
        </span>

        <span class="ui-sidebar-title ui-sidebar-label">
            KosAudit
        </span>

    </div>

    <nav class="ui-sidebar-nav">

        {{-- ====================================
             OWNER NAVIGATION
             ==================================== --}}

        @if ($user->isOwner())

            <x-glass-nav-item
                :href="route('dashboard')"
                icon="space_dashboard"
                :active="request()->routeIs('dashboard')">

                Dashboard
            </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('kamar.index')"
                icon="meeting_room"
                :active="request()->routeIs('kamar.*')">

                Data Kamar
            </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('penghuni.index')"
                icon="group"
                :active="request()->routeIs('penghuni.*')">

                Penghuni
            </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('sewa.index')"
                icon="receipt_long"
                :active="request()->routeIs('sewa.*')">

                Kontrak Sewa
            </x-glass-nav-item>

            {{-- Audit --}}
            <div class="ui-nav-section">
                <span class="ui-eyebrow">
                    Audit
                </span>
            </div>

            {{-- Modul inspeksi asli --}}
            <x-glass-nav-item
                :href="route('inspeksi.index')"
                icon="assignment_turned_in"
                :active="request()->routeIs(
                    'inspeksi.index',
                    'inspeksi.checkin.*',
                    'inspeksi.evidence.*'
                )">

                Daftar Inspeksi
            </x-glass-nav-item>

            {{-- Modul ini masih pratinjau --}}
            <x-glass-nav-item
                :href="route('inspeksi.komparasi')"
                icon="compare"
                :active="request()->routeIs('inspeksi.komparasi')">

                Komparasi Inspeksi
            </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('deposit.perhitungan')"
                icon="account_balance_wallet"
                :active="request()->routeIs('deposit.*')">

                Audit Deposit
            </x-glass-nav-item>

        @endif

        {{-- ====================================
             TENANT NAVIGATION
             ==================================== --}}

        @if ($user->isTenant())
        <x-glass-nav-item :href="route('deposit.tenant.index')" icon="account_balance_wallet" :active="request()->routeIs('deposit.tenant.*')">
            Deposit Saya
        </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('portal.dashboard')"
                icon="space_dashboard"
                :active="request()->routeIs('portal.*')">

                Dashboard Penghuni
            </x-glass-nav-item>

            <x-glass-nav-item
                :href="route('mobile.beranda')"
                icon="smartphone">

                Tampilan Mobile
            </x-glass-nav-item>

        @endif

    </nav>

</x-glass-card>
