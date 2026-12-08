@extends('layouts.glass')

@section('title', 'Bukti Inspeksi Check-in')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;

    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') : '—';
    $totalPhotos = $inspection->items->sum(fn ($i) => $i->photos->count());
    $withPhotos = $inspection->items->filter(fn ($i) => $i->photos->isNotEmpty())->count();
@endphp

@if (session('evidence_success'))
<x-glass-alert type="success">{{ session('evidence_success') }}</x-glass-alert>
@endif

<x-glass-page-header
    :title="'Bukti Check-in Kamar ' . $room->room_number"
    :description="'Penghuni: ' . $tenant->name . ' • Final ' . $fmt($inspection->completed_at) . ' • ' . $rental->rental_code">
    <x-slot:breadcrumb>
        <a href="{{ route('kamar.show', $room->room_number) }}">Kamar {{ $room->room_number }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <a href="{{ route('inspeksi.index') }}">Daftar Inspeksi</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Bukti Check-in</span>
    </x-slot:breadcrumb>

    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.bast', ['inspection' => $inspection->id])" variant="secondary" :block="false" target="_blank">
            <span class="material-symbols-outlined" aria-hidden="true">description</span>
            Cetak BAST
        </x-glass-button>
        <x-glass-button :href="route('inspeksi.index')" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Daftar Inspeksi
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<section aria-label="Ringkasan bukti" class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:gap-6">
    <x-glass-stat-card label="Item Diperiksa" :value="$inspection->items->count()" unit="Item" icon="checklist" tone="brand" subtitle="Snapshot kondisi awal" />
    <x-glass-stat-card label="Item Berfoto" :value="$withPhotos" :unit="'/ ' . $inspection->items->count()" icon="photo_camera" tone="info" subtitle="Minimal 1 foto per item" />
    <x-glass-stat-card label="Total Foto" :value="$totalPhotos" unit="Foto" icon="photo_library" tone="success" subtitle="Tersimpan privat" class="col-span-2 lg:col-span-1" />
</section>

<x-glass-alert type="info">
    Foto di halaman ini ditambahkan setelah Check-in final. Waktu unggah setiap foto dicatat terpisah; kondisi, catatan, dan waktu final inspeksi tidak dapat diubah.
</x-glass-alert>

<ol class="flex flex-col gap-4" aria-label="Dokumentasi per item">
    @forelse ($inspection->items as $item)
    @php
        $photoCount = $item->photos->count();
        $canUpload = $photoCount < $maxPhotosPerItem;
    @endphp
    <li>
        <x-glass-card level="subtle" class="space-y-4 p-5 sm:p-6">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex min-w-0 items-start gap-4">
                    <span class="ui-icon-tile ui-tone-brand">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item->item_name_snapshot) }}</span>
                    </span>
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-glass-badge tone="neutral">{{ ItemIcon::code($item->sort_order) }}</x-glass-badge>
                            <h2 class="text-sm font-semibold">{{ $item->item_name_snapshot }}</h2>
                        </div>
                        <p class="ui-body-sm">Jumlah {{ $item->quantity_snapshot }}{{ $item->notes ? ' • ' . $item->notes : '' }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <x-glass-badge :status="StatusLabel::condition($item->condition)" />
                    <span class="ui-caption ui-num">{{ $photoCount }}/{{ $maxPhotosPerItem }} foto</span>
                </div>
            </div>

            <div class="ui-inset flex flex-col gap-3 md:flex-row md:items-center">
                <div class="min-w-0 flex-1">
                    @if ($photoCount)
                    <ul class="ui-thumbs" aria-label="Foto bukti {{ $item->item_name_snapshot }}">
                        @foreach ($item->photos as $photo)
                        @php $src = route('inspeksi.evidence.image', ['inspection' => $inspection->id, 'photo' => $photo->id]); @endphp
                        <li>
                            <a href="{{ $src }}" target="_blank" rel="noopener noreferrer" class="ui-thumb"
                                aria-label="Lihat foto bukti {{ $item->item_name_snapshot }} nomor {{ $loop->iteration }}">
                                <img src="{{ $src }}" alt="Bukti {{ $item->item_name_snapshot }} nomor {{ $loop->iteration }}" loading="lazy" decoding="async">
                            </a>
                            <span class="ui-caption">{{ $fmt($photo->created_at) }}</span>
                        </li>
                        @endforeach
                    </ul>
                    @else
                    <p class="ui-body-sm">Belum ada foto bukti untuk item ini.</p>
                    @endif
                </div>

                @if ($canUpload)
                <form method="POST" enctype="multipart/form-data" class="shrink-0" data-auto-upload
                    action="{{ route('inspeksi.evidence.upload', ['inspection' => $inspection->id, 'item' => $item->id]) }}">
                    @csrf
                    <label class="ui-btn ui-btn-secondary ui-upload">
                        <span class="material-symbols-outlined" aria-hidden="true">add_a_photo</span>
                        <span class="ui-upload-name">Unggah Foto</span>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required aria-label="Foto bukti {{ $item->item_name_snapshot }}">
                    </label>
                </form>
                @else
                <x-glass-badge tone="neutral">Batas foto tercapai</x-glass-badge>
                @endif
            </div>
        </x-glass-card>
    </li>
    @empty
    <x-glass-empty-state icon="inventory_2" title="Belum ada snapshot inventaris">Inspeksi ini tidak memiliki item.</x-glass-empty-state>
    @endforelse
</ol>

<p class="ui-caption">Format JPG / PNG / WebP, maksimal 3 MB per foto, {{ $maxPhotosPerItem }} foto per item.</p>
@endsection

@push('scripts')
<script>
    // Kirim otomatis setelah foto dipilih.
    document.addEventListener('change', (event) => {
        const form = event.target.closest('form[data-auto-upload]');
        if (!form || !event.target.files?.length) {
            return;
        }

        form.querySelector('.ui-upload-name')?.replaceChildren('Mengunggah…');
        form.querySelector('.ui-upload')?.classList.add('is-busy');
        form.submit();
    });
</script>
@endpush
