@extends('layouts.glass')

@section('title', 'Barang Inventaris')

@section('content')
@php
    $openAdd = $errors->any() && old('_form') === 'tambah';
    $openEdit = $errors->any() ? old('_edit') : null;
@endphp

<x-glass-page-header
    eyebrow="Data Kamar"
    title="Barang Inventaris"
    description="Daftar barang yang diperiksa saat inspeksi Check-in dan Check-out. Pilih barang untuk setiap kamar di menu Data Kamar.">
    <x-slot:actions>
        <x-glass-button :href="route('kamar.index')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">meeting_room</span>
            Data Kamar
        </x-glass-button>
        <x-glass-button type="button" variant="primary" :block="false" data-modal-open="modal-tambah-barang">
            <span class="material-symbols-outlined" aria-hidden="true">add</span>
            Tambah Barang
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

@if ($items->isEmpty())
<x-glass-empty-state icon="inventory_2" title="Belum ada barang inventaris">
    Tambahkan barang seperti Kasur, Lemari, AC, atau Meja agar dapat dipilih untuk setiap kamar dan diperiksa saat inspeksi.
</x-glass-empty-state>
@else
<x-glass-table
    id="barang-table"
    title="Daftar Barang"
    description="Barang yang diarsipkan tidak dapat dipilih lagi, tetapi riwayat inspeksi lama tetap tersimpan."
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25, 50]"
    search-placeholder="Cari nama barang..."
    info-label="barang">
    <x-slot:head>
        <tr>
            <th scope="col">Barang</th>
            <th scope="col">Deskripsi</th>
            <th scope="col" class="ui-cell-num">Dipakai di</th>
            <th scope="col" class="ui-cell-num">Riwayat Inspeksi</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>
    @foreach ($items as $item)
    <tr>
        <td>
            <div class="flex items-center gap-3">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">{{ \App\Support\ItemIcon::for($item->name) }}</span></span>
                <p class="font-semibold leading-tight">{{ $item->name }}</p>
            </div>
        </td>
        <td data-label="Deskripsi"><span class="ui-body-sm">{{ $item->description ?: '—' }}</span></td>
        <td data-label="Dipakai di" class="ui-cell-num">{{ $item->rooms_count }} kamar</td>
        <td data-label="Riwayat Inspeksi" class="ui-cell-num">{{ (int) ($inspected[$item->id] ?? 0) }} kali</td>
        <td class="ui-cell-end">
            <div class="ui-row-actions" style="flex-direction: row">
                <button type="button" class="ui-tool-btn" data-modal-open="modal-ubah-barang-{{ $item->id }}" aria-label="Ubah {{ $item->name }}">
                    <span class="material-symbols-outlined" aria-hidden="true">edit</span>Ubah
                </button>
                <button type="button" class="ui-tool-btn ui-tool-btn-danger" data-modal-open="modal-arsip-barang-{{ $item->id }}" aria-label="Arsipkan {{ $item->name }}">
                    <span class="material-symbols-outlined" aria-hidden="true">archive</span>Arsip
                </button>
            </div>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif

{{-- Modal: tambah barang --}}
<x-glass-modal id="modal-tambah-barang" title="Tambah Barang" description="Barang baru dapat langsung dipilih saat menambah atau mengubah kamar." :open="$openAdd">
    <form method="POST" action="{{ route('barang.store') }}" class="ui-modal-form" data-submit-once>
        @csrf
        <input type="hidden" name="_form" value="tambah">
        <x-glass-input label="Nama Barang" id="name" name="name" :value="$openAdd ? old('name') : ''" required maxlength="100" placeholder="Contoh: Kipas Angin" />
        <x-glass-input label="Deskripsi (opsional)" id="description" name="description" :value="$openAdd ? old('description') : ''" maxlength="255" placeholder="Contoh: Kipas dinding 16 inci" />
        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Barang
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>

@foreach ($items as $item)
{{-- Modal: ubah barang --}}
<x-glass-modal :id="'modal-ubah-barang-' . $item->id" :title="'Ubah: ' . $item->name"
    description="Perubahan nama berlaku untuk inspeksi berikutnya; hasil inspeksi lama tetap memakai nama saat itu."
    :open="(string) $openEdit === (string) $item->id">
    <form method="POST" action="{{ route('barang.update', $item) }}" class="ui-modal-form" data-submit-once>
        @csrf
        @method('PUT')
        <input type="hidden" name="_edit" value="{{ $item->id }}">
        @php $mine = (string) $openEdit === (string) $item->id; @endphp
        <x-glass-input label="Nama Barang" :id="'name-' . $item->id" name="name" :value="$mine ? old('name') : $item->name" required maxlength="100" />
        <x-glass-input label="Deskripsi (opsional)" :id="'description-' . $item->id" name="description" :value="$mine ? old('description') : $item->description" maxlength="255" />
        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Perubahan
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>

{{-- Modal: arsipkan barang --}}
<x-glass-modal :id="'modal-arsip-barang-' . $item->id" title="Arsipkan Barang"
    :description="'Barang ' . $item->name . ' tidak dapat dipilih lagi untuk kamar dan inspeksi baru. Riwayat inspeksi lama tetap tersimpan' . ($item->rooms_count > 0 ? '. Saat ini barang dipakai di ' . $item->rooms_count . ' kamar.' : '.')">
    <form method="POST" action="{{ route('barang.destroy', $item) }}" class="ui-modal-form" data-submit-once>
        @csrf
        @method('DELETE')
        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Kembali</x-glass-button>
            <x-glass-button type="submit" variant="danger" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">archive</span>
                Arsipkan Barang
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>
@endforeach
@endsection
