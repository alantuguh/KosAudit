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
    </x-slot:actions>
</x-glass-page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    {{-- Rincian keputusan per barang --}}
    <div class="min-w-0 xl:col-span-2">
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1">
                    <h2 class="ui-heading-md">Rincian Keputusan Barang</h2>
                    <p class="ui-body-sm">Diambil dari revisi resmi yang dikirim pengelola. Setiap potongan disertai alasan dan foto.</p>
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
                                </div>
                            </div>
                            <div class="text-right">
                                <p @class(['ui-num font-semibold', 'ui-text-danger' => $isCharged])>{{ $isCharged ? '− ' . $rupiah($item['amount']) : 'Dibebaskan' }}</p>
                                @if ((int) ($item['estimated_replacement_cost'] ?? 0) > 0)
                                <p class="ui-caption">Estimasi perbaikan {{ $rupiah($item['estimated_replacement_cost']) }}</p>
                                @endif
                            </div>
                        </div>

                        @if (! empty($item['reason']))
                        <p class="ui-quote">“{{ $item['reason'] }}”</p>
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
                <x-glass-badge :status="StatusLabel::depositForTenant($audit->status)" />
            </div>

            <div>
                <ol class="ui-steps" aria-label="Tahap pengembalian deposit">
                    @foreach (['Audit selesai', 'Konfirmasi Anda', 'Pencairan'] as $i => $label)
                    <li class="ui-step" data-state="{{ $stage === 3 || $i < $stage ? 'done' : ($i === $stage ? 'current' : 'todo') }}">
                        <span class="ui-step-dot"><span class="material-symbols-outlined" aria-hidden="true">{{ $stage === 3 || $i < $stage ? 'check' : ['fact_check', 'touch_app', 'payments'][$i] }}</span></span>
                        {{ $label }}
                    </li>
                    @endforeach
                </ol>
            </div>

            <div>
                <dl class="ui-dl">
                    <div><dt>Deposit awal</dt><dd class="ui-num">{{ $rupiah($version->deposit_amount) }}</dd></div>
                    <div><dt>Total potongan</dt><dd class="ui-num ui-text-danger">&minus; {{ $rupiah($version->deduction_total) }}</dd></div>
                </dl>
            </div>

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
                    Setuju &amp; Cairkan {{ $rupiah($version->refund_amount) }}
                </x-glass-button>
            </form>
            <x-glass-button href="#keberatan" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">gavel</span>
                Ajukan Keberatan
            </x-glass-button>
            @elseif ($audit->status === 'approved')
            <p class="ui-body-sm">Persetujuan Anda tercatat. Pengelola akan mentransfer dan mencatat pengembalian.</p>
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

@if ($dispute)
<x-glass-card level="subtle" class="space-y-3 p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="ui-heading-md">Riwayat Keberatan — Revisi {{ $dispute->revision_no }}</h2>
        <x-glass-badge :status="$dispute->status === 'open' ? 'Dalam Diskusi' : 'Disetujui'">{{ $dispute->status === 'open' ? 'Menunggu tanggapan' : 'Sudah ditanggapi' }}</x-glass-badge>
    </div>
    <p class="ui-quote whitespace-pre-line">“{{ $dispute->reason }}”</p>
    @if ($disputePhoto)
    @php $dp = route('deposit.dispute.photo', ['case' => $audit->id, 'photo' => $disputePhoto->id]); @endphp
    <a href="{{ $dp }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" style="width:9rem"><img src="{{ $dp }}" alt="Foto yang Anda lampirkan" loading="lazy"></a>
    @endif
    @if ($dispute->owner_response)
    <div class="ui-inset space-y-1">
        <p class="ui-eyebrow">Tanggapan Pengelola</p>
        <p class="ui-body-sm whitespace-pre-line">{{ $dispute->owner_response }}</p>
    </div>
    @endif
</x-glass-card>
@endif
@endsection
