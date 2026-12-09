@extends('layouts.print')

@php
    use App\Support\StatusLabel;
    $rupiah = fn ($v) => StatusLabel::rupiah((int) $v);
    $period = $start->locale('id')->translatedFormat('F Y') . ($from !== $to ? ' – ' . $end->locale('id')->translatedFormat('F Y') : '');
@endphp

@section('title', 'Laporan Rekap Deposit ' . $period)
@section('back', route('laporan.deposit', ['dari' => $from, 'sampai' => $to]))

@section('content')
<header class="doc">
    <div>
        <p class="brand">KosAudit • {{ config('kosaudit.property_name') }}</p>
        <h1>Laporan Rekap Deposit</h1>
        <p class="muted" style="margin:4px 0 0">Periode check-out: {{ $period }}</p>
    </div>
    <div style="text-align:right">
        <p class="muted">Disusun oleh</p>
        <p style="font-weight:700">{{ $owner->name }}</p>
    </div>
</header>

<h2>Ringkasan</h2>
<div class="cards">
    <div><span>Jumlah kasus</span><strong>{{ $totals['kasus'] }}</strong></div>
    <div><span>Total deposit</span><strong>{{ $rupiah($totals['deposit']) }}</strong></div>
    <div><span>Total potongan</span><strong class="danger">{{ $rupiah($totals['potongan']) }}</strong></div>
    <div><span>Total dikembalikan</span><strong class="ok">{{ $rupiah($totals['kembali']) }}</strong></div>
</div>
<p class="muted" style="margin-top:8px">Selesai ditransfer: {{ $totals['selesai'] }} • Menunggu respons penghuni: {{ $totals['menunggu'] }} • Ada keberatan: {{ $totals['sengketa'] }}</p>

<h2>Rincian per Kontrak</h2>
<table>
    <thead>
        <tr><th>Check-out</th><th>Kontrak</th><th>Kamar</th><th>Penghuni</th><th class="num">Deposit</th><th class="num">Potongan</th><th class="num">Kembali</th><th>Status</th></tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r->actual_checkout_at)->timezone('Asia/Jakarta')->format('d/m/Y') }}</td>
            <td>{{ \Illuminate\Support\Str::limit($r->rental_code, 16) }}</td>
            <td>{{ $r->room_number }}</td>
            <td>{{ $r->tenant_name }}</td>
            <td class="num">{{ $rupiah($r->deposit_amount) }}</td>
            <td class="num danger">{{ $rupiah($r->deduction) }}</td>
            <td class="num">{{ $rupiah($r->refund) }}</td>
            <td>{{ $r->status_label }}</td>
        </tr>
        @empty
        <tr><td colspan="8" class="muted">Tidak ada check-out pada periode ini.</td></tr>
        @endforelse
    </tbody>
    @if ($rows->isNotEmpty())
    <tfoot>
        <tr><td colspan="4">Total</td><td class="num">{{ $rupiah($totals['deposit']) }}</td><td class="num">{{ $rupiah($totals['potongan']) }}</td><td class="num">{{ $rupiah($totals['kembali']) }}</td><td></td></tr>
    </tfoot>
    @endif
</table>
@endsection
