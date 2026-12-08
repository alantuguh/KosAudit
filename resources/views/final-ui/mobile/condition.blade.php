@extends('layouts.glass-mobile')

@section('title', 'Kondisi Kamar')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;

    $before = $checkIn ? collect($items->get($checkIn->id, []))->keyBy('sort_order') : collect();
    $after = $checkOut ? collect($items->get($checkOut->id, []))->keyBy('sort_order') : collect();
    $orders = $before->keys()->merge($after->keys())->unique()->sort()->values();
    $charges = $depositItems->keyBy('item');
    $severity = ['baik' => 0, 'lecet' => 1, 'rusak' => 2, 'tidak_ada' => 3];

    $rows = $orders->map(function ($order) use ($before, $after, $photos, $charges, $severity) {
        $in = $before->get($order);
        $out = $after->get($order);
        $name = $in?->item_name_snapshot ?? $out?->item_name_snapshot;
        $worse = $in && $out && ($severity[$out->condition] ?? 0) > ($severity[$in->condition] ?? 0);
        $charge = $charges->get($name);

        return [
            'name' => $name,
            'in' => $in,
            'out' => $out,
            'worse' => $worse,
            'charge' => $charge,
            'photoIn' => $in ? $photos->where('inspection_item_id', $in->id)->first() : null,
            'photoOut' => $out ? $photos->where('inspection_item_id', $out->id)->first() : null,
            'tag' => ($worse || ($out?->notes) || ($in && ! $out && $in->condition !== 'baik')) ? 'catatan' : 'baik',
        ];
    });

    $temuan = $rows->where('worse', true);
    $klaim = (int) ($deposit->deduction_total ?? 0);
@endphp

<x-glass-page-header
    eyebrow="Audit Check-in vs Check-out"
    :title="$rental ? 'Kondisi Kamar ' . $rental->room_number : 'Kondisi Kamar'"
    :description="$rental ? 'Hanya pemeriksaan final dari kontrak ' . $rental->rental_code . '. Catatan dan foto bersifat privat.' : 'Belum ada kontrak untuk ditampilkan.'" />

@if (! $rental || (! $checkIn && ! $checkOut))
<x-glass-empty-state icon="fact_check" title="Belum ada inspeksi final">
    Data kondisi barang tampil setelah inspeksi check-in selesai.
</x-glass-empty-state>
@else
<x-glass-card level="subtle" class="flex items-center justify-between gap-3 p-5">
    <div>
        <p class="font-semibold">{{ $checkOut ? $temuan->count() . ' item menurun kualitasnya' : $rows->count() . ' item tercatat saat check-in' }}</p>
        <p class="ui-caption">Check-in {{ $checkIn ? TP::date($checkIn->completed_at, 'd M Y') : '—' }} • Check-out {{ $checkOut ? TP::date($checkOut->completed_at, 'd M Y') : 'belum' }}</p>
    </div>
    <div class="text-right">
        <p class="ui-caption">Klaim pengelola</p>
        <p class="ui-num ui-text-danger font-bold">{{ $deposit ? StatusLabel::rupiah($klaim) : '—' }}</p>
    </div>
</x-glass-card>

<div class="ui-filter-group" role="group" aria-label="Filter temuan" data-feed-filters>
    <button type="button" class="ui-chip" data-feed-filter="all" aria-pressed="true">Semua ({{ $rows->count() }})</button>
    <button type="button" class="ui-chip" data-feed-filter="catatan" aria-pressed="false">Ada catatan ({{ $rows->where('tag', 'catatan')->count() }})</button>
    <button type="button" class="ui-chip" data-feed-filter="baik" aria-pressed="false">Sesuai ({{ $rows->where('tag', 'baik')->count() }})</button>
</div>

<ol class="flex flex-col gap-3" data-feed>
    @foreach ($rows as $row)
    <li data-feed-tag="{{ $row['tag'] }}">
        <x-glass-card level="subtle" :class="\Illuminate\Support\Arr::toCssClasses(['space-y-3 p-4', 'ui-flag ui-tone-danger' => $row['worse']])">
            <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                    <span @class(['ui-icon-tile ui-icon-tile-sm', 'ui-tone-danger' => $row['worse'], 'ui-tone-brand' => ! $row['worse']])>
                        <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($row['name']) }}</span>
                    </span>
                    <div class="min-w-0 space-y-1">
                        <h2 class="text-sm font-semibold">{{ $row['name'] }}</h2>
                        <x-glass-badge :status="StatusLabel::condition($row['out']?->condition ?? $row['in']?->condition)">
                            {{ StatusLabel::condition($row['in']?->condition) }}{{ $row['out'] ? ' → ' . StatusLabel::condition($row['out']->condition) : '' }}
                        </x-glass-badge>
                    </div>
                </div>
                <div class="text-right">
                    <p class="ui-caption">{{ $row['charge'] && $row['charge']['decision'] === 'charged' ? 'Potongan diajukan' : 'Biaya' }}</p>
                    <p @class(['ui-num text-sm font-semibold', 'ui-text-danger' => $row['charge'] && $row['charge']['decision'] === 'charged'])>
                        {{ $row['charge'] && $row['charge']['decision'] === 'charged' ? StatusLabel::rupiah($row['charge']['amount']) : 'Rp 0' }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                @foreach ([['Check-in', $row['photoIn'], $row['in'], 'success'], ['Check-out', $row['photoOut'], $row['out'], $row['worse'] ? 'danger' : 'neutral']] as [$fase, $photo, $entry, $tone])
                <div class="space-y-1">
                    @if ($photo)
                    <a href="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" target="_blank" rel="noopener noreferrer" class="ui-photo-real">
                        <img src="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" alt="Bukti foto {{ $row['name'] }} pada {{ $fase }}" loading="lazy">
                        <x-glass-badge :tone="$tone" class="ui-photo-tag">{{ $fase }}</x-glass-badge>
                    </a>
                    @else
                    <div class="ui-photo">
                        <span class="material-symbols-outlined" aria-hidden="true">image</span>
                        <x-glass-badge :tone="$tone" class="ui-photo-tag">{{ $fase }}</x-glass-badge>
                    </div>
                    @endif
                    <p class="ui-caption leading-snug">{{ $entry ? ($entry->notes ?: StatusLabel::condition($entry->condition)) : 'Belum diperiksa' }}</p>
                </div>
                @endforeach
            </div>

            @if ($row['charge'] && ! empty($row['charge']['reason']))
            <div class="ui-inset space-y-1">
                <p class="ui-label">Catatan pengelola</p>
                <p class="ui-quote">“{{ $row['charge']['reason'] }}”</p>
            </div>
            @endif
        </x-glass-card>
    </li>
    @endforeach
</ol>

@if ($deposit)
<x-glass-card level="subtle" class="ui-action-bar">
    <div>
        <p class="ui-caption">Sisa deposit dikembalikan</p>
        <p class="ui-num font-bold">{{ StatusLabel::rupiah($deposit->refund_amount) }} <span class="ui-caption font-normal">/ {{ StatusLabel::rupiah($deposit->deposit_amount) }}</span></p>
    </div>
    <x-glass-button :href="route('mobile.deposit')" variant="primary" :block="false">Lanjut</x-glass-button>
</x-glass-card>
@endif
@endif
@endsection

@push('scripts')
<script>
    // Filter feed kondisi (Semua / Ada catatan / Sesuai).
    document.querySelector('[data-feed-filters]')?.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-feed-filter]');
        if (!chip) {
            return;
        }

        const value = chip.dataset.feedFilter;
        chip.parentElement.querySelectorAll('[data-feed-filter]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        document.querySelectorAll('[data-feed] > [data-feed-tag]').forEach((li) => {
            li.hidden = value !== 'all' && li.dataset.feedTag !== value;
        });
    });
</script>
@endpush
