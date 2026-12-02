@extends('final-ui.mobile.layout')
@section('title', 'Deposit Saya')
@section('screen')
<section class="card"><p class="eyebrow">Deposit & Keberatan</p><h1>Pengembalian Deposit</h1><p class="muted">Nominal hanya muncul dari versi audit yang sudah diterbitkan Owner.</p></section>
@if(!$rental)
<section class="card"><div class="empty">Belum ada kontrak yang terhubung dengan akun ini.</div></section>
@else
<section class="card"><h2>Kontrak {{ $rental->room_number }}</h2><p class="muted">{{ $rental->rental_code }}</p><div class="row"><span>Deposit awal</span><strong>Rp{{ number_format($rental->deposit_amount,0,',','.') }}</strong></div>
    @if($deposit)
        <div class="row"><span>Potongan terverifikasi</span><strong>Rp{{ number_format($deposit->deduction_total,0,',','.') }}</strong></div>
        <div class="row"><span>Pengembalian</span><strong>Rp{{ number_format($deposit->refund_amount,0,',','.') }}</strong></div>
        <p><span class="tag">{{ match($deposit->status){'awaiting_tenant'=>'Menunggu Konfirmasi','approved'=>'Disetujui','disputed'=>'Dalam Keberatan','paid'=>'Pengembalian Tercatat',default=>'Dalam Proses'} }}</span></p>
        <p class="muted">Untuk menyetujui atau mengajukan keberatan, buka rincian versi audit terbaru.</p>
        <a class="btn" href="{{ route('deposit.tenant.show', ['case'=>$deposit->id]) }}">Lihat Detail & Konfirmasi</a>
    @else
        <div class="empty">Belum ada rincian deposit yang dikirim. Sesudah Check-out final dan verifikasi Owner, rincian akan diterbitkan. Tidak ada hitung mundur atau pengembalian otomatis.</div>
        <a class="btn btn-secondary" style="margin-top:12px" href="{{ route('deposit.tenant.index') }}">Lihat Daftar Deposit</a>
    @endif
</section>
@endif
@endsection
