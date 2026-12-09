@extends('layouts.glass')

@section('title', 'Audit Deposit')

@section('content')
@php
    use App\Support\StatusLabel;

    $slaHours = (int) config('kosaudit.deposit_sla_hours', 24);
    $limit = now()->subHours($slaHours);

    $rows = collect($rentals)->map(function ($r) use ($limit) {
        $status = $r->case_status;
        $needsAction = in_array($status, [null, 'draft', 'disputed', 'approved'], true);
        $overdue = $needsAction && $r->actual_checkout_at && \Carbon\Carbon::parse($r->actual_checkout_at)->lt($limit)
            && in_array($status, [null, 'draft'], true);

        return [
            'id' => $r->id,
            'kamar' => $r->room_number,
            'penghuni' => $r->tenant_name,
            'kode' => $r->rental_code,
            'deposit' => (int) $r->deposit_amount,
            'potongan' => $status ? (int) $r->deduction_total : null,
            'kembali' => $status ? (int) ($status === 'paid' ? $r->paid_amount : $r->refund_amount) : null,
            'status' => $status && (int) $r->revision_no === 0 && $status === 'draft' ? StatusLabel::deposit($status) : StatusLabel::depositDetailed($status ? (object) ['status' => $status, 'approval_source' => $r->approval_source, 'tenant_received_at' => $r->tenant_received_at] : null),
            'raw' => $status,
            'due' => $status === 'awaiting_tenant' && $r->response_due_at ? \Carbon\Carbon::parse($r->response_due_at) : null,
            'revisi' => $r->revision_no,
            'needsAction' => $needsAction,
            'overdue' => $overdue,
            'danger' => $status === 'disputed',
            'tags' => trim(($needsAction ? 'action ' : 'done ') . ($status ?? 'new')),
        ];
    });

    $count = fn ($fn) => $rows->filter($fn)->count();
    $totalKembali = $rows->filter(fn ($r) => $r['raw'] === 'paid')->sum('kembali');
@endphp

<x-glass-page-header
    eyebrow="Pengembalian Deposit"
    title="Audit Deposit"
    :description="'Verifikasi temuan setelah check-out final, kirim rincian ke penghuni, lalu catat transfer. Target setiap langkah: ' . $slaHours . ' jam.'" />

<section aria-label="Ringkasan deposit" class="grid grid-cols-2 gap-4 xl:grid-cols-4 xl:gap-6">
    <x-glass-stat-card label="Perlu Tindakan" :value="$count(fn ($r) => $r['needsAction'])" unit="Kasus" icon="pending_actions" tone="warning" :subtitle="$count(fn ($r) => $r['overdue']) . ' lewat SLA ' . $slaHours . ' jam'" />
    <x-glass-stat-card label="Menunggu Penghuni" :value="$count(fn ($r) => $r['raw'] === 'awaiting_tenant')" unit="Kasus" icon="hourglass_top" tone="info" subtitle="Rincian sudah dikirim" />
    <x-glass-stat-card label="Ada Keberatan" :value="$count(fn ($r) => $r['danger'])" unit="Kasus" icon="report_problem" tone="danger" subtitle="Perlu ditanggapi" />
    <x-glass-stat-card label="Sudah Dikembalikan" :value="StatusLabel::rupiah($totalKembali)" icon="payments" tone="success" :subtitle="$count(fn ($r) => $r['raw'] === 'paid') . ' kasus ditransfer'" />
</section>

@if ($rows->isEmpty())
<x-glass-empty-state icon="account_balance_wallet" title="Belum ada kontrak siap audit">
    Kontrak tampil di sini setelah Check-in dan Check-out final selesai.

    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.index')" variant="primary" :block="false">Buka Daftar Inspeksi</x-glass-button>
    </x-slot:actions>
</x-glass-empty-state>
@else
<x-glass-table
    id="deposit-audit-table"
    title="Kontrak Siap Audit"
    description="Potongan tidak dihitung otomatis; setiap temuan diputuskan oleh Anda."
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25]"
    search-placeholder="Cari kamar, penghuni, atau kode..."
    info-label="kasus"
    :filters="['all' => 'Semua', 'action' => 'Perlu Tindakan', 'awaiting_tenant' => 'Menunggu Penghuni', 'disputed' => 'Ada Keberatan', 'paid' => 'Sudah Dikembalikan']">
    <x-slot:head>
        <tr>
            <th scope="col">Kamar &amp; Penghuni</th>
            <th scope="col" class="ui-cell-num">Deposit</th>
            <th scope="col" class="ui-cell-num">Potongan</th>
            <th scope="col" class="ui-cell-num">Dikembalikan</th>
            <th scope="col">Status</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>

    @foreach ($rows as $row)
    <tr data-tags="{{ $row['tags'] }}" @if ($row['danger']) data-tone="danger" @endif>
        <td>
            <div class="flex items-center gap-3">
                <x-glass-avatar :name="$row['penghuni']" :tone="$row['danger'] ? 'danger' : 'brand'" />
                <div class="min-w-0">
                    <p class="font-semibold leading-tight">Kamar {{ $row['kamar'] }} · {{ $row['penghuni'] }}</p>
                    <p class="ui-caption"><span class="ui-code" title="{{ $row['kode'] }}">{{ $row['kode'] }}</span></p>
                </div>
            </div>
        </td>
        <td data-label="Deposit" class="ui-cell-num">{{ StatusLabel::rupiah($row['deposit']) }}</td>
        <td data-label="Potongan" class="ui-cell-num">
            @if ($row['potongan'] !== null)
            <span @class(['ui-text-danger' => $row['potongan'] > 0])>{{ $row['potongan'] > 0 ? '− ' : '' }}{{ StatusLabel::rupiah($row['potongan']) }}</span>
            @else
            <span class="ui-text-muted">&mdash;</span>
            @endif
        </td>
        <td data-label="Dikembalikan" class="ui-cell-num font-semibold">{{ $row['kembali'] !== null ? StatusLabel::rupiah($row['kembali']) : '—' }}</td>
        <td data-label="Status">
            <x-glass-badge :status="$row['status']" />
            @if ($row['overdue'])
            <span class="ui-caption mt-1 block ui-text-danger">Lewat SLA {{ $slaHours }} jam</span>
            @elseif ($row['due'])
            <span class="ui-caption mt-1 block">Batas respons {{ $row['due']->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M H:i') }}</span>
            @elseif ($row['revisi'] > 1)
            <span class="ui-caption mt-1 block">Revisi {{ $row['revisi'] }}</span>
            @endif
        </td>
        <td class="ui-cell-end">
            <x-glass-button :href="route('deposit.audit.show', ['rental' => $row['id']])" :variant="$row['needsAction'] ? 'primary' : 'secondary'" size="sm" :block="false">
                {{ $row['status'] === 'Belum Diaudit' ? 'Mulai Audit' : ($row['needsAction'] ? 'Buka Audit' : 'Lihat Detail') }}
            </x-glass-button>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif
@endsection
