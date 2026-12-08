@extends('layouts.glass')

@section('title', 'Ubah Kontrak Sewa')

@section('content')
@php
    use App\Support\StatusLabel;

    $roomOptions = $rooms->mapWithKeys(fn ($room) => [
        $room->id => 'Kamar ' . $room->room_number . ' • ' . StatusLabel::room($room->status->value ?? $room->status)
            . ($room->id === $rental->room_id ? ' (kamar saat ini)' : ''),
    ])->all();
@endphp

<x-glass-page-header
    eyebrow="Kontrak & Deposit"
    :title="'Ubah Kontrak ' . $rental->rental_code"
    description="Hanya kontrak Terjadwal yang dapat diubah. Kamar menjadi Terisi saat Check-in, bukan saat kontrak disimpan.">
    <x-slot:breadcrumb>
        <a href="{{ route('sewa.index') }}">Kontrak Sewa</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <a href="{{ route('sewa.show', $rental) }}">{{ \Illuminate\Support\Str::limit($rental->rental_code, 18) }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Ubah</span>
    </x-slot:breadcrumb>
</x-glass-page-header>

<x-glass-card level="subtle" class="p-6">
    <form action="{{ route('sewa.update', $rental) }}" method="POST" class="ui-modal-form" novalidate data-submit-once>
        @csrf
        @method('PUT')

        <div class="ui-form-grid">
            <x-glass-select
                label="Penghuni"
                id="tenant_id"
                name="tenant_id"
                placeholder="Pilih penghuni"
                required
                :options="$tenants->mapWithKeys(fn ($t) => [$t->id => $t->name . ' • ' . $t->email])->all()"
                :value="old('tenant_id', $rental->tenant_id)" />

            <x-glass-select
                label="Kamar"
                id="room_id"
                name="room_id"
                placeholder="Pilih kamar"
                required
                :options="$roomOptions"
                :value="old('room_id', $rental->room_id)" />

            <x-glass-input label="Tanggal mulai sewa" id="start_date" name="start_date" type="date" required
                :value="old('start_date', $rental->start_date->toDateString())" />

            <div class="ui-field">
                <x-glass-input label="Tanggal selesai sewa (opsional)" id="end_date" name="end_date" type="date"
                    :value="old('end_date', $rental->end_date?->toDateString())" />
                <p class="ui-hint">Check-out dapat dilakukan mulai tanggal ini.</p>
            </div>

            <x-glass-input label="Nominal deposit (Rp)" id="deposit_amount" name="deposit_amount" type="number" min="0" step="1" required inputmode="numeric"
                :value="old('deposit_amount', $rental->deposit_amount)" />

            <x-glass-textarea label="Catatan (opsional)" id="notes" name="notes" rows="3" maxlength="2000" :value="$rental->notes" />
        </div>

        <div class="flex flex-wrap justify-end gap-3 pt-2">
            <x-glass-button :href="route('sewa.show', $rental)" variant="secondary" :block="false">Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Perubahan
            </x-glass-button>
        </div>
    </form>
</x-glass-card>
@endsection
