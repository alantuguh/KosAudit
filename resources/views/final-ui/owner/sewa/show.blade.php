@extends('layouts.glass')

@section('title', 'Detail Kontrak Sewa')

@section('content')
@php
    use App\Support\StatusLabel;

    $status = $rental->status;
    $checkIn = $inspections->get('check_in');
    $checkOut = $inspections->get('check_out');
    $inspectionState = fn ($inspection): array => match (true) {
        $inspection === null => ['Belum dilakukan', 'neutral', 'hourglass_empty'],
        $inspection->status === 'completed' => ['Final', 'success', 'task_alt'],
        default => ['Draft', 'warning', 'edit_note'],
    };
    $endReached = $rental->end_date !== null
        && $rental->end_date->toDateString() <= now('Asia/Jakarta')->toDateString();
    $fmt = fn ($d, $f = 'd M Y') => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat($f) : '—';
    $history = in_array($status->value, ['completed', 'cancelled'], true);
@endphp

<x-glass-page-header
    eyebrow="Kontrak & Deposit"
    :title="'Kontrak ' . $rental->rental_code"
    description="Data kontrak, status inspeksi, dan status deposit.">
    <x-slot:breadcrumb>
        <a href="{{ route('sewa.index', $history ? ['tab' => 'riwayat'] : []) }}">Kontrak Sewa</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
        <span aria-current="page">Detail</span>
    </x-slot:breadcrumb>

    <x-slot:actions>
        <x-glass-button :href="route('sewa.index', $history ? ['tab' => 'riwayat'] : [])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Kembali
        </x-glass-button>
        @if ($editable)
        <x-glass-button :href="route('sewa.edit', $rental)" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">edit</span>
            Ubah Kontrak
        </x-glass-button>
        @endif
    </x-slot:actions>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <x-glass-card level="subtle" class="space-y-4 p-6 xl:col-span-2">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">receipt_long</span>
                <h2 class="ui-heading-md">Data Kontrak</h2>
            </div>
            <x-glass-badge :status="$status->label()" />
        </div>

        <dl class="ui-dl">
            <div>
                <dt>Penghuni</dt>
                <dd>
                    @if ($rental->tenant && ! $rental->tenant->trashed())
                    <a href="{{ route('penghuni.show', $rental->tenant) }}" class="ui-link">{{ $rental->tenant->name }}</a>
                    @else
                    {{ $rental->tenant?->name ?? '-' }}
                    @endif
                </dd>
            </div>
            <div><dt>Kamar</dt><dd>Kamar {{ $rental->room?->room_number ?? '-' }}{{ $rental->room ? ' • ' . StatusLabel::roomType($rental->room->type) : '' }}</dd></div>
            <div><dt>Tanggal mulai</dt><dd class="ui-num">{{ $fmt($rental->start_date) }}</dd></div>
            <div><dt>Tanggal selesai</dt><dd class="ui-num">{{ $rental->end_date ? $fmt($rental->end_date) : 'Terbuka' }}</dd></div>
            <div><dt>Deposit awal</dt><dd class="ui-num">{{ StatusLabel::rupiah($rental->deposit_amount) }}</dd></div>
            @if ($rental->actual_checkin_at)
            <div><dt>Check-in</dt><dd class="ui-num">{{ $fmt($rental->actual_checkin_at, 'd M Y H:i') }}</dd></div>
            @endif
            @if ($rental->actual_checkout_at)
            <div><dt>Check-out</dt><dd class="ui-num">{{ $fmt($rental->actual_checkout_at, 'd M Y H:i') }}</dd></div>
            @endif
            @if ($rental->cancelled_at)
            <div><dt>Dibatalkan</dt><dd class="ui-num">{{ $fmt($rental->cancelled_at, 'd M Y H:i') }}</dd></div>
            @endif
            <div><dt>Catatan</dt><dd class="whitespace-pre-line">{{ $rental->notes ?: '-' }}</dd></div>
        </dl>
    </x-glass-card>

    <x-glass-card level="subtle" class="space-y-4 p-6">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-[22px]" aria-hidden="true">fact_check</span>
            <h2 class="ui-heading-md">Proses Inspeksi &amp; Deposit</h2>
        </div>

        <dl class="ui-dl">
            @foreach (['Check-in' => $checkIn, 'Check-out' => $checkOut] as $label => $inspection)
            @php [$text, $tone, $icon] = $inspectionState($inspection); @endphp
            <div><dt>{{ $label }}</dt><dd><x-glass-badge :tone="$tone" :icon="$icon">{{ $text }}</x-glass-badge></dd></div>
            @endforeach
            <div>
                <dt>Deposit</dt>
                <dd><x-glass-badge :status="StatusLabel::deposit($depositCase?->status)" /></dd>
            </div>
            @if ($depositCase)
            <div><dt>Potongan</dt><dd class="ui-num ui-text-danger">&minus; {{ StatusLabel::rupiah($depositCase->deduction_total) }}</dd></div>
            <div><dt>Dikembalikan</dt><dd class="ui-num">{{ StatusLabel::rupiah($depositCase->refund_amount) }}</dd></div>
            @endif
        </dl>

        <div class="flex flex-col gap-2">
            @if ($status->value === 'scheduled' && $checkIn === null)
            <x-glass-button :href="route('inspeksi.checkin.create', $rental)" variant="primary">
                <span class="material-symbols-outlined" aria-hidden="true">login</span>
                Mulai Check-in
            </x-glass-button>
            @elseif ($status->value === 'active' && $endReached)
            <x-glass-button :href="route('inspeksi.checkout.create', $rental)" variant="primary">
                <span class="material-symbols-outlined" aria-hidden="true">logout</span>
                {{ $checkOut ? 'Lanjutkan Check-out' : 'Mulai Check-out' }}
            </x-glass-button>
            @endif

            @if ($checkIn?->status === 'completed' && $checkOut?->status === 'completed')
            <x-glass-button :href="route('inspeksi.komparasi.show', $rental)" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">compare</span>
                Komparasi
            </x-glass-button>
            <x-glass-button :href="route('deposit.audit.show', $rental)" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">account_balance_wallet</span>
                Audit Deposit
            </x-glass-button>
            @endif
        </div>

        @if ($status->value === 'active' && ! $endReached)
        <p class="ui-caption">Check-out tersedia mulai tanggal selesai sewa.</p>
        @endif
    </x-glass-card>
</div>

@if ($editable)
<x-glass-card level="subtle" class="space-y-4 p-6">
    <div class="space-y-1">
        <h2 class="ui-heading-md">Batalkan Kontrak</h2>
        <p class="ui-body-sm">Kontrak Terjadwal dapat dibatalkan sebelum Check-in. Status kamar tidak berubah karena kamar masih Kosong.</p>
    </div>

    <form action="{{ route('sewa.cancel', $rental) }}" method="POST" class="ui-modal-form" data-submit-once
        onsubmit="return confirm(@js('Batalkan kontrak ' . $rental->rental_code . '? Tindakan ini tidak dapat diurungkan.'))">
        @csrf
        <x-glass-textarea label="Alasan pembatalan (opsional)" id="reason" name="reason" rows="2" maxlength="500" />
        <div>
            <x-glass-button type="submit" variant="danger" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">cancel</span>
                Batalkan Kontrak
            </x-glass-button>
        </div>
    </form>
</x-glass-card>
@endif
@endsection
