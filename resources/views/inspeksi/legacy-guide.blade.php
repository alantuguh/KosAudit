@extends('layouts.glass')
@section('title', 'Mulai Inspeksi')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Audit Kondisi Kamar" title="Mulai Inspeksi" description="Pemeriksaan operasional dilakukan melalui kontrak yang sudah terdaftar, bukan formulir simulasi." />
    @if(session('warning'))<div class="fi-panel" role="alert">{{ session('warning') }}</div>@endif
    <section class="fi-panel space-y-3">
        <h2 class="fi-heading">Pilih Kontrak yang Akan Diperiksa</h2>
        <p>Gunakan Daftar Inspeksi untuk Check-in, Check-out, foto bukti, serta Komparasi. Finalisasi tetap mengikuti aturan kontrak dan tanggal pada backend.</p>
        <div class="fi-actions"><a class="fi-btn fi-btn-primary" href="{{ route('inspeksi.index') }}">Buka Daftar Inspeksi</a><a class="fi-link" href="{{ route('sewa.index') }}">Lihat Kontrak Sewa</a></div>
    </section>
</div>
@endsection
