@extends('layouts.glass')
@section('title', 'Dashboard Penghuni')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Portal Penghuni" title="Halo, {{ $tenant->name }}" description="Informasi kontrak, hasil pemeriksaan final, dan deposit dari akun Anda sendiri." />
    <div class="fi-actions"><a class="fi-link" href="{{ route('mobile.beranda') }}">Tampilan Mobile</a><a class="fi-btn fi-btn-primary" href="{{ route('deposit.tenant.index') }}">Deposit Saya</a></div>
    @if(!$rental)
        <section class="fi-panel fi-empty"><h2 class="fi-heading">Belum Ada Kontrak Sewa</h2><p>Belum ada kontrak yang terhubung dengan akun Anda. Hubungi pemilik kos apabila Anda sudah terdaftar.</p></section>
    @else
        <div class="fi-main-grid">
            <div class="space-y-4">
                <section class="fi-panel space-y-3">
                    <h2 class="fi-heading">Informasi Sewa</h2>
                    <p class="fi-muted">{{ $rental->rental_code }}</p>
                    <div class="fi-item"><strong>Kamar</strong><p>Kamar {{ $rental->room_number }} · {{ $rental->room_type }}</p></div>
                    <div class="fi-item"><strong>Periode</strong><p>{{ \Carbon\Carbon::parse($rental->start_date)->locale('id')->translatedFormat('d F Y') }} – {{ $rental->end_date ? \Carbon\Carbon::parse($rental->end_date)->locale('id')->translatedFormat('d F Y') : 'Tanpa tanggal akhir' }}</p></div>
                    <div class="fi-item"><strong>Status kontrak</strong><p><span class="fi-tag">{{ $rental->status === 'active' ? 'Aktif' : ($rental->status === 'checkout_done' ? 'Check-out selesai' : ($rental->status === 'scheduled' ? 'Terjadwal' : ucfirst($rental->status))) }}</span></p></div>
                </section>
                <section class="fi-panel space-y-3">
                    <h2 class="fi-heading">Hasil Inspeksi</h2>
                    <div class="fi-item"><strong>Check-in</strong><p class="fi-muted">{{ $checkIn ? 'Selesai pada '.\Carbon\Carbon::parse($checkIn->completed_at)->locale('id')->translatedFormat('d M Y H:i') : 'Belum final' }}</p></div>
                    <div class="fi-item"><strong>Check-out</strong><p class="fi-muted">{{ $checkOut ? 'Selesai pada '.\Carbon\Carbon::parse($checkOut->completed_at)->locale('id')->translatedFormat('d M Y H:i') : 'Belum final' }}</p></div>
                    @if($checkIn || $checkOut)
                        <a href="{{ route('mobile.kondisi') }}" class="fi-link">Lihat Kondisi dan Foto Final</a>
                    @else
                        <div class="fi-empty">Belum ada inspeksi final untuk kontrak ini.</div>
                    @endif
                </section>
            </div>
            <div class="space-y-4">
                <section class="fi-panel space-y-3">
                    <h2 class="fi-heading">Informasi Deposit</h2>
                    <p class="fi-label">Deposit awal</p>
                    <p class="fi-metric">Rp{{ number_format($rental->deposit_amount,0,',','.') }}</p>
                    @if($deposit)
                        <p>Status: <span class="fi-tag">{{ match($deposit->status){'awaiting_tenant'=>'Menunggu Konfirmasi','approved'=>'Disetujui','disputed'=>'Dalam Keberatan','paid'=>'Pengembalian Tercatat',default=>'Diproses'} }}</span></p>
                        <p>Potongan terverifikasi: <strong>Rp{{ number_format($deposit->deduction_total,0,',','.') }}</strong></p>
                        <p>Nominal pengembalian: <strong>Rp{{ number_format($deposit->refund_amount,0,',','.') }}</strong></p>
                    @else
                        <div class="fi-empty">Rincian pengembalian belum dikirim Owner. Setelah Check-out final dan verifikasi selesai, rinciannya akan muncul di sini.</div>
                    @endif
                    <a href="{{ route('deposit.tenant.index') }}" class="fi-btn fi-btn-primary">Buka Rincian Deposit</a>
                </section>
                <section class="fi-panel space-y-2"><h2 class="fi-heading">Dokumen & Layanan</h2><p class="fi-muted">Dokumen BAST dan kontak pengelola belum disediakan pada modul operasional ini. Tidak ada dokumen simulasi yang dianggap sebagai dokumen asli.</p></section>
            </div>
        </div>
    @endif
    @if($allRentals->count() > 1)
    <section class="fi-panel space-y-2" aria-label="Riwayat kontrak sewa">
        <h2 class="fi-heading">Riwayat Kontrak Sewa Anda</h2>
        @foreach($allRentals as $past)
            <div class="fi-item"><strong>Kamar {{ $past->room_number }} · {{ ucfirst($past->status) }}</strong><p class="fi-muted">{{ $past->rental_code }} · {{ \Carbon\Carbon::parse($past->start_date)->locale('id')->translatedFormat('d M Y') }}</p></div>
        @endforeach
    </section>
    @endif
</div>
@endsection
