@extends('layouts.glass')

@section('title', 'Koreksi Inspeksi')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    $typeLabel = $inspection->type === 'check_out' ? 'Check-out' : 'Check-in';
    $photoUrl = fn ($p) => $inspection->type === 'check_out'
        ? route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $p->id])
        : route('inspeksi.evidence.image', ['inspection' => $inspection->id, 'photo' => $p->id]);
    $conditions = ['baik' => 'Baik', 'lecet' => 'Lecet', 'rusak' => 'Rusak', 'tidak_ada' => 'Tidak Ada / Hilang'];
@endphp

<x-glass-page-header
    eyebrow="Koreksi Inspeksi Final"
    :title="'Koreksi ' . $typeLabel . ' Kamar ' . $room->room_number"
    :description="'Penghuni: ' . $tenant->name . ' • ' . $rental->rental_code . ' • Difinalkan ' . \Carbon\Carbon::parse($inspection->completed_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i')">
    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.index')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Daftar Inspeksi
        </x-glass-button>
        @if ($other)
        <x-glass-button :href="route('inspeksi.koreksi', ['inspection' => $other->id])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">swap_horiz</span>
            Koreksi {{ $other->type === 'check_out' ? 'Check-out' : 'Check-in' }}
        </x-glass-button>
        @endif
        @if ($rental->status === 'checkout_done')
        <x-glass-button :href="route('deposit.audit.show', ['rental' => $rental->id])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">account_balance_wallet</span>
            Audit Deposit
        </x-glass-button>
        @endif
    </x-slot:actions>
</x-glass-page-header>

<x-glass-alert :type="$allowed ? 'info' : 'warning'">
    {{ $lockMessage }} Nilai lama tidak dihapus — setiap koreksi tercatat beserta alasan, pelaku, dan waktunya, serta diberitahukan ke Penghuni.
</x-glass-alert>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
    <x-glass-card level="subtle" class="ui-table-card xl:col-span-2">
        <div class="ui-table-toolbar">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Item Inspeksi {{ $typeLabel }}</h2>
                <p class="ui-body-sm">Pilih item yang salah input, lalu isi kondisi yang benar dan alasan koreksi.</p>
            </div>
        </div>
        <div class="ui-table-scroll">
            <table class="ui-table ui-table-stack">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Kondisi</th>
                        <th scope="col">Catatan &amp; Foto</th>
                        <th scope="col" class="ui-cell-end"><span class="sr-only">Koreksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($inspection->items as $item)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item->item_name_snapshot) }}</span></span>
                                <div>
                                    <p class="font-semibold leading-tight">{{ $item->item_name_snapshot }}</p>
                                    <p class="ui-caption">{{ ItemIcon::code($item->sort_order) }} • {{ $item->quantity_snapshot }} unit</p>
                                </div>
                            </div>
                        </td>
                        <td data-label="Kondisi"><x-glass-badge :status="StatusLabel::condition($item->condition)" /></td>
                        <td data-label="Catatan" class="max-w-xs">
                            <p class="ui-body-sm">{{ $item->notes ?: '—' }}</p>
                            @if ($item->photos->isNotEmpty())
                            <ul class="ui-thumbs mt-2">
                                @foreach ($item->photos->take(3) as $p)
                                <li style="width:4rem"><a href="{{ $photoUrl($p) }}" target="_blank" rel="noopener" class="ui-thumb"><img src="{{ $photoUrl($p) }}" alt="Foto {{ $item->item_name_snapshot }}" loading="lazy"></a></li>
                                @endforeach
                            </ul>
                            @endif
                        </td>
                        <td class="ui-cell-end">
                            @if ($allowed)
                            <button type="button" class="ui-icon-btn" data-modal-open="modal-correct-{{ $item->id }}" title="Koreksi item" aria-label="Koreksi {{ $item->item_name_snapshot }}">
                                <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
                            </button>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-glass-card>

    <x-glass-card level="subtle" class="space-y-3 p-6">
        <h2 class="ui-heading-md">Riwayat Koreksi</h2>
        @forelse ($corrections as $c)
        <div class="ui-inset space-y-1">
            <p class="font-semibold">{{ $c->item_name }}</p>
            <p class="ui-body-sm">{{ StatusLabel::condition($c->old_condition) }} → <strong>{{ StatusLabel::condition($c->new_condition) }}</strong></p>
            <p class="ui-caption">Alasan: {{ $c->reason }}</p>
            <p class="ui-caption">{{ $c->author }} • {{ \Carbon\Carbon::parse($c->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</p>
        </div>
        @empty
        <p class="ui-body-sm">Belum ada koreksi untuk inspeksi ini.</p>
        @endforelse
    </x-glass-card>
</div>

@if ($allowed)
@foreach ($inspection->items as $item)
<x-glass-modal :id="'modal-correct-' . $item->id" :title="'Koreksi: ' . $item->item_name_snapshot"
    :description="'Kondisi saat ini: ' . StatusLabel::condition($item->condition) . '. Koreksi tercatat permanen dan dikirim sebagai notifikasi ke Penghuni.'"
    :open="(string) old('item_id') === (string) $item->id && $errors->any()">
    <form method="POST" action="{{ route('inspeksi.koreksi.store', ['inspection' => $inspection->id]) }}" enctype="multipart/form-data" class="ui-modal-form" data-submit-once>
        @csrf
        <input type="hidden" name="item_id" value="{{ $item->id }}">
        <x-glass-select label="Kondisi yang benar" :id="'cond-' . $item->id" name="condition" :options="$conditions"
            :value="(string) old('item_id') === (string) $item->id ? old('condition') : $item->condition" />
        <x-glass-textarea label="Catatan kondisi" :id="'notes-' . $item->id" name="notes" rows="2" maxlength="1000"
            :value="(string) old('item_id') === (string) $item->id ? old('notes') : $item->notes" />
        <x-glass-textarea label="Alasan koreksi" :id="'reason-' . $item->id" name="reason" rows="2" minlength="10" maxlength="1000" required
            placeholder="Mis. salah pilih kondisi saat input; foto menunjukkan meja dalam keadaan baik." />
        <x-glass-input label="Foto bukti tambahan (opsional, wajib bila belum ada foto & kondisi bukan Baik)" :id="'photo-' . $item->id" name="photo" type="file" accept="image/jpeg,image/png,image/webp" />
        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Koreksi
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>
@endforeach
@endif
@endsection
