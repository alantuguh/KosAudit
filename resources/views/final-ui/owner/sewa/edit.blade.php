@extends('layouts.glass')
@section('title', 'Ubah Kontrak Sewa')
@section('content')
@include('final-ui.styles')
@php
    $roomLabels = ['kosong' => 'Kosong', 'terisi' => 'Terisi', 'butuh_perbaikan' => 'Butuh Perbaikan'];
@endphp
<div class="fi space-y-5">
    <x-glass-page-header eyebrow="Kontrak & Deposit" :title="'Ubah Kontrak ' . $rental->rental_code" description="Hanya kontrak Terjadwal yang dapat diubah. Kamar menjadi Terisi saat Check-in, bukan saat kontrak disimpan.">
        <x-slot:breadcrumb>
            <a href="{{ route('sewa.index') }}">Kontrak Sewa</a> /
            <a href="{{ route('sewa.show', $rental) }}">{{ $rental->rental_code }}</a> / <span>Ubah</span>
        </x-slot:breadcrumb>
    </x-glass-page-header>

    @if($errors->any())
        <div class="fi-alert" role="alert">
            {{ $errors->has('rental') ? $errors->first('rental') : 'Periksa kembali isian yang ditandai.' }}
        </div>
    @endif

    <section class="fi-panel">
        <form action="{{ route('sewa.update', $rental) }}" method="POST" class="space-y-4" novalidate>
            @csrf
            @method('PUT')
            <div class="fi-form-grid">
                <label class="fi-field">Nama Penghuni
                    <select class="fi-input" name="tenant_id" required
                            @error('tenant_id') aria-invalid="true" aria-describedby="tenant-error" @enderror>
                        <option value="">Pilih Penghuni</option>
                        @foreach($tenants as $tenant)
                            <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $rental->tenant_id) === $tenant->id)>{{ $tenant->name }} · {{ $tenant->email }}</option>
                        @endforeach
                    </select>
                    @error('tenant_id')<span id="tenant-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Nomor Kamar
                    <select class="fi-input" name="room_id" required
                            @error('room_id') aria-invalid="true" aria-describedby="room-error" @enderror>
                        <option value="">Pilih Kamar</option>
                        @foreach($rooms as $room)
                            <option value="{{ $room->id }}" @selected((int) old('room_id', $rental->room_id) === $room->id)>
                                {{ $room->room_number }} · {{ $roomLabels[$room->status->value] ?? $room->status->value }}{{ $room->id === $rental->room_id ? ' (kamar saat ini)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('room_id')<span id="room-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Tanggal mulai sewa
                    <input class="fi-input" type="date" name="start_date" required
                           value="{{ old('start_date', $rental->start_date->toDateString()) }}"
                           @error('start_date') aria-invalid="true" aria-describedby="start-error" @enderror>
                    @error('start_date')<span id="start-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Tanggal selesai sewa (opsional)
                    <input class="fi-input" type="date" name="end_date"
                           value="{{ old('end_date', $rental->end_date?->toDateString()) }}"
                           @error('end_date') aria-invalid="true" aria-describedby="end-error" @enderror>
                    @error('end_date')<span id="end-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Nominal deposit (Rp)
                    <input class="fi-input" type="number" min="0" step="1" name="deposit_amount" required
                           value="{{ old('deposit_amount', $rental->deposit_amount) }}"
                           @error('deposit_amount') aria-invalid="true" aria-describedby="deposit-error" @enderror>
                    @error('deposit_amount')<span id="deposit-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
                <label class="fi-field">Catatan (opsional)
                    <textarea class="fi-input" name="notes" rows="3" maxlength="2000"
                              @error('notes') aria-invalid="true" aria-describedby="notes-error" @enderror>{{ old('notes', $rental->notes) }}</textarea>
                    @error('notes')<span id="notes-error" class="fi-error">{{ $message }}</span>@enderror
                </label>
            </div>
            <div class="fi-actions">
                <button type="submit" class="fi-btn fi-btn-primary">Simpan Perubahan</button>
                <a class="fi-link" href="{{ route('sewa.show', $rental) }}">Batal</a>
            </div>
        </form>
    </section>
</div>
@endsection
