@extends('layouts.glass')

@section('title', 'Inspeksi Check-out')

@section('content')
@php
    $conditions = ['baik' => 'Baik', 'lecet' => 'Lecet', 'rusak' => 'Rusak', 'tidak_ada' => 'Tidak Ada'];
    $formatDate = fn ($value) => $value
        ? \Carbon\Carbon::parse($value)->locale('id')->translatedFormat('d F Y')
        : 'Belum ditentukan';
    $initialByOrder = $initialItems->keyBy('sort_order');
@endphp

<x-glass-page-header
    eyebrow="Audit Kondisi Akhir"
    title="Inspeksi Check-out"
    description="Buat draft, catat kondisi akhir barang, lampirkan foto sebelum finalisasi." />

@if (session('success'))
    <div class="ui-inset p-4 mb-4" role="status">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="ui-inset p-4 mb-4" role="alert">
        <p class="font-semibold">Periksa kembali data:</p>
        <ul class="list-disc pl-5 text-sm">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif

<x-glass-card level="subtle" class="p-6 space-y-4">
    <h2 class="ui-heading-md">Kontrak & Pemeriksaan Awal</h2>
    <dl class="ui-dl">
        <div><dt>Kode kontrak</dt><dd class="ui-num">{{ $rental->rental_code }}</dd></div>
        <div><dt>Penghuni</dt><dd>{{ $tenant->name }}</dd></div>
        <div><dt>Kamar</dt><dd>{{ $room->room_number }}</dd></div>
        <div><dt>Periode sewa</dt><dd>{{ $formatDate($rental->start_date) }} – {{ $formatDate($rental->end_date) }}</dd></div>
        <div><dt>Check-in final</dt><dd>{{ $formatDate($checkIn->completed_at) }}</dd></div>
        <div><dt>Snapshot awal</dt><dd>{{ $initialItems->count() }} jenis</dd></div>
        <div><dt>Status Check-out</dt><dd>{{ $draft ? 'Draft #' . $draft->id : 'Belum dibuat' }}</dd></div>
    </dl>
    @unless ($eligibleDate)
        <div class="ui-inset p-4" role="status">
            <strong>Belum masuk tanggal Check-out.</strong>
            <p class="ui-caption">Draft dan finalisasi tersedia pada atau setelah {{ $formatDate($rental->end_date) }} (WIB). Jangan mengubah tanggal kontrak untuk melewati aturan.</p>
        </div>
    @endunless
</x-glass-card>

@if (! $draft)
    <x-glass-card level="subtle" class="p-6 space-y-4 mt-6">
        <h2 class="ui-heading-md">Langkah 1 — Buat Draft Check-out</h2>
        <p class="ui-caption">Draft menyalin 13 snapshot item awal tanpa mengubah hasil Check-in, status kontrak maupun kamar.</p>
        @if ($eligibleDate)
            <form method="POST" action="{{ route('inspeksi.checkout.start', ['rental' => $rental->id]) }}" data-submit-once>
                @csrf
                <x-glass-button type="submit" variant="primary" :block="false">Buat Draft Check-out</x-glass-button>
            </form>
        @endif
        <x-glass-button :href="route('inspeksi.index')" variant="secondary" :block="false">Kembali ke Daftar Inspeksi</x-glass-button>
        <div class="ui-inset p-4 space-y-2">
            <h3 class="font-semibold">Snapshot Check-in (hanya baca)</h3>
            @foreach ($initialItems as $initial)
                <div class="flex justify-between items-center gap-3 text-sm">
                    <span>{{ $initial->sort_order }}. {{ $initial->item_name_snapshot }}</span>
                    <span class="ui-caption">{{ $conditions[$initial->condition] ?? 'Belum dicatat' }}</span>
                </div>
            @endforeach
        </div>
    </x-glass-card>
@else
    <form method="POST" action="{{ route('inspeksi.checkout.draft', ['rental' => $rental->id]) }}"
          class="checkout-form mt-6 space-y-5" data-submit-once>
        @csrf
        <x-glass-card level="subtle" class="p-6 space-y-5">
            <h2 class="ui-heading-md">Langkah 2 — Kondisi Akhir ({{ $items->count() }} jenis)</h2>
            <p class="ui-caption">Simpan draft sebelum berpindah ke unggah foto. Draft boleh berisi kondisi kosong dan belum memengaruhi status kamar.</p>

            @foreach ($items as $index => $item)
                @php $initial = $initialByOrder->get($item->sort_order); @endphp
                <section class="ui-inset p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h3 class="font-semibold">{{ $index + 1 }}. {{ $item->item_name_snapshot }}</h3>
                        <span class="ui-caption">Jumlah: {{ $item->quantity_snapshot }}</span>
                    </div>
                    <p class="ui-caption">Kondisi awal: <strong>{{ $conditions[$initial?->condition] ?? 'Belum dicatat' }}</strong>
                        @if ($initial?->notes) — {{ $initial->notes }} @endif
                    </p>
                    <input type="hidden" name="items[{{ $index }}][inspection_item_id]" value="{{ $item->id }}">

                    <label for="checkout-condition-{{ $item->id }}" class="block font-semibold text-sm">Kondisi akhir</label>
                    <select id="checkout-condition-{{ $item->id }}"
                            name="items[{{ $index }}][condition]" class="checkout-select">
                        <option value="">Belum diperiksa</option>
                        @foreach ($conditions as $value => $label)
                            <option value="{{ $value }}" @selected(old("items.$index.condition", $item->condition) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label for="checkout-note-{{ $item->id }}" class="block font-semibold text-sm">Catatan akhir</label>
                    <textarea id="checkout-note-{{ $item->id }}" name="items[{{ $index }}][notes]"
                              rows="2" maxlength="1000" class="checkout-textarea"
                              placeholder="Wajib untuk kondisi Rusak atau Tidak Ada...">{{ old("items.$index.notes", $item->notes) }}</textarea>
                    <p class="ui-caption">Bukti foto: {{ $item->photos->count() }}/5. Foto diperlukan untuk kondisi Lecet, Rusak, atau Tidak Ada sebelum final.</p>
                </section>
            @endforeach

            <label for="checkout-general" class="block font-semibold">Catatan umum</label>
            <textarea id="checkout-general" name="notes" maxlength="3000" rows="3"
                      class="checkout-textarea" placeholder="Ringkasan serah terima...">{{ old('notes', $draft->notes) }}</textarea>
        </x-glass-card>
        <div class="flex flex-wrap gap-3">
            <x-glass-button type="submit" variant="primary" :block="false">Simpan Draft</x-glass-button>
            <x-glass-button :href="route('inspeksi.index')" variant="secondary" :block="false">Daftar Inspeksi</x-glass-button>
        </div>
    </form>

    <x-glass-card level="subtle" class="p-6 space-y-5 mt-6">
        <h2 class="ui-heading-md">Langkah 3 — Foto Bukti Privat</h2>
        <p class="ui-caption">Setiap foto dicatat waktu unggahnya. Maksimal 5 foto/item; format JPG/PNG/WebP dan ukuran maksimal 3 MB. Foto tidak dapat ditambahkan setelah final.</p>
        @foreach ($items as $index => $item)
            <section class="ui-inset p-4 space-y-3">
                <div class="flex flex-wrap justify-between gap-2 items-center">
                    <h3 class="font-semibold">{{ $index + 1 }}. {{ $item->item_name_snapshot }}</h3>
                    <span class="ui-caption">{{ $item->photos->count() }}/5 foto</span>
                </div>
                @if ($item->photos->isNotEmpty())
                    <ul class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                        @foreach ($item->photos as $photo)
                            <li class="ui-inset p-2 space-y-1">
                                <a href="{{ route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $photo->id]) }}"
                                   target="_blank" rel="noopener noreferrer">
                                    <img src="{{ route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $photo->id]) }}"
                                         alt="Bukti {{ $item->item_name_snapshot }}"
                                         class="rounded-lg w-full aspect-square object-cover" loading="lazy">
                                </a>
                                <p class="ui-caption">{{ $photo->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($item->photos->count() < 5)
                    <form method="POST" enctype="multipart/form-data"
                          action="{{ route('inspeksi.checkout.photo.upload', ['rental' => $rental->id, 'item' => $item->id]) }}"
                          class="space-y-2" data-submit-once>
                        @csrf
                        <label class="block text-sm font-semibold" for="checkout-photo-{{ $item->id }}">Pilih foto</label>
                        <input id="checkout-photo-{{ $item->id }}" type="file" name="photo"
                               accept="image/jpeg,image/png,image/webp" required
                               class="block w-full text-sm">
                        <x-glass-button type="submit" variant="secondary" :block="false">Unggah Foto</x-glass-button>
                    </form>
                @endif
            </section>
        @endforeach
    </x-glass-card>

    <x-glass-card level="subtle" class="p-6 space-y-4 mt-6">
        <h2 class="ui-heading-md">Langkah 4 — Finalisasi</h2>
        <p class="ui-caption">Simpan draft kondisi terlebih dahulu. Finalisasi akan memeriksa 13 kondisi lengkap, catatan untuk Rusak/Tidak Ada dan foto untuk semua temuan tidak-baik. Status kamar dan kontrak baru berubah setelah berhasil.</p>
        <form method="POST" action="{{ route('inspeksi.checkout.store', ['rental' => $rental->id]) }}"
              data-submit-once onsubmit="return confirm('Finalisasi Check-out? Hasil akan dikunci dan status kontrak serta kamar berubah.');">
            @csrf
            <input type="hidden" name="confirm" value="1">
            <x-glass-button type="submit" variant="primary" :block="false">Finalisasi Check-out</x-glass-button>
        </form>
    </x-glass-card>
@endif
@endsection

@push('styles')
<style>
    .checkout-select, .checkout-textarea {
        display: block; width: 100%; min-height: 44px; padding: 11px 14px;
        background-color: #fff !important; color: #1f2937 !important;
        border: 1px solid #cbd5e1; border-radius: 12px;
        font: inherit; font-size: 14px;
    }
    .checkout-select { appearance: auto !important; cursor: pointer; }
    .checkout-select option { background: #fff; color: #1f2937; }
    .checkout-textarea { min-height: 80px; resize: vertical; }
    .checkout-select:focus, .checkout-textarea:focus {
        outline: 2px solid #86b99a; outline-offset: 2px;
    }
</style>
@endpush
