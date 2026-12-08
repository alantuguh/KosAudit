@extends('layouts.glass')

@section('title', 'Detail Penghuni')

@section('content')
@php
    use App\Support\StatusLabel;
    use App\Support\WhatsApp;

    $invitationState = match (true) {
        $tenant->activated_at !== null => ['Akun aktif', 'success', 'verified'],
        $latestInvitation === null => ['Belum ada undangan', 'warning', 'mail'],
        $latestInvitation->used_at !== null => ['Undangan sudah dipakai', 'success', 'mark_email_read'],
        $latestInvitation->revoked_at !== null => ['Undangan dicabut', 'warning', 'block'],
        $latestInvitation->expires_at?->isPast() ?? true => ['Undangan kedaluwarsa', 'warning', 'schedule'],
        default => ['Menunggu aktivasi', 'warning', 'schedule'],
    };
    $wa = WhatsApp::link($tenant->phone);
    $rekening = $tenant->maskedBankAccount();
    $fmt = fn ($d, $f = 'd M Y') => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat($f) : '—';
@endphp

<x-glass-page-header
    eyebrow="Manajemen Penghuni"
    :title="$tenant->name"
    description="Data kontak, status akun, dan kontrak penghuni dengan Owner yang sedang login.">
    <x-slot:breadcrumb>
        <a href="{{ route('penghuni.index') }}">Data Penghuni</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Detail</span>
    </x-slot:breadcrumb>

    <x-slot:actions>
        <x-glass-button :href="route('penghuni.index')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Kembali
        </x-glass-button>
        <x-glass-button :href="route('penghuni.edit', $tenant)" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">edit</span>
            Ubah Data
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <x-glass-card level="subtle" class="space-y-4 p-6 xl:col-span-2">
        <div class="flex items-center gap-3">
            <x-glass-avatar :name="$tenant->name" />
            <h2 class="ui-heading-md">Profil &amp; Kontak</h2>
        </div>

        <dl class="ui-dl">
            <div><dt>Nama lengkap</dt><dd>{{ $tenant->name }}</dd></div>
            <div><dt>Email</dt><dd>{{ $tenant->email }}</dd></div>
            <div>
                <dt>Nomor WhatsApp</dt>
                <dd class="ui-num">
                    @if ($wa)
                    <a href="{{ $wa }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5">
                        {{ $tenant->phone }}
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">open_in_new</span>
                        <span class="sr-only">(buka WhatsApp di tab baru)</span>
                    </a>
                    @else
                    {{ $tenant->phone ?: 'Tidak tercatat' }}
                    @endif
                </dd>
            </div>
            <div>
                <dt>Rekening pengembalian</dt>
                <dd class="ui-num">{{ $rekening ?? 'Belum dicatat' }}{{ $tenant->bank_account_holder ? ' • a.n. ' . $tenant->bank_account_holder : '' }}</dd>
            </div>
            <div><dt>ID akun</dt><dd class="ui-num">#{{ $tenant->id }}</dd></div>
            <div><dt>Terdaftar</dt><dd class="ui-num">{{ $fmt($tenant->created_at, 'd M Y H:i') }}</dd></div>
        </dl>
    </x-glass-card>

    <x-glass-card level="subtle" class="space-y-4 p-6">
        <div class="flex items-center justify-between gap-3">
            <h2 class="ui-heading-md">Akun Login</h2>
            <x-glass-badge :tone="$invitationState[1]" :icon="$invitationState[2]">{{ $invitationState[0] }}</x-glass-badge>
        </div>

        @if ($tenant->activated_at)
        <p class="ui-body-sm">Diaktifkan {{ $fmt($tenant->activated_at, 'd M Y H:i') }}. Kata sandi dikelola sendiri oleh penghuni.</p>
        @else
        <p class="ui-body-sm">Penghuni belum membuat kata sandi. Tautan aktivasi berlaku sekali pakai.</p>
        @if ($latestInvitation?->expires_at)
        <p class="ui-caption">Undangan terakhir berlaku hingga {{ $fmt($latestInvitation->expires_at, 'd M Y H:i') }}.</p>
        @endif
        <form action="{{ route('penghuni.invitation.resend', ['tenant' => $tenant->id]) }}" method="POST" data-submit-once>
            @csrf
            <x-glass-button type="submit" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">forward_to_inbox</span>
                Kirim Ulang Undangan
            </x-glass-button>
        </form>
        @endif

        <div class="ui-inset space-y-2">
            <p class="font-semibold">Arsipkan akun</p>
            @if ($hasRentalHistory)
            <p class="ui-caption">Akun ini memiliki riwayat kontrak sehingga tidak dapat diarsipkan.</p>
            @else
            <p class="ui-caption">Penghuni tidak dapat login lagi dan undangan yang belum dipakai dicabut.</p>
            <form action="{{ route('penghuni.destroy', $tenant) }}" method="POST" data-submit-once
                onsubmit="return confirm(@js('Arsipkan akun ' . $tenant->name . '? Penghuni tidak dapat login lagi.'))">
                @csrf
                @method('DELETE')
                <x-glass-button type="submit" variant="danger">
                    <span class="material-symbols-outlined" aria-hidden="true">archive</span>
                    Arsipkan Akun
                </x-glass-button>
            </form>
            @endif
        </div>
    </x-glass-card>
</div>

<x-glass-card level="subtle" class="ui-table-card">
    <div class="ui-table-toolbar">
        <div class="space-y-1">
            <h2 class="ui-heading-md">Kontrak Sewa</h2>
            <p class="ui-body-sm">Kontrak penghuni ini dengan Owner yang sedang login.</p>
        </div>
        <x-glass-button :href="route('sewa.index')" variant="secondary" size="sm" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">contract_edit</span>
            Buat kontrak di Kontrak Sewa
        </x-glass-button>
    </div>

    <div class="ui-table-scroll">
        <table class="ui-table ui-table-stack">
            <thead>
                <tr>
                    <th scope="col">Kode</th>
                    <th scope="col">Kamar</th>
                    <th scope="col">Periode</th>
                    <th scope="col" class="ui-cell-num">Deposit</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rentals as $rental)
                <tr>
                    <td class="ui-num font-semibold"><span class="ui-code" title="{{ $rental->rental_code }}">{{ $rental->rental_code }}</span></td>
                    <td data-label="Kamar">Kamar {{ $rental->room?->room_number ?? '-' }}</td>
                    <td data-label="Periode" class="ui-num whitespace-nowrap">{{ $fmt($rental->start_date) }} – {{ $rental->end_date ? $fmt($rental->end_date) : 'Terbuka' }}</td>
                    <td data-label="Deposit" class="ui-cell-num">{{ StatusLabel::rupiah($rental->deposit_amount) }}</td>
                    <td data-label="Status"><x-glass-badge :status="$rental->status->label()" /></td>
                    <td class="ui-cell-end">
                        <x-glass-button :href="route('sewa.show', $rental)" variant="secondary" size="sm" :block="false">Detail</x-glass-button>
                    </td>
                </tr>
                @empty
                <tr class="ui-table-empty">
                    <td colspan="6">Belum ada kontrak dengan penghuni ini.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-glass-card>
@endsection
