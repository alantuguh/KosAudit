@extends('layouts.glass')
@section('title', 'Detail Penghuni')
@section('content')
@include('final-ui.styles')
@php
    $statusLabel = fn (string $status): string => \App\Enums\RentalStatus::tryFrom($status)?->label() ?? ucfirst($status);
    $invitationState = match (true) {
        $tenant->activated_at !== null => ['Akun aktif', 'fi-tag-success'],
        $latestInvitation === null => ['Belum ada undangan', 'fi-tag-warn'],
        $latestInvitation->used_at !== null => ['Undangan sudah dipakai', 'fi-tag-success'],
        $latestInvitation->revoked_at !== null => ['Undangan dicabut', 'fi-tag-warn'],
        $latestInvitation->expires_at?->isPast() ?? true => ['Undangan kedaluwarsa', 'fi-tag-warn'],
        default => ['Menunggu aktivasi', 'fi-tag-warn'],
    };
@endphp
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Manajemen Penghuni" :title="$tenant->name" description="Data kontak, status akun, dan kontrak penghuni dengan Owner yang sedang login.">
        <x-slot:breadcrumb>
            <a href="{{ route('penghuni.index') }}">Data Penghuni</a> / <span>Detail</span>
        </x-slot:breadcrumb>
    </x-glass-page-header>

    @if(session('success'))<div class="fi-panel" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="fi-alert" role="alert">{{ $errors->first() }}</div>@endif

    <div class="fi-main-grid">
        <section class="fi-panel space-y-4" aria-labelledby="profil-heading">
            <h2 id="profil-heading" class="fi-heading">Profil &amp; Kontak</h2>
            <dl class="fi-dl">
                <dt>Nama lengkap</dt><dd>{{ $tenant->name }}</dd>
                <dt>Email</dt><dd>{{ $tenant->email }}</dd>
                <dt>Nomor WhatsApp</dt>
                <dd>
                    @if($tenant->phone)
                        {{ $tenant->phone }}
                        @php $wa = preg_replace('/^0/', '62', preg_replace('/\D/', '', $tenant->phone)); @endphp
                        <a class="fi-link" style="margin-left:.4rem;padding:.25rem .55rem" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
                    @else
                        <span class="fi-muted">Tidak tercatat</span>
                    @endif
                </dd>
                <dt>ID akun</dt><dd>#{{ $tenant->id }}</dd>
                <dt>Terdaftar</dt><dd>{{ $tenant->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }}</dd>
            </dl>
            <div class="fi-actions">
                <a class="fi-btn fi-btn-primary" href="{{ route('penghuni.edit', $tenant) }}">Ubah Data</a>
                <a class="fi-link" href="{{ route('penghuni.index') }}">Kembali</a>
            </div>
        </section>

        <section class="fi-panel space-y-4" aria-labelledby="akun-heading">
            <h2 id="akun-heading" class="fi-heading">Akun Login</h2>
            <p><span class="fi-tag {{ $invitationState[1] }}">{{ $invitationState[0] }}</span></p>
            @if($tenant->activated_at)
                <p class="fi-muted">Diaktifkan {{ $tenant->activated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}. Kata sandi dikelola sendiri oleh penghuni.</p>
            @else
                <p class="fi-muted">Penghuni belum membuat kata sandi. Tautan aktivasi berlaku sekali pakai.</p>
                @if($latestInvitation?->expires_at)
                    <p class="fi-muted">Undangan terakhir berlaku hingga {{ $latestInvitation->expires_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}.</p>
                @endif
                <form action="{{ route('penghuni.invitation.resend', ['tenant' => $tenant->id]) }}" method="POST">
                    @csrf
                    <button type="submit" class="fi-btn">Kirim Ulang Undangan</button>
                </form>
            @endif

            <div style="border-top:1px solid var(--fi-line);padding-top:1rem" class="space-y-2">
                <h3 class="fi-label">Arsipkan akun</h3>
                @if($hasRentalHistory)
                    <p class="fi-muted">Akun ini memiliki riwayat kontrak sehingga tidak dapat diarsipkan.</p>
                @else
                    <form action="{{ route('penghuni.destroy', $tenant) }}" method="POST"
                          onsubmit="return confirm(@js('Arsipkan akun ' . $tenant->name . '? Penghuni tidak dapat login lagi.'))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="fi-btn fi-btn-danger">Arsipkan Akun</button>
                    </form>
                @endif
            </div>
        </section>
    </div>

    <section class="fi-panel space-y-4" aria-labelledby="kontrak-heading">
        <div class="fi-actions" style="justify-content:space-between">
            <h2 id="kontrak-heading" class="fi-heading">Kontrak Sewa</h2>
            <a class="fi-link" href="{{ route('sewa.index') }}">Buat kontrak di Kontrak Sewa</a>
        </div>
        <div class="fi-table-scroll"><table class="fi-table">
            <thead><tr><th>Kode</th><th>Kamar</th><th>Periode</th><th>Deposit</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($rentals as $rental)
                <tr>
                    <td><strong>{{ $rental->rental_code }}</strong></td>
                    <td>Kamar {{ $rental->room?->room_number ?? '-' }}</td>
                    <td>{{ $rental->start_date->format('d/m/Y') }} – {{ $rental->end_date?->format('d/m/Y') ?? 'Terbuka' }}</td>
                    <td>Rp{{ number_format($rental->deposit_amount, 0, ',', '.') }}</td>
                    <td><span class="fi-tag">{{ $rental->status->label() }}</span></td>
                    <td><a class="fi-link" href="{{ route('sewa.show', $rental) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="fi-empty">Belum ada kontrak dengan penghuni ini.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</div>
@endsection
