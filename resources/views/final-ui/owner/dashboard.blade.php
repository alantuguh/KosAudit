@extends('layouts.glass')
@section('title', 'Dashboard Owner')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Rangkuman Operasional" title="Dashboard" description="Statistik kamar, pemeriksaan, dan kasus deposit yang tersimpan di database." />
    <div class="fi-actions"><a class="fi-btn fi-btn-primary" href="{{ route('inspeksi.index') }}">+ Mulai Inspeksi</a><a class="fi-link" href="{{ route('sewa.index') }}">Kontrak Sewa</a></div>
    @php
        $statuses = $summary['roomStatuses'];
        $total = max(1, $summary['totalRooms']);
        $metrics = [
            ['label'=>'Total kamar','value'=>$summary['totalRooms'],'extra'=>'Terdaftar'],
            ['label'=>'Kamar terisi','value'=>$statuses['terisi'],'extra'=>round($statuses['terisi']*100/$total).'% okupansi'],
            ['label'=>'Kamar kosong','value'=>$statuses['kosong'],'extra'=>'Siap disewakan'],
            ['label'=>'Penghuni','value'=>$summary['totalTenants'],'extra'=>'Akun terdaftar'],
        ];
    @endphp
    <div class="fi-grid">
        @foreach($metrics as $metric)
            <section class="fi-panel"><p class="fi-label">{{ $metric['label'] }}</p><p class="fi-metric">{{ $metric['value'] }}</p><p class="fi-muted">{{ $metric['extra'] }}</p></section>
        @endforeach
    </div>
    <p class="fi-muted">Kamar berstatus perawatan: <strong>{{ $statuses['perawatan'] }}</strong>. Aktivitas di bawah hanya dari kontrak milik Owner yang login.</p>
    <div class="fi-main-grid">
        <section class="fi-panel space-y-3" aria-labelledby="fi-activities">
            <h2 class="fi-heading" id="fi-activities">Aktivitas Inspeksi Terbaru</h2>
            @forelse($summary['activities'] as $a)
                <div class="fi-item">
                    <div class="fi-actions" style="justify-content:space-between">
                        <strong>{{ $a->tenant_name }} · Kamar {{ $a->room_number }}</strong>
                        <span class="fi-tag {{ $a->status === 'completed' ? 'fi-tag-success' : 'fi-tag-warn' }}">{{ $a->status === 'completed' ? 'Final' : 'Draft' }}</span>
                    </div>
                    <p class="fi-muted">{{ $a->type === 'check_in' ? 'Check-in' : 'Check-out' }} · {{ $a->rental_code }} · {{ \Carbon\Carbon::parse($a->completed_at ?? $a->created_at)->locale('id')->translatedFormat('d M Y H:i') }}</p>
                    <div class="fi-actions" style="margin-top:.4rem">
                        @if($a->type === 'check_in' && $a->status === 'completed')
                            <a class="fi-link" href="{{ route('inspeksi.evidence.show', ['inspection'=>$a->id]) }}">Lihat Bukti</a>
                        @elseif($a->type === 'check_out' && $a->status === 'completed')
                            <a class="fi-link" href="{{ route('inspeksi.komparasi.show', ['rental'=>$a->rental_id]) }}">Lihat Komparasi</a>
                        @elseif($a->type === 'check_out')
                            <a class="fi-link" href="{{ route('inspeksi.checkout.create', ['rental'=>$a->rental_id]) }}">Lanjutkan Draft</a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="fi-empty">Belum ada aktivitas inspeksi dari kontrak milik akun ini. <a class="fi-link" href="{{ route('inspeksi.index') }}">Buka Daftar Inspeksi</a></div>
            @endforelse
        </section>
        <section class="fi-panel space-y-3" aria-labelledby="fi-attention">
            <h2 class="fi-heading" id="fi-attention">Perlu Tindakan ({{ $summary['attention']->count() }})</h2>
            @forelse($summary['attention'] as $a)
                <div class="fi-item">
                    <strong>{{ $a->tenant_name }} · Kamar {{ $a->room_number }}</strong>
                    <p class="fi-muted">{{ $a->status === 'disputed' ? 'Keberatan Penghuni menunggu tanggapan' : 'Audit deposit masih draft' }}</p>
                    <a class="fi-link" href="{{ route('deposit.audit.show', ['rental'=>$a->rental_id]) }}">Tinjau Audit</a>
                </div>
            @empty
                <div class="fi-empty">Belum ada keberatan atau audit deposit draft yang memerlukan tindakan Owner.</div>
            @endforelse
            <a class="fi-link" href="{{ route('deposit.perhitungan') }}">Semua Audit Deposit</a>
        </section>
    </div>
</div>
@endsection
