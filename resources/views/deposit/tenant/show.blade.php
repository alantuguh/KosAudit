@extends('layouts.glass')

@section('title', 'Rincian Deposit')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;

    $rupiah = fn ($v) => StatusLabel::rupiah($v);
    $items = collect($items);
    $charged = $items->where('decision', 'charged');
    $stage = TP::stage($audit);
    $orderOf = fn (array $item) => optional($findingOrders->firstWhere('id', $item['finding_id'] ?? 0) ?? $findingOrders->firstWhere('item_name_snapshot', $item['item']))->sort_order;
    $decisionText = ['charged' => null, 'waived' => 'Tanpa Potongan', 'wear' => 'Keausan Wajar'];
    $policy = $rental->policy_snapshot ?: $settings->contractPolicy();
    $discussionOpen = ! ($audit->status === 'paid' && $audit->tenant_received_at);
    $rekening = auth()->user()->maskedBankAccount();
    $room = \Illuminate\Support\Facades\DB::table('rooms')->where('id', $rental->room_id)->value('room_number');
    $photoUrl = fn ($id) => route('deposit.evidence.photo', ['case' => $audit->id, 'photo' => $id]);
@endphp

<x-glass-page-header
    :eyebrow="'Rincian Deposit • Revisi ' . $version->revision_no"
    :title="'Pengembalian Deposit Kamar ' . $room"
    :description="'Kontrak ' . $rental->rental_code . ' • Dikirim ' . TP::date($version->published_at, 'd M Y H:i')">
    <x-slot:actions>
        <x-glass-button :href="route('deposit.tenant.index')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Deposit Saya
        </x-glass-button>
        <x-glass-button :href="route('deposit.report.audit', ['case' => $audit->id, 'cetak' => 1])" variant="primary" :block="false" target="_blank">
            <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span>
            Unduh PDF
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    {{-- Rincian keputusan per barang --}}
    <div class="min-w-0 xl:col-span-2">
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1">
                    <h2 class="ui-heading-md">Rincian Keputusan Barang</h2>
                    <p class="ui-body-sm">Diambil dari revisi resmi yang dikirim pengelola. Setiap potongan disertai alasan dan foto. Ada yang kurang jelas? Gunakan <strong>Diskusi item</strong> di setiap barang.</p>
                </div>
                <x-glass-badge tone="danger">{{ $charged->count() }} potongan</x-glass-badge>
            </div>

            <ol class="flex flex-col gap-3">
                @forelse ($items as $item)
                @php $isCharged = $item['decision'] === 'charged'; @endphp
                <li>
                    <div @class(['ui-inset space-y-3', 'ui-flag ui-tone-danger' => $isCharged])>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <span @class(['ui-icon-tile ui-icon-tile-sm', 'ui-tone-danger' => $isCharged, 'ui-tone-success' => ! $isCharged])>
                                    <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item['item']) }}</span>
                                </span>
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $item['item'] }}</p>
                                    <p class="ui-caption">{{ StatusLabel::condition($item['initial_condition']) }} → {{ StatusLabel::condition($item['final_condition']) }}</p>
                                    @if (($item['missing_verification'] ?? null) === 'confirmed')
                                    <x-glass-badge tone="danger">Dikonfirmasi Hilang</x-glass-badge>
                                    @elseif (($item['missing_verification'] ?? null) === 'found')
                                    <x-glass-badge tone="success">Ditemukan Kembali</x-glass-badge>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right">
                                <p @class(['ui-num font-semibold', 'ui-text-danger' => $isCharged])>{{ $isCharged ? '− ' . $rupiah($item['amount']) : ($decisionText[$item['decision']] ?? 'Tanpa Potongan') }}</p>
                                @if ((int) ($item['estimated_replacement_cost'] ?? 0) > 0)
                                <p class="ui-caption">Estimasi perbaikan {{ $rupiah($item['estimated_replacement_cost']) }}</p>
                                @endif
                            </div>
                        </div>

                        @if (! empty($item['reason']))
                        <p class="ui-quote">“{{ $item['reason'] }}”</p>
                        @endif
                        @if (! empty($item['missing_note']))
                        <p class="ui-caption">Hasil verifikasi pengelola: {{ $item['missing_note'] }}</p>
                        @endif

                        @if (! empty($item['before_photo_ids']) || ! empty($item['after_photo_ids']))
                        <ul class="ui-thumbs">
                            @foreach ($item['before_photo_ids'] ?? [] as $id)
                            <li style="width:6rem"><a href="{{ $photoUrl($id) }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" aria-label="Lihat foto awal {{ $item['item'] }}"><img src="{{ $photoUrl($id) }}" alt="Foto awal {{ $item['item'] }}" loading="lazy"></a><span class="ui-caption">Check-in</span></li>
                            @endforeach
                            @foreach ($item['after_photo_ids'] ?? [] as $id)
                            <li style="width:6rem"><a href="{{ $photoUrl($id) }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" aria-label="Lihat foto akhir {{ $item['item'] }}"><img src="{{ $photoUrl($id) }}" alt="Foto akhir {{ $item['item'] }}" loading="lazy"></a><span class="ui-caption">Check-out</span></li>
                            @endforeach
                        </ul>
                        @endif

                        @php $order = $orderOf($item); @endphp
                        @if ($order !== null)
                        @include('deposit.partials.thread', [
                            'case' => $audit, 'sortOrder' => $order, 'itemName' => $item['item'],
                            'messages' => $comments->get($order, collect()), 'canPost' => $discussionOpen,
                        ])
                        @endif
                    </div>
                </li>
                @empty
                <li class="ui-inset flex items-center gap-3">
                    <span class="material-symbols-outlined" aria-hidden="true">verified</span>
                    <p class="ui-body-sm">Tidak ada temuan kondisi memburuk; potongan Rp 0.</p>
                </li>
                @endforelse
            </ol>
        </x-glass-card>
    </div>

    {{-- Ringkasan & konfirmasi --}}
    <div class="ui-sticky flex flex-col gap-6">
        <x-glass-card level="subtle" class="space-y-5 p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="ui-heading-md">Ringkasan</h2>
                <x-glass-badge :status="StatusLabel::depositDetailed($audit, true)" />
            </div>

            <div>
                <ol class="ui-steps" aria-label="Tahap pengembalian deposit">
                    @foreach (TP::STEPS as $i => $label)
                    <li class="ui-step" data-state="{{ $i < $stage ? 'done' : ($i === $stage ? 'current' : 'todo') }}">
                        <span class="ui-step-dot"><span class="material-symbols-outlined" aria-hidden="true">{{ $i < $stage ? 'check' : TP::STEP_ICONS[$i] }}</span></span>
                        {{ $label }}
                    </li>
                    @endforeach
                </ol>
            </div>

            <div>
                <dl class="ui-dl">
                    <div><dt>Deposit awal</dt><dd class="ui-num">{{ $rupiah($version->deposit_amount) }}</dd></div>
                    <div><dt>Total potongan</dt><dd class="ui-num ui-text-danger">&minus; {{ $rupiah($version->deduction_total) }}</dd></div>
                    <div><dt>Status persetujuan</dt><dd>{{ match ($audit->status) { 'awaiting_tenant' => 'Menunggu Anda', 'disputed' => 'Keberatan diajukan', 'approved', 'paid' => $audit->approval_source === 'timeout' ? 'Disetujui otomatis' : 'Disetujui Anda', default => '—' } }}</dd></div>
                    <div><dt>Status pembayaran</dt><dd>{{ $audit->status === 'paid' ? ((int) $audit->paid_amount === 0 ? 'Selesai (tanpa transfer)' : ($audit->tenant_received_at ? 'Diterima' : 'Sudah ditransfer')) : 'Belum ditransfer' }}</dd></div>
                </dl>
            </div>

            @include('deposit.partials.deadline', ['case' => $audit])

            <div class="ui-highlight space-y-1">
                <p class="ui-eyebrow">Nominal Bersih Kembali</p>
                <p class="ui-amount">{{ $rupiah($audit->status === 'paid' ? $audit->paid_amount : $version->refund_amount) }}</p>
                <p class="ui-caption">
                    @if ($audit->status === 'paid')
                    Ditransfer {{ TP::date($audit->transferred_on) }} • Ref. {{ $audit->payment_reference }}
                    @else
                    Ke rekening {{ $rekening ?? '(belum dicatat)' }} setelah Anda menyetujui.
                    @endif
                </p>
            </div>

            @if ($audit->status === 'awaiting_tenant')
            <form method="POST" action="{{ route('deposit.tenant.approve', ['case' => $audit->id]) }}" class="flex flex-col gap-3" data-submit-once>
                @csrf
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" name="confirm" value="1" required class="mt-1">
                    <span>Saya sudah meninjau seluruh rincian dan menyetujui nominal pengembalian {{ $rupiah($version->refund_amount) }}.</span>
                </label>
                <x-glass-button type="submit" variant="primary">
                    <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                    Setujui Rincian • Kembali {{ $rupiah($version->refund_amount) }}
                </x-glass-button>
            </form>
            <x-glass-button href="#keberatan" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">gavel</span>
                Ajukan Keberatan
            </x-glass-button>
            @elseif ($audit->status === 'approved')
            <p class="ui-body-sm">
                {{ $audit->approval_source === 'timeout' ? 'Rincian dianggap disetujui karena batas waktu respons terlewati.' : 'Persetujuan Anda tercatat.' }}
                Dana <strong>belum ditransfer</strong>; pengelola akan mentransfer lalu mengunggah bukti transfer.
            </p>
            @elseif ($audit->status === 'paid')
            <div class="space-y-3">
                @if ($audit->transfer_proof_path)
                <x-glass-button :href="route('deposit.transfer.proof', ['case' => $audit->id])" variant="secondary" target="_blank">
                    <span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>
                    Lihat Bukti Transfer
                </x-glass-button>
                @endif
                @if ($audit->tenant_received_at)
                <p class="ui-body-sm"><x-glass-badge tone="success">Dana diterima</x-glass-badge> Anda mengonfirmasi pada {{ TP::date($audit->tenant_received_at, 'd M Y H:i') }}.</p>
                @else
                <form method="POST" action="{{ route('deposit.tenant.received', ['case' => $audit->id]) }}" data-submit-once>
                    @csrf
                    <x-glass-button type="submit" variant="primary">
                        <span class="material-symbols-outlined" aria-hidden="true">verified</span>
                        Dana Sudah Saya Terima
                    </x-glass-button>
                </form>
                <details class="ui-disclosure">
                    <summary><span class="material-symbols-outlined text-[18px]" aria-hidden="true">error</span>Dana belum masuk?</summary>
                    <form method="POST" action="{{ route('deposit.tenant.not_received', ['case' => $audit->id]) }}" class="ui-modal-form" data-submit-once>
                        @csrf
                        <x-glass-textarea label="Keterangan" id="not-received-note" name="note" rows="2" minlength="10" maxlength="1000" required placeholder="Mis. sudah dicek mutasi rekening hingga hari ini, dana belum masuk." />
                        <x-glass-button type="submit" variant="danger" :block="false">Laporkan ke Pengelola</x-glass-button>
                    </form>
                </details>
                @if ($audit->tenant_receipt_issue)
                <p class="ui-caption">Laporan terkirim: “{{ $audit->tenant_receipt_issue }}”</p>
                @endif
                @endif
            </div>
            @elseif ($audit->status === 'disputed')
            <p class="ui-body-sm">Keberatan Anda sedang ditinjau. Rincian revisi akan muncul di sini setelah ditanggapi.</p>
            @endif
        </x-glass-card>
    </div>
</div>

{{-- Keberatan --}}
@if ($audit->status === 'awaiting_tenant')
<x-glass-card level="subtle" id="keberatan" class="space-y-4 p-6">
    <div class="space-y-1">
        <h2 class="ui-heading-md">Ajukan Keberatan</h2>
        <p class="ui-body-sm">Jelaskan item atau nominal yang tidak sesuai. Pengelola wajib menanggapi sebelum mengirim rincian revisi.</p>
    </div>
    <form method="POST" action="{{ route('deposit.tenant.dispute', ['case' => $audit->id]) }}" enctype="multipart/form-data" class="ui-modal-form" data-submit-once>
        @csrf
        @if ($items->isNotEmpty())
        <fieldset class="space-y-2">
            <legend class="ui-label">Item yang dikeberatkan (opsional)</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($items as $item)
                <x-glass-checkbox name="finding_ids[]" :value="$item['finding_id']" :label="$item['item'] . ($item['decision'] === 'charged' ? ' (' . $rupiah($item['amount']) . ')' : '')" />
                @endforeach
            </div>
        </fieldset>
        @endif
        <x-glass-textarea label="Alasan keberatan" id="reason" name="reason" rows="4" minlength="10" maxlength="3000" required
            hint="Minimal 10 karakter." placeholder="Contoh: kaki meja sudah goyang sejak awal masuk, terlihat pada foto check-in..." />
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <label class="ui-btn ui-btn-secondary ui-upload">
                <span class="material-symbols-outlined" aria-hidden="true">add_a_photo</span>
                <span class="ui-upload-name" data-upload-name="Lampirkan Foto (opsional)">Lampirkan Foto (opsional)</span>
                <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Foto pendukung keberatan">
            </label>
            <x-glass-button type="submit" variant="danger" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">send</span>
                Kirim Keberatan
            </x-glass-button>
        </div>
    </form>
</x-glass-card>
@endif

<x-glass-card level="subtle" class="space-y-4 p-6">
    <div class="space-y-1">
        <h2 class="ui-heading-md">Riwayat Revisi &amp; Keberatan</h2>
        <p class="ui-caption">Semua versi rincian yang pernah dikirim, perubahan nominal per item, alasan potongan, serta keberatan dan tanggapan pengelola.</p>
    </div>
    @include('deposit.partials.history', ['versions' => $versions, 'disputes' => $disputes, 'forTenant' => true])
    @if ($disputePhoto)
    @php $dp = route('deposit.dispute.photo', ['case' => $audit->id, 'photo' => $disputePhoto->id]); @endphp
    <div class="space-y-1">
        <p class="ui-caption">Foto keberatan terakhir yang Anda lampirkan:</p>
        <a href="{{ $dp }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" style="width:9rem"><img src="{{ $dp }}" alt="Foto yang Anda lampirkan" loading="lazy"></a>
    </div>
    @endif
</x-glass-card>

<x-glass-card level="subtle" class="space-y-2 p-6">
    <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">gavel</span>
        <h2 class="ui-heading-md">Kebijakan Deposit &amp; Kerusakan</h2>
    </div>
    <p class="ui-policy">{{ $policy }}</p>
</x-glass-card>
@endsection
