@extends('layouts.print')

@php
    use App\Support\StatusLabel;
    $rupiah = fn ($v) => StatusLabel::rupiah((int) $v);
    $fmt = fn ($d, $f = 'd F Y') => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat($f) : '—';
    $docNo = 'AUD-' . str_pad((string) $audit->id, 5, '0', STR_PAD_LEFT) . '-R' . $latest->revision_no;
    $isOwner = auth()->user()->isOwner();
@endphp

@section('title', $docNo . ' Laporan Audit Deposit Kamar ' . $rental->room_number)
@section('back', $isOwner ? route('deposit.audit.show', ['rental' => $rental->id]) : route('deposit.tenant.show', ['case' => $audit->id]))

@section('content')
<header class="doc">
    <div>
        <p class="brand">KosAudit • {{ config('kosaudit.property_name') }}</p>
        <h1>Laporan Audit &amp; Pengembalian Deposit</h1>
        <p class="muted" style="margin:4px 0 0">{{ config('kosaudit.property_address') }}</p>
    </div>
    <div style="text-align:right">
        <p class="muted">Nomor dokumen</p>
        <p style="font-weight:700">{{ $docNo }}</p>
        <p class="muted">Revisi {{ $latest->revision_no }} • {{ $fmt($latest->published_at, 'd F Y, H:i') }} WIB</p>
    </div>
</header>

<h2>Data Kontrak</h2>
<dl>
    <dt>Kode kontrak</dt><dd>{{ $rental->rental_code }}</dd>
    <dt>Kamar</dt><dd>Kamar {{ $rental->room_number }} ({{ StatusLabel::roomType($rental->room_type) }})</dd>
    <dt>Penghuni</dt><dd>{{ $rental->tenant_name }} • {{ $rental->tenant_email }}</dd>
    <dt>Pengelola</dt><dd>{{ $rental->owner_name }}</dd>
    <dt>Periode sewa</dt><dd>{{ $fmt($rental->start_date) }} – {{ $fmt($rental->end_date) }}</dd>
    <dt>Check-out</dt><dd>{{ $fmt($rental->actual_checkout_at, 'd F Y, H:i') }}</dd>
    <dt>Status deposit</dt><dd>{{ StatusLabel::depositDetailed($audit) }}</dd>
</dl>

<h2>Ringkasan Deposit</h2>
<div class="cards">
    <div><span>Deposit awal</span><strong>{{ $rupiah($latest->deposit_amount) }}</strong></div>
    <div><span>Total potongan</span><strong class="danger">{{ $rupiah($latest->deduction_total) }}</strong></div>
    <div><span>Dikembalikan</span><strong class="ok">{{ $rupiah($latest->refund_amount) }}</strong></div>
    <div><span>Jumlah revisi</span><strong>{{ $versions->count() }}</strong></div>
</div>

<h2>Rincian Temuan (Revisi {{ $latest->revision_no }})</h2>
<table>
    <thead>
        <tr><th>Item</th><th>Kondisi</th><th>Keputusan</th><th>Alasan</th><th class="num">Estimasi</th><th class="num">Potongan</th></tr>
    </thead>
    <tbody>
        @forelse ($items as $it)
        <tr>
            <td><strong>{{ $it['item'] }}</strong>
                @if (($it['missing_verification'] ?? null) === 'confirmed')<br><span class="danger">Dikonfirmasi hilang</span>@elseif (($it['missing_verification'] ?? null) === 'found')<br><span class="ok">Ditemukan kembali</span>@endif
            </td>
            <td>{{ StatusLabel::condition($it['initial_condition']) }} → {{ StatusLabel::condition($it['final_condition']) }}</td>
            <td>{{ StatusLabel::decision($it['decision']) }}</td>
            <td>{{ $it['reason'] ?? '—' }}@if (! empty($it['missing_note']))<br><span class="muted">Verifikasi: {{ $it['missing_note'] }}</span>@endif</td>
            <td class="num">{{ (int) ($it['estimated_replacement_cost'] ?? 0) > 0 ? $rupiah($it['estimated_replacement_cost']) : '—' }}</td>
            <td class="num {{ $it['decision'] === 'charged' ? 'danger' : '' }}">{{ $rupiah($it['amount']) }}</td>
        </tr>
        @empty
        <tr><td colspan="6" class="muted">Tidak ada kondisi yang memburuk. Potongan Rp 0.</td></tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr><td colspan="5">Total potongan</td><td class="num">{{ $rupiah($latest->deduction_total) }}</td></tr>
    </tfoot>
</table>

@if ($versions->count() > 1 || $disputes->isNotEmpty())
<h2>Riwayat Revisi &amp; Keberatan</h2>
<table>
    <thead><tr><th>Revisi</th><th>Diterbitkan</th><th class="num">Potongan</th><th class="num">Dikembalikan</th><th>Keberatan &amp; tanggapan</th></tr></thead>
    <tbody>
        @foreach ($versions as $v)
        @php $d = $disputes->firstWhere('revision_no', $v->revision_no); @endphp
        <tr>
            <td>Revisi {{ $v->revision_no }}</td>
            <td>{{ $fmt($v->published_at, 'd M Y H:i') }}</td>
            <td class="num">{{ $rupiah($v->deduction_total) }}</td>
            <td class="num">{{ $rupiah($v->refund_amount) }}</td>
            <td>
                @if ($d)
                    <strong>Keberatan:</strong> {{ $d->reason }}
                    @if ($d->owner_response)<br><strong>Tanggapan:</strong> {{ $d->owner_response }}@endif
                @else
                    —
                @endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

<h2>Persetujuan &amp; Pengembalian</h2>
<dl>
    <dt>Batas waktu respons</dt><dd>{{ $fmt($audit->response_due_at, 'd F Y, H:i') }}{{ $audit->response_due_at ? ' WIB' : '' }}</dd>
    <dt>Persetujuan</dt><dd>{{ $audit->approved_at ? $fmt($audit->approved_at, 'd F Y, H:i') . ' WIB • ' . ($audit->approval_source === 'timeout' ? 'otomatis (lewat batas waktu)' : 'oleh penghuni') : 'Belum disetujui' }}</dd>
    <dt>Rekening tujuan</dt><dd>{{ $rental->bank_name ? $rental->bank_name . ' • ' . \Illuminate\Support\Str::mask((string) $rental->bank_account_number, '•', 0, max(0, strlen((string) $rental->bank_account_number) - 4)) . ' a.n. ' . $rental->bank_account_holder : '—' }}</dd>
    <dt>Transfer</dt><dd>{{ $audit->status === 'paid' ? ((int) $audit->paid_amount === 0 ? 'Selesai tanpa transfer (sisa Rp0)' : $rupiah($audit->paid_amount) . ' • ' . $fmt($audit->transferred_on) . ' • Ref. ' . $audit->payment_reference) : 'Belum ditransfer' }}</dd>
    <dt>Bukti transfer</dt><dd>{{ $audit->transfer_proof_path ? 'Terlampir di sistem' : '—' }}</dd>
    <dt>Konfirmasi penerimaan</dt><dd>{{ $audit->tenant_received_at ? 'Diterima penghuni ' . $fmt($audit->tenant_received_at, 'd F Y, H:i') . ' WIB' : 'Belum dikonfirmasi' }}</dd>
</dl>

<h2>Kebijakan yang Berlaku</h2>
<div class="box">{{ $rental->policy_snapshot ?: $settings->contractPolicy() }}</div>

<div class="signs">
    <div>Pengelola<div class="line">{{ $rental->owner_name }}</div></div>
    <div>Penghuni<div class="line">{{ $rental->tenant_name }}</div></div>
</div>
@endsection
