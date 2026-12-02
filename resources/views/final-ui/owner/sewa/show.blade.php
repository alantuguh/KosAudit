@extends('layouts.glass')
@section('title', 'Detail Kontrak Sewa')
@section('content')
@include('final-ui.styles')
@php
    $status = $rental->status;
    $checkIn = $inspections->get('check_in');
    $checkOut = $inspections->get('check_out');
    $inspectionLabel = fn ($inspection): string => match (true) {
        $inspection === null => 'Belum dilakukan',
        $inspection->status === 'completed' => 'Final',
        default => 'Draft',
    };
    $depositLabels = [
        'draft' => 'Draft Owner',
        'awaiting_tenant' => 'Menunggu Penghuni',
        'disputed' => 'Keberatan',
        'approved' => 'Disetujui',
        'paid' => 'Sudah Ditransfer',
    ];
    $endReached = $rental->end_date !== null
        && $rental->end_date->toDateString() <= now('Asia/Jakarta')->toDateString();
@endphp
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Kontrak & Deposit" :title="'Kontrak ' . $rental->rental_code" description="Data kontrak, status inspeksi, dan status deposit.">
        <x-slot:breadcrumb>
            <a href="{{ route('sewa.index') }}">Kontrak Sewa</a> / <span>Detail</span>
        </x-slot:breadcrumb>
    </x-glass-page-header>

    @if(session('success'))<div class="fi-panel" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="fi-alert" role="alert">{{ $errors->first() }}</div>@endif

    <div class="fi-main-grid">
        <section class="fi-panel space-y-4" aria-labelledby="kontrak-heading">
            <div class="fi-actions" style="justify-content:space-between">
                <h2 id="kontrak-heading" class="fi-heading">Data Kontrak</h2>
                <span class="fi-tag {{ in_array($status->value, ['active', 'completed'], true) ? 'fi-tag-success' : ($status->value === 'cancelled' ? 'fi-tag-warn' : '') }}">{{ $status->label() }}</span>
            </div>
            <dl class="fi-dl">
                <dt>Penghuni</dt>
                <dd>
                    @if($rental->tenant && ! $rental->tenant->trashed())
                        <a class="fi-link" style="padding:.25rem .55rem" href="{{ route('penghuni.show', $rental->tenant) }}">{{ $rental->tenant->name }}</a>
                    @else
                        {{ $rental->tenant?->name ?? '-' }}
                    @endif
                </dd>
                <dt>Kamar</dt><dd>Kamar {{ $rental->room?->room_number ?? '-' }} @if($rental->room)<span class="fi-muted">· {{ $rental->room->type }}</span>@endif</dd>
                <dt>Tanggal mulai</dt><dd>{{ $rental->start_date->format('d/m/Y') }}</dd>
                <dt>Tanggal selesai</dt><dd>{{ $rental->end_date?->format('d/m/Y') ?? 'Terbuka' }}</dd>
                <dt>Deposit awal</dt><dd>Rp{{ number_format($rental->deposit_amount, 0, ',', '.') }}</dd>
                @if($rental->actual_checkin_at)
                    <dt>Check-in</dt><dd>{{ $rental->actual_checkin_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</dd>
                @endif
                @if($rental->actual_checkout_at)
                    <dt>Check-out</dt><dd>{{ $rental->actual_checkout_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</dd>
                @endif
                @if($rental->cancelled_at)
                    <dt>Dibatalkan</dt><dd>{{ $rental->cancelled_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</dd>
                @endif
                <dt>Catatan</dt><dd style="white-space:pre-line">{{ $rental->notes ?: '-' }}</dd>
            </dl>
            <div class="fi-actions">
                @if($editable)
                    <a class="fi-btn fi-btn-primary" href="{{ route('sewa.edit', $rental) }}">Ubah Kontrak</a>
                @endif
                <a class="fi-link" href="{{ route('sewa.index', in_array($status->value, ['completed', 'cancelled'], true) ? ['tab' => 'riwayat'] : []) }}">Kembali</a>
            </div>
        </section>

        <section class="fi-panel space-y-4" aria-labelledby="proses-heading">
            <h2 id="proses-heading" class="fi-heading">Proses Inspeksi &amp; Deposit</h2>
            <dl class="fi-dl">
                <dt>Check-in</dt><dd>{{ $inspectionLabel($checkIn) }}</dd>
                <dt>Check-out</dt><dd>{{ $inspectionLabel($checkOut) }}</dd>
                <dt>Deposit</dt>
                <dd>
                    @if($depositCase)
                        {{ $depositLabels[$depositCase->status] ?? ucfirst($depositCase->status) }}
                        <p class="fi-muted">Potongan Rp{{ number_format($depositCase->deduction_total, 0, ',', '.') }} · Dikembalikan Rp{{ number_format($depositCase->refund_amount, 0, ',', '.') }}</p>
                    @else
                        <span class="fi-muted">Belum diaudit</span>
                    @endif
                </dd>
            </dl>
            <div class="fi-actions">
                @if($status->value === 'scheduled' && $checkIn === null)
                    <a class="fi-btn fi-btn-primary" href="{{ route('inspeksi.checkin.create', $rental) }}">Mulai Check-in</a>
                @elseif($status->value === 'active' && $endReached)
                    <a class="fi-btn fi-btn-primary" href="{{ route('inspeksi.checkout.create', $rental) }}">{{ $checkOut ? 'Lanjutkan Check-out' : 'Mulai Check-out' }}</a>
                @endif
                @if($checkIn?->status === 'completed' && $checkOut?->status === 'completed')
                    <a class="fi-link" href="{{ route('inspeksi.komparasi.show', $rental) }}">Komparasi</a>
                    <a class="fi-link" href="{{ route('deposit.audit.show', $rental) }}">Audit Deposit</a>
                @endif
            </div>
            @if($status->value === 'active' && ! $endReached)
                <p class="fi-muted">Check-out tersedia mulai tanggal selesai sewa.</p>
            @endif
        </section>
    </div>

    @if($editable)
        <section class="fi-panel space-y-3" aria-labelledby="batal-heading">
            <h2 id="batal-heading" class="fi-heading">Batalkan Kontrak</h2>
            <p class="fi-muted">Kontrak Terjadwal dapat dibatalkan sebelum Check-in. Status kamar tidak berubah karena kamar masih Kosong.</p>
            <form action="{{ route('sewa.cancel', $rental) }}" method="POST" class="space-y-3"
                  onsubmit="return confirm(@js('Batalkan kontrak ' . $rental->rental_code . '? Tindakan ini tidak dapat diurungkan.'))">
                @csrf
                <label class="fi-field">Alasan pembatalan (opsional)
                    <textarea class="fi-input" name="reason" rows="2" maxlength="500"
                              @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                    @error('reason')<span id="reason-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <button type="submit" class="fi-btn fi-btn-danger">Batalkan Kontrak</button>
            </form>
        </section>
    @endif
</div>
@endsection
