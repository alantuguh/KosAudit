@extends('layouts.glass')
@section('title', 'Data Penghuni')
@section('content')
@include('final-ui.styles')
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Manajemen Penghuni" title="Data Penghuni" description="Akun penghuni dan kontrak yang terkait dengan Owner yang sedang login." />
    @if(session('success')) <div class="fi-panel" role="status">{{ session('success') }}</div> @endif
    @if($errors->any())<div class="fi-alert" role="alert">{{ $errors->first() }}</div>@endif
    <section class="fi-panel space-y-4">
        <details class="fi-details" {{ $errors->any() ? 'open' : '' }}>
            <summary class="fi-btn fi-btn-primary">+ Undang Penghuni</summary>
            <div class="fi-detail-body">
                <p class="fi-muted">Penghuni membuat kata sandi sendiri melalui tautan aktivasi satu kali.</p>
                <form action="{{ route('penghuni.store') }}" method="POST" class="space-y-3" style="margin-top:1rem">
                    @csrf
                    <div class="fi-form-grid">
                        <label class="fi-field">Nama lengkap<input class="fi-input" name="name" required maxlength="100" value="{{ old('name') }}" autocomplete="name"></label>
                        <label class="fi-field">Email<input class="fi-input" type="email" name="email" required value="{{ old('email') }}" autocomplete="email"></label>
                        <label class="fi-field">Nomor WhatsApp<input class="fi-input" name="phone" required inputmode="tel" value="{{ old('phone') }}" placeholder="081234567890"></label>
                    </div>
                    <button type="submit" class="fi-btn fi-btn-primary">Buat Akun & Kirim Undangan</button>
                </form>
            </div>
        </details>
        <form method="GET" action="{{ route('penghuni.index') }}" class="fi-actions" role="search">
            <label class="fi-field" style="flex:1;min-width:220px"><span>Cari penghuni</span><input class="fi-input" name="search" value="{{ $search }}" placeholder="Nama, email, atau telepon"></label>
            <button class="fi-btn" type="submit">Cari</button>
            <a class="fi-link" href="{{ route('penghuni.index') }}">Reset</a>
        </form>
        <div class="fi-table-scroll"><table class="fi-table"><thead><tr><th>Penghuni</th><th>Kontak</th><th>Kontrak / Kamar</th><th>Akun</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($tenants as $tenant)
                @php $contract = $contracts->get($tenant->id); @endphp
                <tr><td><strong>{{ $tenant->name }}</strong><p class="fi-muted">ID #{{ $tenant->id }}</p></td>
                <td>{{ $tenant->email }}<p class="fi-muted">{{ $tenant->phone ?: 'Tidak tercatat' }}</p></td>
                <td>
                    @if($contract)
                        <strong>{{ \App\Enums\RentalStatus::tryFrom($contract->status)?->label() ?? 'Riwayat' }} · Kamar {{ $contract->room_number }}</strong>
                        <p class="fi-muted">{{ $contract->rental_code }}</p>
                    @else <span class="fi-muted">Belum ada kontrak dengan Owner ini</span> @endif
                </td>
                <td><span class="fi-tag {{ $tenant->activated_at ? 'fi-tag-success':'fi-tag-warn' }}">{{ $tenant->activated_at ? 'Aktif' : 'Menunggu Aktivasi' }}</span></td>
                <td><div class="fi-actions">
                    <a class="fi-link" href="{{ route('penghuni.show', $tenant) }}">Detail</a>
                    <a class="fi-link" href="{{ route('penghuni.edit', $tenant) }}">Ubah</a>
                    @if(!$tenant->activated_at)
                        <form action="{{ route('penghuni.invitation.resend', ['tenant'=>$tenant->id]) }}" method="POST">@csrf<button type="submit" class="fi-btn">Kirim Ulang Undangan</button></form>
                    @endif
                </div></td></tr>
            @empty<tr><td colspan="5"><div class="fi-empty">Tidak ditemukan penghuni.</div></td></tr>@endforelse
            </tbody>
        </table></div>
        @if($tenants->hasPages()){{ $tenants->links() }}@endif
    </section>
</div>
@endsection
