@extends('layouts.glass')

@section('title', 'Laporan Deposit')

@section('content')
@php
    use App\Support\StatusLabel;
    $rupiah = fn ($v) => StatusLabel::rupiah((int) $v);
    $q = ['dari' => $from, 'sampai' => $to];
    $period = $start->locale('id')->translatedFormat('F Y') . ($from !== $to ? ' – ' . $end->locale('id')->translatedFormat('F Y') : '');
@endphp

<x-glass-page-header
    eyebrow="Laporan"
    title="Rekap Deposit per Periode"
    :description="'Rekap deposit berdasarkan tanggal check-out • ' . $period">
    <x-slot:actions>
        <x-glass-button :href="route('laporan.deposit.csv', $q)" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">table_view</span>
            Ekspor CSV / Excel
        </x-glass-button>
        <x-glass-button :href="route('laporan.deposit.print', $q + ['cetak' => 1])" variant="primary" :block="false" target="_blank">
            <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span>
            Unduh PDF
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<x-glass-card level="subtle" class="p-5">
    <form method="GET" action="{{ route('laporan.deposit') }}" class="flex flex-wrap items-end gap-3">
        <div class="w-44"><x-glass-input label="Dari bulan" id="dari" name="dari" type="month" :value="$from" required /></div>
        <div class="w-44"><x-glass-input label="Sampai bulan" id="sampai" name="sampai" type="month" :value="$to" required /></div>
        <x-glass-button type="submit" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">filter_alt</span>
            Tampilkan
        </x-glass-button>
        <div class="flex flex-wrap gap-2">
            @php $now = now('Asia/Jakarta'); @endphp
            <a class="ui-chip" href="{{ route('laporan.deposit', ['dari' => $now->format('Y-m'), 'sampai' => $now->format('Y-m')]) }}">Bulan ini</a>
            <a class="ui-chip" href="{{ route('laporan.deposit', ['dari' => $now->copy()->subMonths(2)->format('Y-m'), 'sampai' => $now->format('Y-m')]) }}">3 bulan terakhir</a>
            <a class="ui-chip" href="{{ route('laporan.deposit', ['dari' => $now->format('Y') . '-01', 'sampai' => $now->format('Y-m')]) }}">Tahun ini</a>
        </div>
    </form>
</x-glass-card>

<section aria-label="Ringkasan laporan" class="grid grid-cols-2 gap-4 xl:grid-cols-4 xl:gap-6">
    <x-glass-stat-card label="Jumlah Kasus" :value="$totals['kasus']" unit="Kontrak" icon="receipt_long" tone="brand" :subtitle="$totals['selesai'] . ' selesai ditransfer'" />
    <x-glass-stat-card label="Total Deposit" :value="$rupiah($totals['deposit'])" icon="savings" tone="info" subtitle="Deposit awal diterima" />
    <x-glass-stat-card label="Total Potongan" :value="$rupiah($totals['potongan'])" icon="content_cut" tone="danger" :subtitle="$totals['sengketa'] . ' kasus ada keberatan'" />
    <x-glass-stat-card label="Total Dikembalikan" :value="$rupiah($totals['kembali'])" icon="payments" tone="success" :subtitle="$totals['menunggu'] . ' menunggu respons penghuni'" />
</section>

@if ($months->isNotEmpty())
<x-glass-card level="subtle" class="ui-table-card">
    <div class="ui-table-toolbar"><h2 class="ui-heading-md">Rekap per Bulan</h2></div>
    <div class="ui-table-scroll">
        <table class="ui-table">
            <thead><tr><th scope="col">Bulan</th><th scope="col" class="ui-cell-num">Kasus</th><th scope="col" class="ui-cell-num">Deposit</th><th scope="col" class="ui-cell-num">Potongan</th><th scope="col" class="ui-cell-num">Dikembalikan</th></tr></thead>
            <tbody>
                @foreach ($months as $m)
                <tr>
                    <td class="font-semibold">{{ $m->label }}</td>
                    <td class="ui-cell-num">{{ $m->kasus }}</td>
                    <td class="ui-cell-num">{{ $rupiah($m->deposit) }}</td>
                    <td class="ui-cell-num ui-text-danger">{{ $rupiah($m->potongan) }}</td>
                    <td class="ui-cell-num font-semibold">{{ $rupiah($m->kembali) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-glass-card>
@endif

@if ($rows->isEmpty())
<x-glass-empty-state icon="summarize" title="Tidak ada check-out pada periode ini">
    Ubah rentang bulan untuk melihat rekap deposit periode lain.
</x-glass-empty-state>
@else
<x-glass-table
    id="report-table"
    title="Rincian per Kontrak"
    description="Klik baris untuk membuka audit deposit."
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25, 50]"
    search-placeholder="Cari kamar, penghuni, kode..."
    info-label="kontrak">
    <x-slot:head>
        <tr>
            <th scope="col">Check-out</th>
            <th scope="col">Kamar &amp; Penghuni</th>
            <th scope="col" class="ui-cell-num">Deposit</th>
            <th scope="col" class="ui-cell-num">Potongan</th>
            <th scope="col" class="ui-cell-num">Kembali</th>
            <th scope="col">Status</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>
    @foreach ($rows as $r)
    <tr>
        <td data-label="Check-out">{{ \Carbon\Carbon::parse($r->actual_checkout_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}</td>
        <td>
            <p class="font-semibold leading-tight">Kamar {{ $r->room_number }} · {{ $r->tenant_name }}</p>
            <p class="ui-caption"><span class="ui-code">{{ $r->rental_code }}</span></p>
        </td>
        <td data-label="Deposit" class="ui-cell-num">{{ $rupiah($r->deposit_amount) }}</td>
        <td data-label="Potongan" class="ui-cell-num ui-text-danger">{{ $rupiah($r->deduction) }}</td>
        <td data-label="Kembali" class="ui-cell-num font-semibold">{{ $rupiah($r->refund) }}</td>
        <td data-label="Status"><x-glass-badge :status="$r->status_label" /></td>
        <td class="ui-cell-end">
            <div class="flex justify-end gap-2">
                @if ($r->case_id && (int) $r->revision_no > 0)
                <a href="{{ route('deposit.report.audit', ['case' => $r->case_id, 'cetak' => 1]) }}" target="_blank" class="ui-icon-btn" title="Laporan audit PDF" aria-label="Laporan audit PDF {{ $r->rental_code }}">
                    <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span>
                </a>
                @endif
                <x-glass-button :href="route('deposit.audit.show', ['rental' => $r->id])" variant="secondary" size="sm" :block="false">Detail</x-glass-button>
            </div>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif
@endsection
