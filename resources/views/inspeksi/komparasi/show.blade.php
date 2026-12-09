@extends('layouts.glass')

@section('title', 'Hasil Komparasi Inspeksi')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;

    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') : '—';
    $fmtUpper = fn ($d) => mb_strtoupper($fmt($d));
    $periode = $fmt($rental->start_date) . ' – ' . $fmt($rental->end_date);

    $estimasi = $case
        ? StatusLabel::rupiah($case->deduction_total)
        : 'Belum diaudit';

    $resultLabel = [
        'memburuk' => ['Kondisi menurun', 'danger'],
        'membaik' => ['Kondisi membaik', 'success'],
        'tetap' => ['Tidak berubah', 'neutral'],
        'perlu_verifikasi' => ['Perlu verifikasi', 'warning'],
    ];
@endphp

<x-glass-page-header
    eyebrow="Hasil Komparasi • Check-in vs Check-out"
    :title="'Komparasi Kamar ' . $room->room_number"
    :description="'Penghuni: ' . $tenant->name . ' • Periode ' . $periode . ' • ' . $rental->rental_code">
    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.komparasi')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Daftar Komparasi
        </x-glass-button>

        <x-glass-button :href="route('deposit.audit.show', ['rental' => $rental->id])" variant="primary" :block="false">
            Hitung Deposit
            <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

{{-- Ringkasan --}}
<section aria-label="Ringkasan komparasi" class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:gap-6">
    <x-glass-stat-card label="Item Diperiksa" :value="$totals['total']" unit="Item" icon="checklist" tone="brand" subtitle="Check-in vs check-out" />
    <x-glass-stat-card label="Ada Temuan" :value="$totals['memburuk']" unit="Item" icon="error" tone="danger"
        :subtitle="'Kondisi menurun' . ($totals['perlu_verifikasi'] ? ' • ' . $totals['perlu_verifikasi'] . ' perlu verifikasi' : '')" />
    <x-glass-stat-card label="Estimasi Beban" :value="$estimasi" icon="payments" tone="warning"
        :subtitle="$case ? 'Status deposit • ' . StatusLabel::depositDetailed($case) : 'Mulai audit di Hitung Deposit'"
        class="col-span-2 lg:col-span-1" />
</section>

{{-- Kartu perbandingan --}}
<ol class="flex flex-col gap-4" aria-label="Perbandingan per item">
    @foreach ($rows as $row)
    @php
        $finding = $findings->get($row['sort_order']);
        $adaTemuan = $row['result'] === 'memburuk';
        $biaya = $finding && $finding->decision === 'charged' ? (int) $finding->amount : 0;
        $biayaLabel = match (true) {
            $biaya > 0 => StatusLabel::rupiah($biaya),
            $finding && in_array($finding->decision, ['waived', 'wear'], true) => StatusLabel::decision($finding->decision),
            $adaTemuan && $finding => 'Belum diputuskan',
            $adaTemuan => 'Belum diaudit',
            default => 'Tanpa biaya',
        };
    @endphp
    <li>
        <x-glass-card level="subtle" :class="\Illuminate\Support\Arr::toCssClasses([
            'space-y-4 p-5 sm:p-6',
            'ui-flag ui-tone-danger' => $adaTemuan,
            'ui-flag ui-tone-warning' => $row['result'] === 'perlu_verifikasi',
        ])">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                    <span @class(['ui-icon-tile', 'ui-tone-danger' => $adaTemuan, 'ui-tone-brand' => ! $adaTemuan])>
                        <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($row['item_name']) }}</span>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold">{{ $row['sort_order'] }}. {{ $row['item_name'] }}</h2>
                        <p class="ui-caption">Jumlah {{ $row['quantity'] }} • {{ $resultLabel[$row['result']][0] }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <x-glass-badge :status="$row['final_condition']" icon="arrow_forward">{{ $row['initial_condition'] }} → {{ $row['final_condition'] }}</x-glass-badge>
                    <span @class(['ui-num text-sm font-semibold', 'ui-text-danger' => $biaya > 0, 'ui-text-muted' => $biaya === 0])>
                        {{ $biayaLabel }}
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                @foreach ([
                    ['Check-in', $checkIn->completed_at, $row['initial_condition'], $row['initial_notes'], $row['initial_photos'], fn ($p) => route('inspeksi.evidence.image', ['inspection' => $checkIn->id, 'photo' => $p->id])],
                    ['Check-out', $checkOut->completed_at, $row['final_condition'], $row['final_notes'], $row['final_photos'], fn ($p) => route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $p->id])],
                ] as [$label, $date, $condition, $notes, $photos, $photoUrl])
                <div class="ui-inset space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="ui-eyebrow">{{ $label }} &bull; {{ $fmtUpper($date) }}</span>
                        <x-glass-badge :status="$condition" />
                    </div>

                    <p @class(['ui-quote' => $label === 'Check-in', 'ui-body-sm text-content' => $label === 'Check-out'])>
                        {{ $notes ? '“' . $notes . '”' : 'Tidak ada catatan.' }}
                    </p>

                    @if ($photos->isNotEmpty())
                    <ul class="ui-thumbs">
                        @foreach ($photos as $photo)
                        <li>
                            <a href="{{ $photoUrl($photo) }}" target="_blank" rel="noopener noreferrer" class="ui-thumb">
                                <img src="{{ $photoUrl($photo) }}" alt="Foto {{ $label }} {{ $row['item_name'] }} {{ $loop->iteration }}" loading="lazy">
                            </a>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                </div>
                @endforeach
            </div>

            @if ($finding && $finding->reason)
            <p class="ui-caption"><strong>Alasan keputusan:</strong> {{ $finding->reason }}</p>
            @endif
        </x-glass-card>
    </li>
    @endforeach
</ol>
@endsection
