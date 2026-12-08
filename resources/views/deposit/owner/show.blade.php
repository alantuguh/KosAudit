@extends('layouts.glass')

@section('title', 'Perhitungan Deposit')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;

    $rupiah = fn ($v) => StatusLabel::rupiah($v);
    $rekening = $tenantUser?->maskedBankAccount();
    $today = now('Asia/Jakarta')->toDateString();

    $charged = $findings->where('decision', 'charged');
    $pending = $findings->where('decision', 'pending')->count();
    $decisionLabel = ['pending' => ['Belum diputuskan', 'warning'], 'waived' => ['Dibebaskan', 'success'], 'charged' => ['Dikenakan', 'danger']];

    // Tahapan pengembalian untuk stepper ringkasan.
    $stage = match ($case->status ?? null) {
        null, 'draft' => 0,
        'awaiting_tenant', 'disputed' => 1,
        'approved' => 2,
        'paid' => 3,
        default => 0,
    };
    $steps = ['Verifikasi', 'Dikirim', 'Disetujui', 'Ditransfer'];

    $photoUrl = fn ($photoId) => route('deposit.evidence.photo', ['case' => $case->id, 'photo' => $photoId]);
@endphp

<x-glass-page-header
    eyebrow="Pengembalian Deposit"
    :title="'Perhitungan Deposit Kamar ' . $room->room_number"
    :description="'Penyewa: ' . $tenant->name . ' • Rekening tujuan: ' . ($rekening ?? 'belum dicatat') . ' • ' . $rental->rental_code">
    <x-slot:actions>
        @if (! $rekening)
        <x-glass-button :href="route('penghuni.index', ['search' => $tenant->name])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">add_card</span>
            Catat Rekening
        </x-glass-button>
        @endif
        <x-glass-button :href="route('deposit.perhitungan')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
            Daftar Audit
        </x-glass-button>
        <x-glass-button :href="route('inspeksi.komparasi.show', ['rental' => $rental->id])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">compare</span>
            Lihat Komparasi
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

@if (! $rekening)
<x-glass-alert type="warning">
    Rekening pengembalian {{ $tenant->name }} belum dicatat. Catat lewat tombol “Catat Rekening” di atas, atau minta penghuni mengisinya dari portal.
</x-glass-alert>
@endif

@unless ($case)
{{-- Belum ada audit --}}
<x-glass-card level="premium" class="p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div class="flex items-start gap-4">
            <span class="ui-icon-tile ui-tone-brand">
                <span class="material-symbols-outlined" aria-hidden="true">calculate</span>
            </span>
            <div class="space-y-1">
                <h2 class="ui-heading-md">Mulai Audit Manual</h2>
                <p class="ui-body-sm">
                    Deposit awal {{ $rupiah($rental->deposit_amount) }}. Sistem menarik item yang kondisinya menurun dari hasil komparasi;
                    Anda memutuskan setiap potongan. Memulai audit tidak mengubah inspeksi final, kamar, atau nominal deposit.
                </p>
            </div>
        </div>

        <form method="POST" action="{{ route('deposit.audit.start', ['rental' => $rental->id]) }}" data-submit-once class="shrink-0">
            @csrf
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">play_arrow</span>
                Mulai Audit
            </x-glass-button>
        </form>
    </div>
</x-glass-card>
@else
<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    {{-- Daftar potongan --}}
    <div class="min-w-0 xl:col-span-2">
        <x-glass-card level="subtle" class="ui-table-card">
            <div class="ui-table-toolbar">
                <div class="space-y-1">
                    <h2 class="ui-heading-md">Daftar Potongan</h2>
                    <p class="ui-body-sm">
                        Ditarik dari item berstatus rusak atau menurun kondisinya.
                        @if ($case->status === 'draft')
                        Putuskan setiap temuan: kenakan biaya (dengan alasan) atau bebaskan.
                        @else
                        Keputusan terkunci sampai penghuni menanggapi.
                        @endif
                    </p>
                </div>
            </div>

            <div class="ui-table-scroll">
                <table class="ui-table ui-table-stack">
                    <thead>
                        <tr>
                            <th scope="col">Komponen</th>
                            <th scope="col">Temuan</th>
                            <th scope="col" class="ui-cell-num">Biaya</th>
                            <th scope="col" class="ui-cell-end"><span class="sr-only">Ubah</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($findings as $finding)
                        @php
                            $notes = $itemNotes->get($finding->checkout_item_id);
                            $before = $itemPhotos->get($finding->checkin_item_id, collect());
                            $after = $itemPhotos->get($finding->checkout_item_id, collect());
                            [$dLabel, $dTone] = $decisionLabel[$finding->decision] ?? [$finding->decision, 'neutral'];
                        @endphp
                        <tr @if ($finding->decision === 'waived') data-excluded @endif>
                            <td>
                                <div class="flex items-start gap-3">
                                    <span class="ui-icon-tile ui-icon-tile-sm ui-tone-danger">
                                        <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($finding->item_name_snapshot) }}</span>
                                    </span>
                                    <div class="min-w-0 space-y-1">
                                        <p class="font-semibold leading-tight">{{ $finding->item_name_snapshot }}</p>
                                        <p class="ui-caption">{{ StatusLabel::condition($finding->initial_condition) }} → {{ StatusLabel::condition($finding->final_condition) }}</p>
                                        <x-glass-badge :tone="$dTone">{{ $dLabel }}</x-glass-badge>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Temuan" class="max-w-xs">
                                <p class="ui-body-sm">{{ $notes ?: 'Tidak ada catatan check-out.' }}</p>
                                @if ($finding->reason)
                                <p class="ui-caption mt-1">Alasan: {{ $finding->reason }}</p>
                                @endif
                                @if ($before->isNotEmpty() || $after->isNotEmpty())
                                <ul class="ui-thumbs mt-2">
                                    @foreach ($before->take(2) as $p)
                                    <li style="width:4.5rem"><a href="{{ $photoUrl($p->id) }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" title="Foto check-in"><img src="{{ $photoUrl($p->id) }}" alt="Foto check-in {{ $finding->item_name_snapshot }}" loading="lazy"></a><span class="ui-caption">Awal</span></li>
                                    @endforeach
                                    @foreach ($after->take(3) as $p)
                                    <li style="width:4.5rem"><a href="{{ $photoUrl($p->id) }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" title="Foto check-out"><img src="{{ $photoUrl($p->id) }}" alt="Foto check-out {{ $finding->item_name_snapshot }}" loading="lazy"></a><span class="ui-caption">Akhir</span></li>
                                    @endforeach
                                </ul>
                                @endif
                            </td>
                            <td data-label="Biaya" class="ui-cell-num">
                                <div>
                                    <span @class(['font-semibold', 'ui-text-danger' => $finding->decision === 'charged', 'ui-text-muted' => $finding->decision !== 'charged'])>
                                        {{ $finding->decision === 'charged' ? $rupiah($finding->amount) : ($finding->decision === 'waived' ? 'Rp 0' : '—') }}
                                    </span>
                                    @if ((int) ($finding->estimated_replacement_cost ?? 0) > 0)
                                    <span class="ui-caption block">Estimasi {{ $rupiah($finding->estimated_replacement_cost) }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="ui-cell-end">
                                @if ($case->status === 'draft')
                                <button type="button" class="ui-icon-btn" data-modal-open="modal-finding-{{ $finding->id }}"
                                    aria-label="Putuskan potongan {{ $finding->item_name_snapshot }}" title="Putuskan potongan">
                                    <span class="material-symbols-outlined" aria-hidden="true">{{ $finding->decision === 'pending' ? 'rule' : 'edit' }}</span>
                                </button>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr class="ui-table-empty">
                            <td colspan="4">Tidak ada kondisi yang memburuk. Rincian dapat dikirim tanpa potongan (Rp 0).</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="ui-table-footer">
                <p class="ui-caption">{{ $findings->count() }} temuan • {{ $charged->count() }} dikenakan • {{ $pending }} belum diputuskan</p>
                <p class="ui-caption">Revisi {{ $case->revision_no }}</p>
            </div>
        </x-glass-card>
    </div>

    {{-- Ringkasan --}}
    <div class="ui-sticky flex flex-col gap-6">
        <x-glass-card level="subtle" class="space-y-5 p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="ui-heading-md">Ringkasan</h2>
                <x-glass-badge tone="danger">{{ $charged->count() }} potongan</x-glass-badge>
            </div>

            <div>
            <ol class="ui-steps" aria-label="Tahap pengembalian">
                @foreach ($steps as $i => $label)
                <li class="ui-step" data-state="{{ $i < $stage ? 'done' : ($i === $stage ? 'current' : 'todo') }}">
                    <span class="ui-step-dot">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $i < $stage ? 'check' : ['fact_check', 'send', 'thumb_up', 'payments'][$i] }}</span>
                    </span>
                    {{ $label }}
                </li>
                @endforeach
            </ol>
            </div>

            <div>
            <dl class="ui-dl">
                <div>
                    <dt>Deposit awal diterima</dt>
                    <dd class="ui-num">{{ $rupiah($case->deposit_amount) }}</dd>
                </div>
                <div>
                    <dt>Total potongan</dt>
                    <dd class="ui-num ui-text-danger">&minus; {{ $rupiah($case->deduction_total) }}</dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd><x-glass-badge :status="StatusLabel::deposit($case->status)" /></dd>
                </div>
            </dl>
            </div>

            <div class="ui-highlight space-y-1">
                <p class="ui-eyebrow">Deposit Dikembalikan</p>
                <p class="ui-amount">{{ $rupiah($case->status === 'paid' ? $case->paid_amount : $case->refund_amount) }}</p>
                <p class="ui-caption">
                    @switch($case->status)
                        @case('paid') Ditransfer {{ \Carbon\Carbon::parse($case->transferred_on)->locale('id')->translatedFormat('d M Y') }} • Ref. {{ $case->payment_reference }} @break
                        @case('approved') Disetujui penghuni. Transfer ke {{ $rekening ?? 'rekening penghuni' }}, lalu catat di bawah. @break
                        @case('awaiting_tenant') Menunggu penghuni menyetujui rincian melalui portal penghuni. @break
                        @case('disputed') Penghuni mengajukan keberatan. Tanggapi di bawah. @break
                        @default Ditransfer setelah penghuni menyetujui rincian melalui portal penghuni.
                    @endswitch
                </p>
            </div>

            @if ($case->status === 'draft')
            <form method="POST" action="{{ route('deposit.audit.publish', ['case' => $case->id]) }}" data-submit-once
                onsubmit="return confirm('Kirim rincian ke penghuni? Keputusan terkunci sampai penghuni menanggapi.');">
                @csrf
                <x-glass-button type="submit" variant="primary" :disabled="$pending > 0">
                    <span class="material-symbols-outlined" aria-hidden="true">send</span>
                    Kirim Rincian ke Penghuni
                </x-glass-button>
                @if ($pending > 0)
                <p class="ui-caption mt-2">{{ $pending }} temuan belum diputuskan.</p>
                @endif
            </form>
            @elseif ($case->status === 'disputed')
            <x-glass-button href="#keberatan" variant="danger">
                <span class="material-symbols-outlined" aria-hidden="true">report_problem</span>
                Tanggapi Keberatan
            </x-glass-button>
            @endif
        </x-glass-card>

        @if ($case->status === 'approved')
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Catat Transfer</h2>
                <p class="ui-caption">Catat setelah transfer bank dilakukan di luar KosAudit. Sistem ini tidak memindahkan uang.</p>
            </div>
            <form method="POST" action="{{ route('deposit.audit.transfer', ['case' => $case->id]) }}" class="ui-modal-form" data-submit-once>
                @csrf
                <x-glass-input label="Jumlah ditransfer (Rp)" id="paid-amount" name="amount" type="number" min="0" step="1" required :value="old('amount', $case->refund_amount)" />
                <x-glass-input label="Nomor referensi transfer" id="transfer-reference" name="reference" minlength="6" maxlength="120" required :value="old('reference')" placeholder="Min. 6 karakter" />
                <x-glass-input label="Tanggal transfer" id="transferred-on" name="transferred_on" type="date" :max="$today" :value="old('transferred_on', $today)" required />
                <x-glass-button type="submit" variant="primary">
                    <span class="material-symbols-outlined" aria-hidden="true">task_alt</span>
                    Catat Transfer Selesai
                </x-glass-button>
            </form>
        </x-glass-card>
        @endif
    </div>
</div>

{{-- Keberatan penghuni --}}
@if ($dispute)
<x-glass-card level="subtle" id="keberatan" :class="\Illuminate\Support\Arr::toCssClasses(['space-y-4 p-6', 'ui-flag ui-tone-danger' => $case->status === 'disputed'])">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">report_problem</span>
            <h2 class="ui-heading-md">Keberatan Penghuni — Revisi {{ $dispute->revision_no }}</h2>
        </div>
        <x-glass-badge :status="$dispute->status === 'open' ? 'Perlu Ditinjau' : 'Dalam Diskusi'" />
    </div>

    <div class="ui-inset space-y-3">
        <p class="font-semibold">{{ $tenant->name }} <span class="ui-caption">Kmr {{ $room->room_number }} • {{ \Carbon\Carbon::parse($dispute->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</span></p>
        <p class="ui-quote whitespace-pre-line">“{{ $dispute->reason }}”</p>
        @if ($disputePhoto)
        @php $dp = route('deposit.dispute.photo', ['case' => $case->id, 'photo' => $disputePhoto->id]); @endphp
        <a href="{{ $dp }}" target="_blank" rel="noopener noreferrer" class="ui-thumb" style="width:9rem">
            <img src="{{ $dp }}" alt="Foto keberatan" loading="lazy">
        </a>
        @endif
    </div>

    @if ($dispute->owner_response)
    <div class="ui-inset space-y-1">
        <p class="ui-eyebrow">Tanggapan Anda</p>
        <p class="ui-body-sm whitespace-pre-line">{{ $dispute->owner_response }}</p>
    </div>
    @endif

    @if ($case->status === 'disputed')
    <form method="POST" action="{{ route('deposit.audit.respond', ['case' => $case->id]) }}" class="ui-modal-form" data-submit-once>
        @csrf
        <x-glass-textarea label="Tanggapan terhadap keberatan" id="response" name="response" rows="4" minlength="10" maxlength="3000" required
            hint="Minimal 10 karakter. Setelah ditanggapi, audit kembali ke draft agar Anda dapat merevisi potongan." />
        <div>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">reply</span>
                Tanggapi &amp; Buka Revisi
            </x-glass-button>
        </div>
    </form>
    @endif
</x-glass-card>
@endif

{{-- Riwayat rincian terkirim --}}
@if ($versions->isNotEmpty())
<x-glass-card level="subtle" class="space-y-3 p-6">
    <h2 class="ui-heading-md">Riwayat Rincian Terkirim</h2>
    <p class="ui-caption">Setiap versi yang dikirim tersimpan permanen dan tidak ditimpa.</p>
    <ul class="flex flex-col gap-2">
        @foreach ($versions as $version)
        <li class="ui-inset flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="font-semibold">Revisi {{ $version->revision_no }}</p>
                <p class="ui-caption">Dikirim {{ \Carbon\Carbon::parse($version->published_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</p>
            </div>
            <div class="text-right">
                <p class="ui-num font-semibold">{{ $rupiah($version->refund_amount) }} dikembalikan</p>
                <p class="ui-caption">Potongan {{ $rupiah($version->deduction_total) }}</p>
            </div>
        </li>
        @endforeach
    </ul>
</x-glass-card>
@endif

{{-- Modal keputusan per temuan --}}
@if ($case->status === 'draft')
@foreach ($findings as $finding)
<x-glass-modal
    :id="'modal-finding-' . $finding->id"
    :title="'Potongan: ' . $finding->item_name_snapshot"
    :description="StatusLabel::condition($finding->initial_condition) . ' → ' . StatusLabel::condition($finding->final_condition) . '. Potongan wajib beralasan dan didukung foto check-out.'"
    :open="(string) old('_finding') === (string) $finding->id && $errors->any()">
    <form method="POST" action="{{ route('deposit.audit.finding', ['case' => $case->id, 'finding' => $finding->id]) }}" class="ui-modal-form" data-submit-once>
        @csrf
        <input type="hidden" name="_finding" value="{{ $finding->id }}">

        <x-glass-segmented
            name="decision"
            label="Keputusan"
            :value="old('_finding') == $finding->id ? old('decision') : $finding->decision"
            :options="['pending' => 'Belum diputuskan', 'waived' => 'Bebaskan', 'charged' => 'Kenakan biaya']"
            :tones="['pending' => 'warning', 'waived' => 'success', 'charged' => 'danger']" />

        <div class="ui-form-grid">
            <x-glass-input label="Estimasi biaya perbaikan (Rp)" :id="'estimated-' . $finding->id" name="estimated_replacement_cost" type="number" min="0" step="1" required
                :value="old('_finding') == $finding->id ? old('estimated_replacement_cost') : ($finding->estimated_replacement_cost ?? 0)" />
            <x-glass-input label="Nominal potongan (Rp)" :id="'amount-' . $finding->id" name="amount" type="number" min="0" :max="(int) $case->deposit_amount" step="1"
                :value="old('_finding') == $finding->id ? old('amount') : $finding->amount" />
        </div>

        <x-glass-textarea label="Alasan / dasar biaya" :id="'reason-' . $finding->id" name="reason" rows="3" maxlength="3000"
            :value="old('_finding') == $finding->id ? old('reason') : $finding->reason"
            placeholder="Jelaskan penyebab, bukti, dan dasar nilai potongan..." />

        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Keputusan
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>
@endforeach
@endif
@endunless
@endsection
