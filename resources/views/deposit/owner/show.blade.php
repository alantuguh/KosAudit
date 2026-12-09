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
    $decisionLabel = ['pending' => ['Belum diputuskan', 'warning'], 'waived' => ['Tanpa Potongan', 'success'], 'charged' => ['Dipotong', 'danger'], 'wear' => ['Keausan Wajar', 'info']];
    $zeroDeposit = (int) $rental->deposit_amount === 0;
    $checkoutInspectionId = $case->checkout_id ?? \Illuminate\Support\Facades\DB::table('inspections')->where('rental_id', $rental->id)->where('type', 'check_out')->where('status', 'completed')->value('id');
    $canCorrect = $checkoutInspectionId && (! $case || $case->status === 'draft');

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
        @if ($canCorrect)
        <x-glass-button :href="route('inspeksi.koreksi', ['inspection' => $checkoutInspectionId])" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
            Koreksi Inspeksi
        </x-glass-button>
        @endif
        @if ($case && $versions->isNotEmpty())
        <x-glass-button :href="route('deposit.report.audit', ['case' => $case->id, 'cetak' => 1])" variant="primary" :block="false" target="_blank">
            <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span>
            Unduh PDF
        </x-glass-button>
        @endif
    </x-slot:actions>
</x-glass-page-header>

@if (! $rekening)
<x-glass-alert type="warning">
    Rekening pengembalian {{ $tenant->name }} belum dicatat. Catat lewat tombol “Catat Rekening” di atas, atau minta penghuni mengisinya dari portal.
</x-glass-alert>
@endif

@if ($zeroDeposit)
<x-glass-alert type="info">
    Deposit kontrak ini Rp0. Tidak ada dana yang dapat dipotong maupun dikembalikan; temuan tetap dicatat sebagai arsip (Tanpa Potongan / Keausan Wajar) dan proses diselesaikan tanpa transfer.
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
@if ($charged->sum('amount') > (int) $case->deposit_amount)
<x-glass-alert type="danger">
    Total potongan {{ $rupiah($charged->sum('amount')) }} melebihi deposit awal {{ $rupiah($case->deposit_amount) }}. Sisa deposit tidak boleh negatif — kurangi nominal potongan sebelum mengirim rincian.
</x-glass-alert>
@endif

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    {{-- Daftar potongan --}}
    <div class="min-w-0 xl:col-span-2">
        <x-glass-card level="subtle" class="ui-table-card">
            <div class="ui-table-toolbar">
                <div class="space-y-1">
                    <h2 class="ui-heading-md">Daftar Potongan</h2>
                    <p class="ui-body-sm">
                        Ditarik dari item yang kondisinya menurun — <strong>bukan keputusan potongan otomatis</strong>.
                        @if ($case->status === 'draft')
                        Putuskan setiap temuan: dipotong (beralasan + foto), keausan wajar, atau tanpa potongan. Item hilang wajib diverifikasi ulang.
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
                                        <div class="flex flex-wrap gap-1">
                                            <x-glass-badge :tone="$dTone">{{ $dLabel }}</x-glass-badge>
                                            @if ($finding->final_condition === 'tidak_ada')
                                                @if ($finding->missing_verification === 'confirmed')
                                                <x-glass-badge tone="danger">Dikonfirmasi Hilang</x-glass-badge>
                                                @elseif ($finding->missing_verification === 'found')
                                                <x-glass-badge tone="success">Ditemukan</x-glass-badge>
                                                @else
                                                <x-glass-badge tone="warning">Perlu Verifikasi Hilang</x-glass-badge>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Temuan" class="max-w-xs">
                                <p class="ui-body-sm">{{ $notes ?: 'Tidak ada catatan check-out.' }}</p>
                                @if ($finding->reason)
                                <p class="ui-caption mt-1">Alasan: {{ $finding->reason }}</p>
                                @endif
                                @if ($finding->missing_note)
                                <p class="ui-caption mt-1">Verifikasi: {{ $finding->missing_note }}</p>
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
                                @if ((int) $case->revision_no > 0)
                                @include('deposit.partials.thread', [
                                    'case' => $case, 'sortOrder' => $finding->sort_order, 'itemName' => $finding->item_name_snapshot,
                                    'messages' => $comments->get($finding->sort_order, collect()),
                                    'canPost' => ! ($case->status === 'paid' && $case->tenant_received_at),
                                ])
                                @endif
                            </td>
                            <td data-label="Biaya" class="ui-cell-num">
                                <div>
                                    <span @class(['font-semibold', 'ui-text-danger' => $finding->decision === 'charged', 'ui-text-muted' => $finding->decision !== 'charged'])>
                                        {{ $finding->decision === 'charged' ? $rupiah($finding->amount) : (in_array($finding->decision, ['waived', 'wear'], true) ? 'Rp 0' : '—') }}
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
                <p class="ui-caption">{{ $findings->count() }} temuan • {{ $charged->count() }} dipotong • {{ $findings->where('decision', 'wear')->count() }} keausan wajar • {{ $pending }} belum diputuskan</p>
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
                    <dd><x-glass-badge :status="StatusLabel::depositDetailed($case)" /></dd>
                </div>
            </dl>
            </div>

            @include('deposit.partials.deadline', ['case' => $case])

            <div class="ui-highlight space-y-1">
                <p class="ui-eyebrow">Deposit Dikembalikan</p>
                <p class="ui-amount">{{ $rupiah($case->status === 'paid' ? $case->paid_amount : $case->refund_amount) }}</p>
                <p class="ui-caption">
                    @switch($case->status)
                        @case('paid')
                            @if ((int) $case->paid_amount === 0) Selesai tanpa transfer (sisa deposit Rp0). @else Ditransfer {{ \Carbon\Carbon::parse($case->transferred_on)->locale('id')->translatedFormat('d M Y') }} • Ref. {{ $case->payment_reference }} @endif
                            @break
                        @case('approved')
                            {{ $case->approval_source === 'timeout' ? 'Disetujui otomatis karena penghuni tidak merespons hingga batas waktu.' : 'Disetujui penghuni.' }}
                            Status pembayaran: <strong>belum ditransfer</strong>. Transfer ke {{ $rekening ?? 'rekening penghuni' }}, lalu catat beserta buktinya di bawah.
                            @break
                        @case('awaiting_tenant') Menunggu penghuni menyetujui rincian melalui portal penghuni. @if ($settings->autoApprove()) Tanpa respons hingga batas waktu, rincian dianggap disetujui. @endif @break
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
            @elseif ($case->status === 'awaiting_tenant')
            <form method="POST" action="{{ route('deposit.audit.extend', ['case' => $case->id]) }}" class="flex items-end gap-2" data-submit-once>
                @csrf
                <div class="flex-1">
                    <x-glass-select label="Perpanjang batas respons" id="extend-days" name="days" :options="[1 => '+1 hari', 2 => '+2 hari', 3 => '+3 hari', 7 => '+7 hari']" value="1" />
                </div>
                <x-glass-button type="submit" variant="secondary" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">more_time</span>
                    Perpanjang
                </x-glass-button>
            </form>
            @elseif ($case->status === 'paid')
            <div class="ui-inset space-y-2">
                <p class="ui-eyebrow">Bukti & Konfirmasi Penerimaan</p>
                @if ($case->transfer_proof_path)
                <a href="{{ route('deposit.transfer.proof', ['case' => $case->id]) }}" target="_blank" rel="noopener" class="ui-link inline-flex items-center gap-1">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">receipt_long</span> Lihat bukti transfer
                </a>
                @endif
                @if ($case->tenant_received_at)
                <p class="ui-body-sm"><x-glass-badge tone="success">Dana diterima</x-glass-badge> Dikonfirmasi penghuni {{ \Carbon\Carbon::parse($case->tenant_received_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}.</p>
                @elseif ($case->tenant_receipt_issue)
                <p class="ui-body-sm ui-text-danger">Penghuni melaporkan dana belum diterima: “{{ $case->tenant_receipt_issue }}”</p>
                @else
                <p class="ui-caption">Menunggu penghuni mengonfirmasi dana telah diterima.</p>
                @endif
            </div>
            @endif
        </x-glass-card>

        @if ($case->status === 'approved')
        <x-glass-card level="subtle" class="space-y-4 p-6">
            @if ((int) $case->refund_amount === 0)
            <div class="space-y-1">
                <h2 class="ui-heading-md">Selesaikan Tanpa Transfer</h2>
                <p class="ui-caption">Sisa deposit Rp0 sehingga tidak ada dana yang ditransfer. Proses ditutup dan penghuni diberi tahu.</p>
            </div>
            <form method="POST" action="{{ route('deposit.audit.transfer', ['case' => $case->id]) }}" class="ui-modal-form" data-submit-once>
                @csrf
                <input type="hidden" name="amount" value="0">
                <input type="hidden" name="transferred_on" value="{{ $today }}">
                <x-glass-button type="submit" variant="primary">
                    <span class="material-symbols-outlined" aria-hidden="true">task_alt</span>
                    Tutup Proses Deposit
                </x-glass-button>
            </form>
            @else
            <div class="space-y-1">
                <h2 class="ui-heading-md">Catat Transfer</h2>
                <p class="ui-caption">Catat setelah transfer bank dilakukan di luar KosAudit. Sistem ini tidak memindahkan uang. Bukti transfer akan dapat dilihat penghuni.</p>
            </div>
            <form method="POST" action="{{ route('deposit.audit.transfer', ['case' => $case->id]) }}" class="ui-modal-form" enctype="multipart/form-data" data-submit-once>
                @csrf
                <x-glass-input label="Jumlah ditransfer (Rp)" id="paid-amount" name="amount" type="number" min="0" step="1" required :value="old('amount', $case->refund_amount)" />
                <x-glass-input label="Nomor referensi transfer" id="transfer-reference" name="reference" minlength="6" maxlength="120" required :value="old('reference')" placeholder="Min. 6 karakter" />
                <x-glass-input label="Tanggal transfer" id="transferred-on" name="transferred_on" type="date" :max="$today" :value="old('transferred_on', $today)" required />
                <x-glass-input label="Bukti transfer (JPG/PNG/WebP/PDF, maks. 4 MB)" id="transfer-proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required />
                <x-glass-button type="submit" variant="primary">
                    <span class="material-symbols-outlined" aria-hidden="true">task_alt</span>
                    Catat Transfer Selesai
                </x-glass-button>
            </form>
            @endif
        </x-glass-card>
        @endif

        <x-glass-card level="subtle" class="space-y-2 p-6">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">gavel</span>
                <h2 class="ui-heading-md">Aturan Keausan Wajar</h2>
            </div>
            <p class="ui-policy">{{ $settings->wearPolicy() }}</p>
            <p class="ui-caption">
                Kebijakan kontrak:
                @if ($rental->policy_accepted_at)
                    disetujui penghuni {{ \Carbon\Carbon::parse($rental->policy_accepted_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}.
                @else
                    belum disetujui penghuni.
                @endif
                <a href="{{ route('pengaturan.edit') }}" class="ui-link">Ubah kebijakan</a>
            </p>
        </x-glass-card>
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
        @php $disputedIds = json_decode($dispute->finding_ids ?? '[]', true) ?: []; @endphp
        @if ($disputedIds !== [])
        <p class="ui-caption">Item yang dikeberatkan: <strong>{{ $findings->whereIn('id', $disputedIds)->pluck('item_name_snapshot')->join(', ') ?: '—' }}</strong></p>
        @endif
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

{{-- Riwayat revisi & koreksi --}}
@if ($versions->isNotEmpty())
<x-glass-card level="subtle" class="space-y-4 p-6">
    <div class="space-y-1">
        <h2 class="ui-heading-md">Riwayat Revisi Deposit</h2>
        <p class="ui-caption">Setiap versi yang dikirim tersimpan permanen. Perubahan nominal, alasan potongan, keberatan, dan tanggapan terlihat juga oleh penghuni.</p>
    </div>
    @include('deposit.partials.history', ['versions' => $versions->sortBy('revision_no')->values(), 'disputes' => $disputes, 'forTenant' => false])
</x-glass-card>
@endif

@if ($corrections->isNotEmpty())
<x-glass-card level="subtle" class="space-y-3 p-6">
    <h2 class="ui-heading-md">Riwayat Koreksi Inspeksi</h2>
    <ul class="flex flex-col gap-2">
        @foreach ($corrections as $c)
        <li class="ui-inset space-y-1">
            <p class="font-semibold">{{ $c->item_name }} <span class="ui-caption">({{ $c->inspection_type === 'check_out' ? 'Check-out' : 'Check-in' }})</span></p>
            <p class="ui-body-sm">{{ StatusLabel::condition($c->old_condition) }} → {{ StatusLabel::condition($c->new_condition) }} • {{ $c->reason }}</p>
            <p class="ui-caption">{{ $c->author }} • {{ \Carbon\Carbon::parse($c->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</p>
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
    :description="StatusLabel::condition($finding->initial_condition) . ' → ' . StatusLabel::condition($finding->final_condition) . '. Potongan wajib beralasan dan didukung foto check-out. Keausan wajar akibat pemakaian normal tidak dipotong.'"
    :open="(string) old('_finding') === (string) $finding->id && $errors->any()">
    <form method="POST" action="{{ route('deposit.audit.finding', ['case' => $case->id, 'finding' => $finding->id]) }}" class="ui-modal-form" data-submit-once>
        @csrf
        <input type="hidden" name="_finding" value="{{ $finding->id }}">

        @if ($finding->final_condition === 'tidak_ada')
        <div class="ui-inset space-y-3">
            <p class="ui-body-sm"><strong>Verifikasi item hilang.</strong> Item tidak ditemukan saat Check-out. Periksa ulang kamar/area umum atau hubungi penghuni sebelum memutuskan.</p>
            <x-glass-select label="Hasil verifikasi ulang" :id="'missing-' . $finding->id" name="missing_verification" placeholder="Pilih hasil verifikasi"
                :options="['found' => 'Ditemukan kembali (tidak dipotong)', 'confirmed' => 'Dikonfirmasi hilang']"
                :value="old('_finding') == $finding->id ? old('missing_verification') : $finding->missing_verification" />
            <x-glass-input label="Catatan verifikasi" :id="'missing-note-' . $finding->id" name="missing_note" maxlength="1000"
                :value="old('_finding') == $finding->id ? old('missing_note') : $finding->missing_note" placeholder="Mis. sudah dicek gudang & dikonfirmasi penghuni via WA" />
        </div>
        @endif

        <x-glass-segmented
            name="decision"
            label="Keputusan"
            :value="old('_finding') == $finding->id ? old('decision') : $finding->decision"
            :options="$finding->final_condition === 'tidak_ada'
                ? ['pending' => 'Belum diputuskan', 'waived' => 'Tanpa potongan', 'charged' => 'Potong deposit']
                : ['pending' => 'Belum diputuskan', 'wear' => 'Keausan wajar', 'waived' => 'Tanpa potongan', 'charged' => 'Potong deposit']"
            :tones="['pending' => 'warning', 'wear' => 'info', 'waived' => 'success', 'charged' => 'danger']" />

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
