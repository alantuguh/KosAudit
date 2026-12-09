@extends(auth()->user()->isTenant() && request()->boolean('m') ? 'layouts.glass-mobile' : 'layouts.glass')

@section('title', 'Notifikasi')

@section('content')
@php
    $unread = $notifications->whereNull('read_at')->count();
    $ago = fn ($d) => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->diffForHumans() : null;
@endphp

<x-glass-page-header
    eyebrow="Pusat Notifikasi"
    title="Notifikasi"
    :description="$unread > 0 ? $unread . ' notifikasi belum dibaca. Notifikasi dikirim otomatis saat ada proses yang membutuhkan tindakan Anda.' : 'Semua notifikasi sudah dibaca.'">
    @if ($unread > 0)
    <x-slot:actions>
        <form method="POST" action="{{ route('notifikasi.read_all') }}">
            @csrf
            <x-glass-button type="submit" variant="secondary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">done_all</span>
                Tandai Semua Dibaca
            </x-glass-button>
        </form>
    </x-slot:actions>
    @endif
</x-glass-page-header>

@php $mobileLayout = auth()->user()->isTenant() && request()->boolean('m'); @endphp
<div @class(['grid grid-cols-1 items-start gap-6', 'xl:grid-cols-3' => ! $mobileLayout])>
    <x-glass-card level="subtle" @class(['ui-table-card', 'xl:col-span-2' => ! $mobileLayout])>
        <div class="ui-table-toolbar">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Riwayat Notifikasi</h2>
                <p class="ui-body-sm">Hasil deposit terbit, pengingat batas waktu, keberatan, transfer, dan diskusi item.</p>
            </div>
        </div>
        <div class="ui-feed">
            @forelse ($notifications as $n)
            @php $d = $n->data; @endphp
            <a href="{{ route('notifikasi.open', ['id' => $n->id]) }}" class="ui-feed-item" @if (! $n->read_at) data-unread @endif>
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-{{ $d['tone'] ?? 'brand' }}">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $d['icon'] ?? 'notifications' }}</span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="ui-feed-title block">{{ $d['title'] ?? 'Notifikasi' }}</span>
                    <span class="ui-body-sm block">{{ $d['body'] ?? '' }}</span>
                    <span class="ui-feed-meta ui-caption">{{ $ago($n->created_at) }}</span>
                </span>
            </a>
            @empty
            <div class="p-6"><p class="ui-body-sm">Belum ada notifikasi.</p></div>
            @endforelse
        </div>
    </x-glass-card>

    <x-glass-card level="subtle" class="ui-table-card">
        <div class="ui-table-toolbar">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Perlu Tindakan</h2>
                <p class="ui-body-sm">Daftar ini selalu terbarui dari status data terkini.</p>
            </div>
            <x-glass-badge tone="warning">{{ $actions->count() }}</x-glass-badge>
        </div>
        <div class="ui-feed">
            @forelse ($actions->take(15) as $a)
            <a href="{{ $a['url'] }}" class="ui-feed-item">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-{{ $a['tone'] }}">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $a['icon'] }}</span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="ui-feed-title block">{{ $a['title'] }}</span>
                    <span class="ui-caption block">{{ $a['body'] }}</span>
                </span>
            </a>
            @empty
            <div class="p-6"><p class="ui-body-sm">Tidak ada yang perlu ditindaklanjuti.</p></div>
            @endforelse
        </div>
    </x-glass-card>
</div>
@endsection
