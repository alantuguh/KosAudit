@extends('layouts.glass')

@section('title', 'Ubah Kamar ' . $room->room_number)

@section('content')
@php
    $current = $room->masterItems->keyBy('id');
    $hasOld = old('_token') !== null;
    $types = ['Standar' => 'Standar', 'AC' => 'AC', 'AC + KM Dalam' => 'Deluxe (AC + KM Dalam)'];
    if (! array_key_exists($room->type, $types)) {
        $types = [$room->type => $room->type] + $types;
    }
@endphp

<x-glass-page-header
    eyebrow="Data Kamar"
    :title="'Ubah Kamar ' . $room->room_number"
    description="Perbarui data unit dan daftar barang yang diperiksa saat inspeksi.">
    <x-slot:breadcrumb>
        <a href="{{ route('kamar.index') }}">Data Kamar</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <a href="{{ route('kamar.show', $room->room_number) }}">Kamar {{ $room->room_number }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Ubah</span>
    </x-slot:breadcrumb>
    <x-slot:actions>
        <x-glass-button :href="route('kamar.show', $room->room_number)" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Kembali
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

@unless ($editable)
<x-glass-alert type="warning">{{ $lockMessage }}</x-glass-alert>
@endunless

<x-glass-card level="subtle" class="p-6">
    <form method="POST" action="{{ route('kamar.update', $room) }}" class="ui-modal-form" data-submit-once novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="items_sync" value="1">

        @error('room')<x-glass-alert type="danger">{{ $message }}</x-glass-alert>@enderror

        <fieldset class="space-y-5" @disabled(! $editable)>
            <div class="ui-form-grid">
                <x-glass-input label="Nomor Kamar" id="room_number" name="room_number" :value="old('room_number', $room->room_number)" required maxlength="10" autocomplete="off" />
                <x-glass-select label="Tipe Kamar" id="type" name="type" required :value="old('type', $room->type)" :options="$types" />
                <div class="ui-field">
                    <x-glass-input label="Harga Sewa per Bulan (Rp)" id="monthly_price" name="monthly_price" type="number" :value="old('monthly_price', $room->monthly_price)" required min="0" step="50000" inputmode="numeric" />
                    <p class="ui-hint">Angka saja, tanpa titik. Contoh: 1500000</p>
                </div>
                <x-glass-select label="Status" id="status" name="status" :value="old('status', $room->status->value)"
                    :options="['kosong' => 'Kosong (Siap Huni)', 'butuh_perbaikan' => 'Butuh Perbaikan']" />
            </div>

            <x-glass-input label="Deskripsi" id="description" name="description" :value="old('description', $room->description)" maxlength="1000"
                placeholder="Contoh: Lantai 1, sayap timur, jendela menghadap taman" />

            <fieldset class="ui-field">
                <legend class="ui-label flex w-full items-center justify-between gap-3">
                    Barang yang Diperiksa Saat Inspeksi
                    <span class="ui-caption" data-picker-count aria-live="polite"></span>
                </legend>
                @if ($masterItems->isEmpty())
                <p class="ui-inset ui-body-sm">Belum ada barang inventaris. Tambahkan dulu di menu <a href="{{ route('barang.index') }}" class="ui-link">Barang Inventaris</a>.</p>
                @else
                <div class="ui-inset ui-picker" data-picker>
                    @foreach ($masterItems as $index => $item)
                    @php
                        $checked = $hasOld
                            ? (string) old("items.$index.master_item_id") === (string) $item->id
                            : $current->has($item->id);
                        $qty = $hasOld ? old("items.$index.quantity", 1) : ($current->get($item->id)?->pivot->quantity ?? 1);
                    @endphp
                    <div class="ui-picker-item">
                        <x-glass-checkbox name="items[{{ $index }}][master_item_id]" value="{{ $item->id }}" :label="$item->name" :checked="$checked" data-picker-toggle />
                        <input type="number" name="items[{{ $index }}][quantity]" value="{{ $qty }}" min="1" max="255" inputmode="numeric"
                            class="ui-glass-input ui-picker-qty" aria-label="Jumlah {{ $item->name }}" @disabled(! $checked)>
                    </div>
                    @endforeach
                </div>
                @endif
                @php $itemsError = collect($errors->getMessages())->first(fn ($m, $k) => str_starts_with($k, 'items'))[0] ?? null; @endphp
                @if ($itemsError)
                <p class="ui-field-error">{{ $itemsError }}</p>
                @else
                <p class="ui-hint">Centang barang yang ada di kamar lalu atur jumlahnya. Perubahan berlaku untuk inspeksi berikutnya; hasil inspeksi lama tidak berubah.</p>
                @endif
            </fieldset>
        </fieldset>

        <div class="flex flex-wrap justify-end gap-3 pt-2">
            <x-glass-button :href="route('kamar.show', $room->room_number)" variant="secondary" :block="false">Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false" :disabled="! $editable">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Perubahan
            </x-glass-button>
        </div>
    </form>
</x-glass-card>
@endsection

@push('scripts')
<script>
    (() => {
        const picker = document.querySelector("[data-picker]");
        const counter = document.querySelector("[data-picker-count]");

        if (!picker) {
            return;
        }

        function updateCount() {
            const total = picker.querySelectorAll("[data-picker-toggle]:checked").length;
            counter.textContent = total ? total + " dipilih" : "";
        }

        // Jumlah hanya aktif (dan terkirim) bila item dicentang.
        picker.addEventListener("change", (event) => {
            const toggle = event.target.closest("[data-picker-toggle]");

            if (!toggle) {
                return;
            }

            const qty = toggle.closest(".ui-picker-item").querySelector(".ui-picker-qty");
            qty.disabled = !toggle.checked;

            updateCount();
        });

        updateCount();
    })();
</script>
@endpush
