@extends('layouts.glass')

@section('title', 'Pencarian')

@section('content')
<x-glass-page-header
    eyebrow="Pencarian Global"
    :title="$q !== '' ? 'Hasil untuk “' . $q . '”' : 'Cari di KosAudit'"
    :description="$q === ''
        ? 'Ketik minimal 2 karakter pada kotak pencarian di atas.'
        : ($total > 0 ? $total . ' hasil ditemukan.' : 'Tidak ada data yang cocok.')" />

{{-- Kotak cari di halaman (berguna di layar sempit) --}}
<form method="GET" action="{{ route('search') }}" role="search" class="sm:hidden">
    <x-glass-input id="page-search" name="q" type="search" icon="search" :value="$q" placeholder="Cari kamar, penghuni, kontrak..." autocomplete="off" maxlength="100" aria-label="Kata kunci pencarian" />
</form>

@if (mb_strlen($q) > 0 && mb_strlen($q) < 2)
<x-glass-alert type="info">Kata kunci terlalu pendek. Gunakan minimal 2 karakter.</x-glass-alert>
@endif

@if ($q !== '' && $total === 0 && mb_strlen($q) >= 2)
<x-glass-empty-state icon="search_off" title="Tidak ditemukan">
    {{ auth()->user()->isOwner()
        ? 'Coba nomor kamar (mis. 201), nama penghuni, email, atau kode kontrak (KOS-…).'
        : 'Coba nomor kamar, kode kontrak, nama barang, atau kata “deposit”.' }}
</x-glass-empty-state>
@endif

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    @foreach ($groups as $label => $items)
    <x-glass-card level="subtle" class="space-y-3 p-6">
        <div class="flex items-center justify-between gap-3">
            <h2 class="ui-heading-md">{{ $label }}</h2>
            <x-glass-badge tone="neutral">{{ $items->count() }}</x-glass-badge>
        </div>

        <ul class="flex flex-col gap-2">
            @foreach ($items as $item)
            <li>
                <a href="{{ $item['url'] }}" class="ui-inset ui-search-hit">
                    <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $item['icon'] }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-semibold">{{ $item['title'] }}</span>
                        <span class="ui-caption block truncate">{{ $item['meta'] }}</span>
                    </span>
                    <x-glass-badge :status="$item['status']" />
                </a>
            </li>
            @endforeach
        </ul>
    </x-glass-card>
    @endforeach
</div>
@endsection
