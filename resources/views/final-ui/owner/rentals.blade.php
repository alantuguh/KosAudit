@extends('layouts.glass')
@section('title', 'Kontrak Sewa')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Kontrak & Deposit" title="Kontrak Sewa" description="Kelola kontrak, lihat status inspeksi yang tersimpan, dan nominal deposit awal." />
    @if(session('success'))<div class="fi-panel" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="fi-alert" role="alert">{{ $errors->first() }}</div>@endif
    <section class="fi-panel space-y-4">
        <details class="fi-details" {{ $errors->any() ? 'open' : '' }}>
            <summary class="fi-btn fi-btn-primary">+ Buat Kontrak</summary>
            <div class="fi-detail-body">
                <form action="{{ route('sewa.store') }}" method="POST" class="space-y-3">
                    @csrf
                    <div class="fi-form-grid">
                        <label class="fi-field">Nama Penghuni<select class="fi-input" name="tenant_id" required><option value="">Pilih Penghuni</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected(old('tenant_id') == $tenant->id)>{{ $tenant->name }}</option>@endforeach</select></label>
                        <label class="fi-field">Nomor Kamar<select class="fi-input" name="room_id" required><option value="">Pilih Kamar</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(old('room_id') == $room->id)>{{ $room->room_number }} · {{ ucfirst($room->status) }}</option>@endforeach</select></label>
                        <label class="fi-field">Tanggal mulai sewa<input class="fi-input" type="date" name="start_date" required value="{{ old('start_date') }}"></label>
                        <label class="fi-field">Tanggal selesai sewa (opsional)<input class="fi-input" type="date" name="end_date" value="{{ old('end_date') }}"></label>
                        <label class="fi-field">Nominal deposit (Rp)<input class="fi-input" type="number" min="0" step="1" name="deposit_amount" required value="{{ old('deposit_amount', 500000) }}"></label>
                    </div>
                    <p class="fi-muted">Pemeriksaan tanggal, benturan jadwal, dan kelayakan kamar dilakukan oleh backend.</p>
                    <button type="submit" class="fi-btn fi-btn-primary">Simpan Kontrak</button>
                </form>
            </div>
        </details>
        <form action="{{ route('sewa.index') }}" method="GET" class="fi-actions" role="search">
            <label class="fi-field" style="flex:1;min-width:220px">Cari kontrak<input class="fi-input" name="search" value="{{ $search }}" placeholder="Kode, penghuni, atau kamar"></label>
            <button class="fi-btn" type="submit">Cari</button><a href="{{ route('sewa.index') }}" class="fi-link">Reset</a>
        </form>
        <div class="fi-table-scroll"><table class="fi-table"><thead><tr><th>Penghuni</th><th>Kamar</th><th>Periode</th><th>Deposit</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
            @forelse($rentals as $r)
            @php
                $endReached = $r->end_date !== null && $r->end_date <= now('Asia/Jakarta')->toDateString();
            @endphp
            <tr>
                <td><strong>{{ $r->tenant_name }}</strong><p class="fi-muted">{{ $r->rental_code }}</p></td>
                <td>Kamar {{ $r->room_number }}</td>
                <td>{{ \Carbon\Carbon::parse($r->start_date)->format('d/m/Y') }} – {{ $r->end_date ? \Carbon\Carbon::parse($r->end_date)->format('d/m/Y') : 'Terbuka' }}</td>
                <td>Rp{{ number_format($r->deposit_amount,0,',','.') }}</td>
                <td><span class="fi-tag">{{ match($r->status){'active'=>'Aktif','scheduled'=>'Terjadwal','checkout_done'=>'Check-out final',default=>ucfirst($r->status)} }}</span></td>
                <td><div class="fi-actions">
                    @if($r->checkout_final_id && $r->checkin_id)
                        <a class="fi-link" href="{{ route('inspeksi.komparasi.show', ['rental'=>$r->id]) }}">Komparasi</a>
                        <a class="fi-link" href="{{ route('deposit.audit.show', ['rental'=>$r->id]) }}">Audit Deposit</a>
                    @elseif($r->checkin_id && $r->status === 'active' && $endReached)
                        <a class="fi-btn fi-btn-primary" href="{{ route('inspeksi.checkout.create', ['rental'=>$r->id]) }}">{{ $r->checkout_id ? 'Lanjutkan Check-out' : 'Mulai Check-out' }}</a>
                    @elseif($r->checkin_id)
                        <span class="fi-muted">Check-in selesai</span>
                    @else
                        <a class="fi-link" href="{{ route('inspeksi.index') }}">Daftar Inspeksi</a>
                    @endif
                </div></td>
            </tr>
            @empty<tr><td colspan="6"><div class="fi-empty">Belum ada kontrak yang sesuai.</div></td></tr>@endforelse
            </tbody></table></div>
        @if($rentals->hasPages()){{ $rentals->links() }}@endif
    </section>
</div>
@endsection
