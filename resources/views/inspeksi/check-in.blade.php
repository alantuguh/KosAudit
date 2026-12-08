@extends('layouts.glass')

@section('title', 'Inspeksi Check-in')

@section('content')
@php
    use App\Support\ItemIcon;

    $kondisiOptions = ['baik' => 'Baik', 'lecet' => 'Lecet', 'rusak' => 'Rusak', 'tidak_ada' => 'Tidak Ada'];
    $kondisiTones = ['baik' => 'success', 'lecet' => 'warning', 'rusak' => 'danger', 'tidak_ada' => 'neutral'];
    $fmt = fn ($d) => \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y');
    $periode = $fmt($rental->start_date) . ' – ' . ($rental->end_date ? $fmt($rental->end_date) : 'tanpa tanggal akhir');
@endphp

<form
    method="POST"
    action="{{ route('inspeksi.checkin.store', ['rental' => $rental->id]) }}"
    class="flex flex-col gap-6"
    data-inspection-form
    data-require-all
    data-submit-once
    data-confirm="Simpan hasil Check-in sebagai final? Status kontrak menjadi Aktif dan kamar menjadi Terisi.">
    @csrf

    <x-glass-page-header
        :title="'Inspeksi Kamar ' . $room->room_number"
        :description="'Penghuni: ' . $tenant->name . ' • Periode ' . $periode . ' • ' . $rental->rental_code">
        <x-slot:breadcrumb>
            <a href="{{ route('kamar.show', $room->room_number) }}">Kamar {{ $room->room_number }}</a>
            <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            <a href="{{ route('inspeksi.index') }}">Daftar Inspeksi</a>
            <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            <span aria-current="page">Form Check-in</span>
        </x-slot:breadcrumb>

        <x-slot:actions>
            @include('inspeksi.partials.type-switch', ['type' => 'check_in'])
        </x-slot:actions>
    </x-glass-page-header>

    <x-glass-alert type="info">
        Nilai kondisi awal setiap item. Setelah disimpan, Anda diarahkan ke halaman foto bukti untuk mengunggah dokumentasi tiap item.
    </x-glass-alert>

    @if ($items->isEmpty())
    <x-glass-empty-state icon="inventory_2" title="Inventaris belum tersedia">
        Kamar ini belum memiliki daftar item kondisi. Lengkapi inventaris kamar terlebih dahulu.

        <x-slot:actions>
            <x-glass-button :href="route('kamar.show', $room->room_number)" variant="primary" :block="false">Atur Item Kamar</x-glass-button>
        </x-slot:actions>
    </x-glass-empty-state>
    @else
    {{-- Daftar periksa --}}
    <ol class="flex flex-col gap-4" aria-label="Daftar periksa item">
        @foreach ($items as $index => $item)
        <li>
            <x-glass-card level="subtle" class="space-y-4 p-5 sm:p-6" data-inspection-item>
                <input type="hidden" name="items[{{ $index }}][master_item_id]" value="{{ $item->id }}">

                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="ui-icon-tile ui-tone-brand">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item->name) }}</span>
                        </span>
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-glass-badge tone="neutral">{{ ItemIcon::code($index + 1) }}</x-glass-badge>
                                <h2 class="text-sm font-semibold">{{ $item->name }}</h2>
                            </div>
                            <p class="ui-body-sm">
                                Jumlah: {{ $item->pivot->quantity }} unit{{ $item->description ? ' • ' . $item->description : '' }}
                            </p>
                        </div>
                    </div>

                    <x-glass-segmented
                        :name="'items[' . $index . '][condition]'"
                        :label="'Kondisi ' . $item->name"
                        :hide-label="true"
                        :options="$kondisiOptions"
                        :tones="$kondisiTones"
                        class="shrink-0"
                        data-condition-group />
                </div>

                <div class="ui-inset flex flex-col gap-3 md:flex-row md:items-center">
                    <div class="flex-1">
                        <x-glass-input
                            :id="'catatan-' . $item->id"
                            :name="'items[' . $index . '][notes]'"
                            :value="old('items.' . $index . '.notes')"
                            maxlength="1000"
                            :aria-label="'Catatan ' . $item->name"
                            placeholder="Rincian kondisi atau catatan kerusakan (opsional)..." />
                    </div>

                    <span class="ui-btn ui-btn-secondary ui-btn-ghost shrink-0" title="Foto diunggah setelah Check-in disimpan">
                        <span class="material-symbols-outlined" aria-hidden="true">add_a_photo</span>
                        Foto setelah disimpan
                    </span>
                </div>

                @error('items.' . $index . '.condition')
                <p class="ui-field-error">{{ $message }}</p>
                @enderror
            </x-glass-card>
        </li>
        @endforeach
    </ol>

    <x-glass-card level="subtle" class="p-5 sm:p-6">
        <x-glass-textarea
            label="Catatan Umum Check-in"
            id="general-notes"
            name="notes"
            rows="3"
            maxlength="3000"
            placeholder="Mis. serah terima kunci, meteran listrik, kondisi umum kamar (opsional)..." />
    </x-glass-card>

    {{-- Ringkasan & submit --}}
    <x-glass-card level="subtle" class="ui-action-bar">
        <div class="space-y-1">
            <p class="text-sm font-semibold" data-inspection-progress aria-live="polite">0 dari {{ $items->count() }} item dinilai</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($kondisiOptions as $value => $label)
                <x-glass-badge :tone="$kondisiTones[$value]" data-count-for="{{ $value }}" data-count-label="{{ $label }}">{{ $label }}: 0</x-glass-badge>
                @endforeach
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <x-glass-button :href="route('inspeksi.index')" variant="secondary" :block="false">Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                Selesaikan Inspeksi
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </x-glass-button>
        </div>
    </x-glass-card>
    @endif
</form>
@endsection

@push('scripts')
@include('inspeksi.partials.progress-script')
@endpush
