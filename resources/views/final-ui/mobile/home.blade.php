@extends('final-ui.mobile.layout')
@section('title', 'Beranda Penghuni')
@section('screen')
<section class="card"><p class="eyebrow">Portal Penghuni</p><h1>Halo, {{ $tenant->name }}</h1><p class="muted">Pantau sewa, hasil inspeksi, dan deposit berdasarkan data kontrak Anda.</p></section>
@if($rental)
<section class="card">
    <h2>Informasi Sewa</h2><p class="muted">{{ $rental->rental_code }}</p>
    <div class="row"><span>Kamar</span><strong>{{ $rental->room_number }} · {{ $rental->room_type }}</strong></div>
    <div class="row"><span>Mulai</span><strong>{{ \Carbon\Carbon::parse($rental->start_date)->locale('id')->translatedFormat('d M Y') }}</strong></div>
    <div class="row"><span>Selesai</span><strong>{{ $rental->end_date ? \Carbon\Carbon::parse($rental->end_date)->locale('id')->translatedFormat('d M Y') : 'Belum ditentukan' }}</strong></div>
    <div class="row"><span>Status</span><strong>{{ $rental->status === 'active' ? 'Aktif' : ($rental->status === 'checkout_done' ? 'Check-out selesai' : ($rental->status === 'scheduled' ? 'Terjadwal' : ucfirst($rental->status))) }}</strong></div>
</section>
<section class="card"><h2>Status Inspeksi</h2><div class="row"><span>Check-in</span><strong>{{ $checkIn ? 'Final' : 'Belum final' }}</strong></div><div class="row"><span>Check-out</span><strong>{{ $checkOut ? 'Final' : 'Belum final' }}</strong></div><a class="btn btn-secondary" href="{{ route('mobile.kondisi') }}">Lihat Kondisi</a></section>
<section class="card"><h2>Deposit</h2><p class="eyebrow">Deposit awal</p><div class="figure">Rp{{ number_format($rental->deposit_amount,0,',','.') }}</div>@if($deposit)<p>Rincian diterbitkan. Status: <strong>{{ $deposit->status }}</strong></p><p>Pengembalian yang dihitung: <strong>Rp{{ number_format($deposit->refund_amount,0,',','.') }}</strong></p>@else<div class="empty">Rincian deposit belum diterbitkan. Tidak ada potongan atau pencairan otomatis sebelum proses verifikasi.</div>@endif<a class="btn" style="margin-top:12px" href="{{ route('deposit.tenant.index') }}">Rincian Deposit</a></section>
@else
<section class="card"><h2>Belum Ada Kontrak</h2><div class="empty">Belum ada kontrak yang terhubung dengan akun ini. Hubungi pemilik kos.</div></section>
@endif
@endsection
