@extends('layouts.glass')

@section('title', 'Inspeksi Check-out')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;

    $kondisiOptions = ['baik' => 'Baik', 'lecet' => 'Lecet', 'rusak' => 'Rusak', 'tidak_ada' => 'Tidak Ada'];
    $kondisiTones = ['baik' => 'success', 'lecet' => 'warning', 'rusak' => 'danger', 'tidak_ada' => 'neutral'];
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : 'Belum ditentukan';
    $periode = $fmt($rental->start_date) . ' – ' . $fmt($rental->end_date);
    $initialByOrder = $initialItems->keyBy('sort_order');
    $maxPhotos = 5;
@endphp

<x-glass-page-header
    :title="'Inspeksi Kamar ' . $room->room_number"
    :description="'Penghuni: ' . $tenant->name . ' • Periode ' . $periode . ' • Check-in final ' . $fmt($checkIn->completed_at)">
    <x-slot:breadcrumb>
        <a href="{{ route('kamar.show', $room->room_number) }}">Kamar {{ $room->room_number }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <a href="{{ route('inspeksi.index') }}">Daftar Inspeksi</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Form Check-out</span>
    </x-slot:breadcrumb>

    <x-slot:actions>
        @include('inspeksi.partials.type-switch', ['type' => 'check_out'])
    </x-slot:actions>
</x-glass-page-header>

@unless ($eligibleDate)
<x-glass-alert type="warning" title="Belum masuk tanggal Check-out">
    Draft dan finalisasi tersedia pada atau setelah {{ $fmt($rental->end_date) }} (WIB). Jangan mengubah tanggal kontrak untuk melewati aturan.
</x-glass-alert>
@endunless

@if (! $draft)
{{-- Langkah 1: belum ada draft --}}
<x-glass-card level="premium" class="p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div class="flex items-start gap-4">
            <span class="ui-icon-tile ui-tone-warning">
                <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
            </span>
            <div class="space-y-1">
                <h2 class="ui-heading-md">Mulai Draft Check-out</h2>
                <p class="ui-body-sm">Draft menyalin {{ $initialItems->count() }} item dari hasil Check-in tanpa mengubah kontrak maupun status kamar.</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <x-glass-button :href="route('inspeksi.index')" variant="secondary" :block="false">Kembali</x-glass-button>
            @if ($eligibleDate)
            <form method="POST" action="{{ route('inspeksi.checkout.start', ['rental' => $rental->id]) }}" data-submit-once>
                @csrf
                <x-glass-button type="submit" variant="primary" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">add_task</span>
                    Buat Draft Check-out
                </x-glass-button>
            </form>
            @endif
        </div>
    </div>
</x-glass-card>

<ol class="flex flex-col gap-3" aria-label="Snapshot Check-in">
    @foreach ($initialItems as $initial)
    <li>
        <x-glass-card level="subtle" class="flex flex-wrap items-center justify-between gap-3 p-4">
            <div class="flex min-w-0 items-center gap-3">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($initial->item_name_snapshot) }}</span>
                </span>
                <x-glass-badge tone="neutral">{{ ItemIcon::code($initial->sort_order) }}</x-glass-badge>
                <span class="text-sm font-semibold">{{ $initial->item_name_snapshot }}</span>
            </div>
            <span class="flex items-center gap-2">
                <span class="ui-caption">Check-in</span>
                <x-glass-badge :status="StatusLabel::condition($initial->condition)" />
            </span>
        </x-glass-card>
    </li>
    @endforeach
</ol>
@else
{{-- Langkah 2–4: draft kondisi akhir, foto, finalisasi --}}
<x-glass-alert type="info">
    Kondisi <strong>Lecet, Rusak, atau Tidak Ada</strong> wajib memiliki minimal satu foto; <strong>Rusak / Tidak Ada</strong> juga wajib bercatatan. Draft boleh disimpan berkali-kali sebelum diselesaikan.
</x-glass-alert>

<form
    id="checkout-draft-form"
    method="POST"
    action="{{ route('inspeksi.checkout.draft', ['rental' => $rental->id]) }}"
    class="flex flex-col gap-6"
    data-inspection-form
    data-checkout-draft>
    @csrf

    <ol class="flex flex-col gap-4" aria-label="Daftar periksa item">
        @foreach ($items as $index => $item)
        @php
            $initial = $initialByOrder->get($item->sort_order);
            $photoCount = $item->photos->count();
        @endphp
        <li>
            <x-glass-card level="subtle" class="space-y-4 p-5 sm:p-6" data-inspection-item>
                <input type="hidden" name="items[{{ $index }}][inspection_item_id]" value="{{ $item->id }}">

                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="ui-icon-tile ui-tone-brand">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item->item_name_snapshot) }}</span>
                        </span>
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-glass-badge tone="neutral">{{ ItemIcon::code($item->sort_order) }}</x-glass-badge>
                                <h2 class="text-sm font-semibold">{{ $item->item_name_snapshot }}</h2>
                            </div>
                            <p class="ui-body-sm">
                                Jumlah {{ $item->quantity_snapshot }} • Awal:
                                <strong>{{ StatusLabel::condition($initial?->condition) }}</strong>{{ $initial?->notes ? ' — ' . $initial->notes : '' }}
                            </p>
                        </div>
                    </div>

                    <x-glass-segmented
                        :name="'items[' . $index . '][condition]'"
                        :label="'Kondisi akhir ' . $item->item_name_snapshot"
                        :hide-label="true"
                        :value="$item->condition"
                        :options="$kondisiOptions"
                        :tones="$kondisiTones"
                        class="shrink-0" />
                </div>

                <div class="ui-inset flex flex-col gap-3 md:flex-row md:items-center">
                    <div class="flex-1">
                        <x-glass-input
                            :id="'catatan-' . $item->id"
                            :name="'items[' . $index . '][notes]'"
                            :value="old('items.' . $index . '.notes', $item->notes)"
                            maxlength="1000"
                            :aria-label="'Catatan akhir ' . $item->item_name_snapshot"
                            placeholder="Rincian kondisi atau catatan kerusakan..." />
                    </div>

                    @if ($photoCount < $maxPhotos && $eligibleDate)
                    <label class="ui-btn ui-btn-secondary ui-upload shrink-0">
                        <span class="material-symbols-outlined" aria-hidden="true">add_a_photo</span>
                        <span class="ui-upload-name">Unggah Foto</span>
                        <input
                            type="file"
                            name="photo"
                            form="photo-form-{{ $item->id }}"
                            accept="image/jpeg,image/png,image/webp"
                            data-photo-input
                            aria-label="Foto bukti {{ $item->item_name_snapshot }}">
                    </label>
                    @endif
                </div>

                @if ($photoCount > 0)
                <div class="space-y-2">
                    <p class="ui-caption">{{ $photoCount }}/{{ $maxPhotos }} foto bukti</p>
                    <ul class="ui-thumbs">
                        @foreach ($item->photos as $photo)
                        @php $src = route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $photo->id]); @endphp
                        <li>
                            <a href="{{ $src }}" target="_blank" rel="noopener noreferrer" class="ui-thumb">
                                <img src="{{ $src }}" alt="Bukti {{ $item->item_name_snapshot }} {{ $loop->iteration }}" loading="lazy">
                            </a>
                            <span class="ui-caption">{{ $photo->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @endif
            </x-glass-card>
        </li>
        @endforeach
    </ol>

    <x-glass-card level="subtle" class="p-5 sm:p-6">
        <x-glass-textarea
            label="Catatan Umum Check-out"
            id="checkout-general"
            name="notes"
            rows="3"
            maxlength="3000"
            :value="$draft->notes"
            placeholder="Ringkasan serah terima kunci, meteran, dan kondisi umum..." />
    </x-glass-card>

    {{-- Ringkasan & aksi --}}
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
            <x-glass-button type="submit" variant="secondary" :block="false" data-skip-validation>
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Draft
            </x-glass-button>
            @if ($eligibleDate)
            <x-glass-button type="button" variant="primary" :block="false" data-finalize-checkout>
                Selesaikan Inspeksi
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </x-glass-button>
            @endif
        </div>
    </x-glass-card>
</form>

{{-- Form unggah foto per item (di luar form draft; input file terhubung via atribut form) --}}
@foreach ($items as $item)
<form id="photo-form-{{ $item->id }}" method="POST" enctype="multipart/form-data" hidden
    action="{{ route('inspeksi.checkout.photo.upload', ['rental' => $rental->id, 'item' => $item->id]) }}">
    @csrf
</form>
@endforeach

<form id="checkout-finalize-form" method="POST" hidden action="{{ route('inspeksi.checkout.store', ['rental' => $rental->id]) }}">
    @csrf
    <input type="hidden" name="confirm" value="1">
</form>
@endif
@endsection

@push('scripts')
@include('inspeksi.partials.progress-script')
@if ($draft)
<script>
    (() => {
        const draft = document.getElementById('checkout-draft-form');
        if (!draft) {
            return;
        }

        let dirty = false;
        draft.addEventListener('input', () => { dirty = true; });
        draft.addEventListener('change', () => { dirty = true; });
        draft.addEventListener('submit', () => { dirty = false; });

        // Simpan draft di latar belakang agar perubahan tidak hilang saat unggah foto / finalisasi.
        async function saveDraft() {
            if (!dirty) {
                return true;
            }

            const response = await fetch(draft.action, {
                method: 'POST',
                body: new FormData(draft),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            dirty = false;
            return response.ok;
        }

        const busy = (button) => {
            button.setAttribute('aria-busy', 'true');
            button.disabled = true;
        };

        // Pilih foto -> simpan draft -> kirim form foto item tersebut.
        draft.addEventListener('change', async (event) => {
            const input = event.target.closest('[data-photo-input]');
            if (!input || !input.files.length) {
                return;
            }

            const label = input.closest('.ui-upload');
            label?.querySelector('.ui-upload-name')?.replaceChildren('Mengunggah…');
            label?.classList.add('is-busy');

            await saveDraft();
            document.getElementById(input.getAttribute('form'))?.submit();
        });

        // Selesaikan -> konfirmasi -> simpan draft -> finalisasi.
        document.querySelector('[data-finalize-checkout]')?.addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const unrated = Array.from(document.querySelectorAll('[data-inspection-item]'))
                .find((item) => !item.querySelector('input[type="radio"]:checked'));

            if (unrated) {
                unrated.scrollIntoView({ behavior: 'smooth', block: 'center' });
                alert('Masih ada item yang belum dinilai. Pilih kondisi akhir untuk setiap item.');
                return;
            }

            if (!confirm('Selesaikan Check-out? Hasil dikunci, kontrak menjadi Check-out Selesai, dan status kamar diperbarui.')) {
                return;
            }

            busy(button);
            dirty = true;
            await saveDraft();
            document.getElementById('checkout-finalize-form').submit();
        });
    })();
</script>
@endif
@endpush
