@extends('layouts.glass-mobile')

@section('title', 'Beranda')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;
    use App\Support\WhatsApp;

    $firstName = \Illuminate\Support\Str::of($tenant->name)->explode(' ')->first();
    $latestItems = TP::latestItems($items, $checkIn, $checkOut);
    $temuan = $latestItems->filter(fn ($i) => $i->condition && $i->condition !== 'baik');
    $lolos = $latestItems->filter(fn ($i) => $i->condition === 'baik');
    $charges = $depositItems->where('decision', 'charged')->keyBy('item');
    $latestInspectionId = ($checkOut ?? $checkIn)?->id;
    $buktiFoto = $photos->where('inspection_id', $latestInspectionId)->take(2);
    $itemCondition = $latestItems->keyBy('id');
    $wa = $manager ? WhatsApp::link($manager->phone, 'Halo, saya penghuni Kamar ' . ($rental->room_number ?? '') . '.') : null;

    $depositAwal = (int) ($deposit->deposit_amount ?? $rental->deposit_amount ?? 0);
    $kembali = (int) ($deposit ? ($deposit->status === 'paid' ? $deposit->paid_amount : $deposit->refund_amount) : $depositAwal);
    $persen = $depositAwal > 0 ? (int) round($kembali / $depositAwal * 100) : 100;
@endphp

@if (! $rental)
<x-glass-page-header eyebrow="Portal Penghuni" :title="'Halo, ' . $firstName" description="Belum ada kontrak yang terhubung dengan akun ini." />
<x-glass-empty-state icon="home_work" title="Belum Ada Kontrak">Hubungi pemilik kos apabila Anda sudah terdaftar.</x-glass-empty-state>
@else
<x-glass-page-header
    :eyebrow="'Kamar ' . $rental->room_number . ' • ' . StatusLabel::rental($rental->status)"
    :title="'Halo, ' . $firstName"
    :description="'Periode ' . TP::date($rental->start_date, 'd M Y') . ' – ' . TP::date($rental->end_date, 'd M Y') . ' • ' . TP::floor($rental->room_number) . ' • ' . StatusLabel::roomType($rental->room_type)" />

<p class="ui-caption -mt-3">Kode kontrak <span class="ui-num">{{ $rental->rental_code }}</span></p>

{{-- Status audit --}}
@php
    [$calloutTone, $calloutIcon, $calloutTitle, $calloutText] = match (true) {
        $deposit?->status === 'awaiting_tenant' => ['success', 'shield_with_heart', 'Laporan inspeksi selesai', 'Dana deposit ditahan aman. Tinjau dan konfirmasi rincian sebelum dana diteruskan.'],
        $deposit?->status === 'disputed' => ['warning', 'forum', 'Keberatan sedang ditinjau', 'Pengelola akan menanggapi keberatan Anda dan mengirim rincian revisi.'],
        $deposit?->status === 'approved' => ['info', 'schedule', 'Persetujuan tercatat', 'Pengelola akan mentransfer pengembalian deposit Anda.'],
        $deposit?->status === 'paid' => ['success', 'task_alt', 'Deposit telah dikembalikan', 'Pengembalian sudah dicatat pengelola.'],
        $rental->status === 'checkout_done' => ['info', 'hourglass_top', 'Check-out selesai', 'Pengelola sedang memverifikasi kondisi kamar sebelum mengirim rincian deposit.'],
        $rental->status === 'active' => ['success', 'home', 'Masa sewa berjalan', 'Kondisi awal kamar tercatat saat check-in. Simpan BAST sebagai bukti serah terima.'],
        default => ['info', 'event', 'Kontrak terjadwal', 'Inspeksi check-in dilakukan saat serah terima kunci.'],
    };
@endphp
<div class="ui-callout ui-tone-{{ $calloutTone }}">
    <span class="material-symbols-outlined" aria-hidden="true">{{ $calloutIcon }}</span>
    <div>
        <p class="font-semibold">{{ $calloutTitle }}</p>
        <p>{{ $calloutText }}</p>
    </div>
</div>

{{-- Ringkasan pengembalian --}}
<x-glass-card level="subtle" class="space-y-4 p-5">
    <div>
        <p class="ui-eyebrow">Penyelesaian Deposit</p>
        <h2 class="ui-heading-md">Ringkasan Pengembalian</h2>
    </div>

    <div class="space-y-3">
        <div>
            <p class="ui-caption">{{ $deposit ? ($deposit->status === 'paid' ? 'Sudah ditransfer' : 'Estimasi yang cair') : 'Deposit tercatat' }}</p>
            <p class="ui-amount">{{ StatusLabel::rupiah($kembali) }}</p>
        </div>

        @if ($deposit)
        <div class="ui-meter" role="img" aria-label="{{ $persen }}% deposit dikembalikan, {{ 100 - $persen }}% dipotong">
            <span @style(['width: ' . $persen . '%'])></span>
            <span class="ui-tone-warning" @style(['width: ' . (100 - $persen) . '%'])></span>
        </div>
        @endif

        <div>
            <dl class="ui-dl">
                <div><dt>Deposit awal</dt><dd class="ui-num">{{ StatusLabel::rupiah($depositAwal) }}</dd></div>
                @if ($deposit)
                <div><dt>Potongan ({{ $charges->count() }} item)</dt><dd class="ui-num ui-text-danger">&minus; {{ StatusLabel::rupiah($deposit->deduction_total) }}</dd></div>
                @endif
            </dl>
        </div>
    </div>

    <div class="flex flex-col gap-2">
        @if ($deposit)
        <x-glass-button :href="route('mobile.deposit')" variant="primary">
            <span class="material-symbols-outlined" aria-hidden="true">verified</span>
            {{ $deposit->status === 'awaiting_tenant' ? 'Lihat Detail & Setujui' : 'Lihat Rincian Deposit' }}
        </x-glass-button>
        @endif
        <x-glass-button :href="route('mobile.kondisi')" variant="secondary">
            Tinjau Kondisi &amp; Bukti
        </x-glass-button>
    </div>
</x-glass-card>

{{-- Cek fisik --}}
@if ($latestItems->isNotEmpty())
<x-glass-card level="subtle" class="space-y-4 p-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="ui-heading-md">Status Cek Fisik</h2>
            <p class="ui-caption">{{ $latestItems->count() }} titik pemeriksaan • {{ $checkOut ? 'Check-out' : 'Check-in' }}</p>
        </div>
        <x-glass-badge tone="success">{{ $latestItems->whereNotNull('condition')->count() }}/{{ $latestItems->count() }} selesai</x-glass-badge>
    </div>

    @if ($temuan->isNotEmpty())
    <ul class="flex flex-col gap-2">
        @foreach ($temuan as $t)
        @php $charge = $charges->get($t->item_name_snapshot); @endphp
        <li class="ui-inset space-y-2">
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 text-sm font-semibold">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">{{ ItemIcon::for($t->item_name_snapshot) }}</span>
                    {{ $t->item_name_snapshot }}
                </span>
                @if ($charge)
                <span class="ui-num ui-text-danger text-sm font-semibold">{{ StatusLabel::rupiah($charge['amount']) }}</span>
                @else
                <x-glass-badge :status="StatusLabel::condition($t->condition)" />
                @endif
            </div>
            <p class="ui-body-sm">{{ $t->notes ?: 'Tidak ada catatan.' }}</p>
        </li>
        @endforeach
    </ul>
    @endif

    <div class="space-y-2">
        <p class="ui-label">{{ $lolos->count() }} titik lolos audit</p>
        <ul class="grid grid-cols-2 gap-2">
            @foreach ($lolos as $item)
            <li class="flex items-center gap-2 text-sm">
                <span class="material-symbols-outlined ui-text-success text-[18px]" aria-hidden="true">check_circle</span>
                <span class="truncate">{{ $item->item_name_snapshot }}</span>
            </li>
            @endforeach
        </ul>
    </div>
</x-glass-card>
@endif

{{-- Foto bukti --}}
<x-glass-card level="subtle" class="space-y-4 p-5">
    <div class="flex items-center justify-between gap-3">
        <h2 class="ui-heading-md">Bukti Foto</h2>
        <a href="{{ route('mobile.kondisi') }}" class="ui-link text-sm">Lihat semua</a>
    </div>

    <ul class="grid grid-cols-2 gap-3">
        @forelse ($buktiFoto as $photo)
        @php $cond = $itemCondition->get($photo->inspection_item_id)?->condition; @endphp
        <li class="space-y-2">
            <a href="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" target="_blank" rel="noopener noreferrer" class="ui-photo-real">
                <img src="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" alt="Foto {{ $photo->item_name_snapshot }}" loading="lazy">
            </a>
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-semibold">{{ $photo->item_name_snapshot }}</p>
                <x-glass-badge :status="StatusLabel::condition($cond)" />
            </div>
        </li>
        @empty
        @foreach ([1, 2] as $placeholder)
        <li class="space-y-2">
            <div class="ui-photo"><span class="material-symbols-outlined" aria-hidden="true">image</span></div>
            <p class="ui-caption">Belum ada foto</p>
        </li>
        @endforeach
        @endforelse
    </ul>
</x-glass-card>

{{-- Dokumen & layanan --}}
<x-glass-card level="subtle" class="space-y-3 p-5">
    <h2 class="ui-heading-md">Dokumen &amp; Layanan</h2>

    <ul class="flex flex-col gap-2">
        @if ($checkIn)
        <li>
            <a href="{{ route('portal.bast') }}" target="_blank" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">description</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">BAST Check-in Awal</span>
                    <span class="ui-caption">Ditandatangani {{ TP::date($checkIn->completed_at) }}</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">download</span>
            </a>
        </li>
        @endif
        <li>
            <a href="{{ route('help') }}#hak-penghuni" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-info"><span class="material-symbols-outlined" aria-hidden="true">menu_book</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">Pedoman Hak Penghuni</span>
                    <span class="ui-caption">Standar penalti wajar &amp; batas keausan normal</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            </a>
        </li>
        @if ($manager)
        <li>
            <a href="{{ $wa ?? 'mailto:' . $manager->email }}" target="_blank" rel="noopener noreferrer" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-success"><span class="material-symbols-outlined" aria-hidden="true">chat</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">{{ $manager->name }} (Pengelola Kos)</span>
                    <span class="ui-caption">{{ $wa ? 'Bantuan langsung via WhatsApp' : 'Hubungi via email' }}</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>
                <span class="sr-only">(tab baru)</span>
            </a>
        </li>
        @endif
    </ul>
</x-glass-card>
@endif
@endsection
