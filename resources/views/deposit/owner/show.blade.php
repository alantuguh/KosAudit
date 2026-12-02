
@extends('layouts.glass')

@section('title', 'Audit Deposit Kontrak')

@section('content')
@php
    $rupiah = fn ($value) =>
        'Rp' . number_format((int) $value, 0, ',', '.');

    $statusLabels = [
        'draft' => 'Draft Owner',
        'awaiting_tenant' => 'Menunggu Penghuni',
        'disputed' => 'Ada Keberatan',
        'approved' => 'Disetujui Penghuni',
        'paid' => 'Pengembalian Dicatat',
    ];
@endphp

{{-- ==========================================
     PERBAIKAN KONTRAS FORM AUDIT DEPOSIT
     Tidak mengubah validasi atau backend.
     ========================================== --}}
<style>
    :root {
        --deposit-field-bg: #1b3b2c;
        --deposit-field-text: #ffffff;
        --deposit-field-border: #a0baa9;
        --deposit-field-placeholder: #cfdfd3;
        --deposit-field-label: #f5faf6;
        --deposit-field-focus: #f0d18a;
        --deposit-field-scheme: dark;
    }

    :root[data-theme="light"] {
        --deposit-field-bg: #ffffff;
        --deposit-field-text: #193b2a;
        --deposit-field-border: #789782;
        --deposit-field-placeholder: #526e5b;
        --deposit-field-label: #243e2d;
        --deposit-field-focus: #a26a29;
        --deposit-field-scheme: light;
    }

    @media (prefers-color-scheme: light) {
        :root:not([data-theme]) {
            --deposit-field-bg: #ffffff;
            --deposit-field-text: #193b2a;
            --deposit-field-border: #789782;
            --deposit-field-placeholder: #526e5b;
            --deposit-field-label: #243e2d;
            --deposit-field-focus: #a26a29;
            --deposit-field-scheme: light;
        }
    }

    .deposit-audit-form .deposit-form-label {
        display: block;
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--deposit-field-label) !important;
        line-height: 1.5;
    }

    .deposit-audit-form .deposit-form-control {
        display: block;
        width: 100%;
        min-height: 46px;
        padding: 12px 14px;

        border-radius: 12px;
        border: 1px solid var(--deposit-field-border) !important;

        background-color: var(--deposit-field-bg) !important;
        color: var(--deposit-field-text) !important;

        color-scheme: var(--deposit-field-scheme);
        font: inherit;
        font-size: 0.925rem;
        line-height: 1.5;
        opacity: 1;
        box-sizing: border-box;
    }

    .deposit-audit-form .deposit-form-control option {
        background-color: var(--deposit-field-bg) !important;
        color: var(--deposit-field-text) !important;
    }

    .deposit-audit-form
    .deposit-form-control::placeholder {
        color: var(--deposit-field-placeholder) !important;
        opacity: 1 !important;
    }

    .deposit-audit-form
    .deposit-form-control:focus-visible {
        outline: 3px solid var(--deposit-field-focus);
        outline-offset: 2px;
        border-color: var(--deposit-field-focus) !important;
    }

    .deposit-audit-form textarea.deposit-form-control {
        min-height: 110px;
        resize: vertical;
    }

    .deposit-audit-form
    .deposit-form-control:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    @media (max-width: 640px) {
        .deposit-audit-form .deposit-form-control {
            font-size: 16px;
        }
    }
</style>

<x-glass-page-header
    eyebrow="Tahap 11 • Audit Deposit"
    title="Verifikasi Deposit"
    description="Tentukan biaya secara manual, kirim rincian, tanggapi keberatan, dan catat transfer eksternal."
/>

{{-- PESAN KEBERHASILAN --}}
@if(session('success'))
    <div
        class="ui-inset p-4 mt-4"
        role="status"
    >
        {{ session('success') }}
    </div>
@endif

{{-- PESAN KESALAHAN --}}
@if($errors->any())
    <div
        class="ui-inset p-4 mt-4"
        role="alert"
    >
        <p class="font-semibold">
            Tindakan belum dapat disimpan:
        </p>

        <ul class="list-disc ml-5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- ==========================================
     INFORMASI KONTRAK
     ========================================== --}}
<x-glass-card
    level="subtle"
    class="p-6 space-y-4 mt-5"
>
    <h2 class="ui-heading-md">
        Kontrak & Status
    </h2>

    <dl class="ui-dl">
        <div>
            <dt>Kode</dt>
            <dd class="ui-num">
                {{ $rental->rental_code }}
            </dd>
        </div>

        <div>
            <dt>Penghuni</dt>
            <dd>{{ $tenant->name ?? '—' }}</dd>
        </div>

        <div>
            <dt>Kamar</dt>
            <dd>{{ $room->room_number ?? '—' }}</dd>
        </div>

        <div>
            <dt>Deposit awal</dt>
            <dd>{{ $rupiah($rental->deposit_amount) }}</dd>
        </div>

        <div>
            <dt>Status audit</dt>
            <dd>
                {{ $case
                    ? ($statusLabels[$case->status] ?? $case->status)
                    : 'Belum dibuat'
                }}
            </dd>
        </div>

        @if($case)
            <div>
                <dt>Revisi terkirim</dt>
                <dd>{{ $case->revision_no }}</dd>
            </div>

            <div>
                <dt>Total potongan terkirim</dt>
                <dd>{{ $rupiah($case->deduction_total) }}</dd>
            </div>

            <div>
                <dt>Pengembalian terkirim</dt>
                <dd class="font-bold">
                    {{ $rupiah($case->refund_amount) }}
                </dd>
            </div>
        @endif
    </dl>

    <div class="flex flex-wrap gap-3">
        <x-glass-button
            :href="route('deposit.perhitungan')"
            variant="secondary"
            :block="false"
        >
            Kembali ke Daftar
        </x-glass-button>

        <x-glass-button
            :href="route('inspeksi.komparasi.show', [
                'rental' => $rental->id
            ])"
            variant="secondary"
            :block="false"
        >
            Lihat Komparasi
        </x-glass-button>
    </div>

    @unless($case)
        <form
            method="POST"
            action="{{ route('deposit.audit.start', [
                'rental' => $rental->id
            ]) }}"
            data-submit-once
        >
            @csrf

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false"
            >
                Mulai Audit Manual
            </x-glass-button>

            <p class="ui-caption">
                Memulai audit tidak mengubah inspeksi final,
                kamar, atau nominal deposit.
            </p>
        </form>
    @endunless
</x-glass-card>

@if($case)

{{-- ==========================================
     TEMUAN KONDISI MEMBURUK
     ========================================== --}}
<x-glass-card
    level="subtle"
    class="p-6 space-y-4 mt-5"
>
    <h2 class="ui-heading-md">
        Temuan Kondisi Memburuk
        ({{ $findings->count() }})
    </h2>

    <p class="ui-caption">
        Setiap temuan wajib ditinjau.
        Keputusan tanpa potongan bernilai Rp0.
        Potongan wajib memiliki alasan dan foto Check-out.
    </p>

    @forelse($findings as $finding)
        <div class="ui-inset p-4 space-y-3">

            <p class="font-semibold">
                {{ $finding->sort_order }}.
                {{ $finding->item_name_snapshot }}
            </p>

            <p class="ui-caption">
                {{ ucfirst(str_replace(
                    '_', ' ', $finding->initial_condition
                )) }}
                →
                {{ ucfirst(str_replace(
                    '_', ' ', $finding->final_condition
                )) }}
            </p>

            <p class="ui-caption">
                Keputusan sekarang:
                <strong>{{ $finding->decision }}</strong>
                ·
                {{ $rupiah($finding->amount) }}
            </p>

            @if($finding->reason)
                <p class="whitespace-pre-line text-sm">
                    Alasan: {{ $finding->reason }}
                </p>
            @endif

            @if($case->status === 'draft')

                <form
                    method="POST"
                    action="{{ route('deposit.audit.finding', [
                        'case' => $case->id,
                        'finding' => $finding->id
                    ]) }}"
                    class="deposit-audit-form space-y-3"
                    data-submit-once
                >
                    @csrf

                    {{-- KEPUTUSAN --}}
                    <label
                        class="deposit-form-label"
                        for="decision-{{ $finding->id }}"
                    >
                        Keputusan verifikasi
                    </label>

                    <select
                        id="decision-{{ $finding->id }}"
                        name="decision"
                        required
                        class="deposit-form-control"
                    >
                        @foreach([
                            'pending' => 'Belum diputuskan',
                            'waived' => 'Tanpa potongan',
                            'charged' => 'Dibebankan setelah diverifikasi'
                        ] as $value => $label)
                            <option
                                value="{{ $value }}"
                                @selected($finding->decision === $value)
                            >
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>

                    {{-- ESTIMASI BIAYA --}}
                    <label
                        class="deposit-form-label"
                        for="estimated-{{ $finding->id }}"
                    >
                        Estimasi biaya perbaikan/penggantian (Rp)
                    </label>

                    <input
                        id="estimated-{{ $finding->id }}"
                        name="estimated_replacement_cost"
                        type="number"
                        min="0"
                        step="1"
                        value="{{ old('estimated_replacement_cost', $finding->estimated_replacement_cost ?? 0) }}"
                        class="deposit-form-control"
                        required
                    />

                    {{-- NOMINAL POTONGAN --}}
                    <label
                        class="deposit-form-label"
                        for="amount-{{ $finding->id }}"
                    >
                        Nominal potongan
                        (Rp, isi 0 jika tanpa potongan)
                    </label>

                    <input
                        id="amount-{{ $finding->id }}"
                        name="amount"
                        type="number"
                        min="0"
                        max="{{ (int) $case->deposit_amount }}"
                        step="1"
                        value="{{ old('amount', $finding->amount) }}"
                        class="deposit-form-control"
                    />

                    {{-- ALASAN --}}
                    <label
                        class="deposit-form-label"
                        for="reason-{{ $finding->id }}"
                    >
                        Alasan / dasar biaya
                    </label>

                    <textarea
                        id="reason-{{ $finding->id }}"
                        name="reason"
                        rows="3"
                        maxlength="3000"
                        class="deposit-form-control"
                        placeholder="Jelaskan penyebab, bukti, dan alasan nilai potongan..."
                    >{{ old('reason', $finding->reason) }}</textarea>

                    <x-glass-button
                        type="submit"
                        variant="primary"
                        :block="false"
                    >
                        Simpan Keputusan
                    </x-glass-button>
                </form>
            @endif
        </div>

    @empty
        <div class="ui-inset p-4">
            <p class="ui-caption">
                Tidak ada kondisi yang memburuk.
                Audit dapat dikirim tanpa potongan (Rp0).
            </p>
        </div>
    @endforelse

    {{-- PUBLIKASI RINCIAN --}}
    @if($case->status === 'draft')
        <form
            method="POST"
            action="{{ route('deposit.audit.publish', [
                'case' => $case->id
            ]) }}"
            data-submit-once
        >
            @csrf

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false"
            >
                Kirim Rincian ke Penghuni
            </x-glass-button>

            <p class="ui-caption">
                Setelah dikirim, keputusan terkunci
                sampai Penghuni menyetujui atau
                mengajukan keberatan.
            </p>
        </form>
    @endif
</x-glass-card>

{{-- ==========================================
     RIWAYAT KEBERATAN
     ========================================== --}}
@if($dispute)
    <x-glass-card
        level="subtle"
        class="p-6 space-y-4 mt-5"
    >
        <h2 class="ui-heading-md">
            Riwayat Keberatan —
            Revisi {{ $dispute->revision_no }}
        </h2>

        <p class="whitespace-pre-line">
            {{ $dispute->reason }}
        </p>

        <p class="ui-caption">
            Status: {{ $dispute->status }}
        </p>

        @if($disputePhoto)
            <a
                class="ui-link"
                href="{{ route('deposit.dispute.photo', [
                    'case' => $case->id,
                    'photo' => $disputePhoto->id
                ]) }}"
                target="_blank"
                rel="noopener noreferrer"
            >
                Lihat Foto Keberatan (Privat)
            </a>
        @endif

        @if($dispute->owner_response)
            <p class="whitespace-pre-line">
                Tanggapan Owner:
                {{ $dispute->owner_response }}
            </p>
        @endif

        @if($case->status === 'disputed')
            <form
                method="POST"
                action="{{ route('deposit.audit.respond', [
                    'case' => $case->id
                ]) }}"
                class="deposit-audit-form space-y-3"
                data-submit-once
            >
                @csrf

                <label
                    for="response"
                    class="deposit-form-label"
                >
                    Tanggapan terhadap keberatan
                    (minimal 10 karakter)
                </label>

                <textarea
                    id="response"
                    name="response"
                    rows="4"
                    minlength="10"
                    maxlength="3000"
                    required
                    class="deposit-form-control"
                ></textarea>

                <x-glass-button
                    type="submit"
                    variant="primary"
                    :block="false"
                >
                    Tanggapi & Buka Revisi
                </x-glass-button>
            </form>
        @endif
    </x-glass-card>
@endif

{{-- ==========================================
     PENCATATAN TRANSFER EKSTERNAL
     ========================================== --}}
@if($case->status === 'approved')
    <x-glass-card
        level="subtle"
        class="p-6 space-y-4 mt-5"
    >
        <h2 class="ui-heading-md">
            Catat Pengembalian Eksternal
        </h2>

        <p class="ui-caption">
            Hanya catat setelah transfer bank dilakukan
            di luar KosAudit.
            Sistem ini tidak memindahkan uang.
        </p>

        <form
            method="POST"
            action="{{ route('deposit.audit.transfer', [
                'case' => $case->id
            ]) }}"
            class="deposit-audit-form space-y-3"
            data-submit-once
        >
            @csrf

            <label
                class="deposit-form-label"
                for="paid-amount"
            >
                Jumlah yang benar-benar ditransfer (Rp)
            </label>

            <input
                id="paid-amount"
                name="amount"
                type="number"
                min="0"
                step="1"
                required
                value="{{ $case->refund_amount }}"
                class="deposit-form-control"
            />

            <label
                class="deposit-form-label"
                for="transfer-reference"
            >
                Nomor referensi transfer
                (min. 6 karakter)
            </label>

            <input
                id="transfer-reference"
                name="reference"
                type="text"
                minlength="6"
                maxlength="120"
                required
                class="deposit-form-control"
            />

            <label
                class="deposit-form-label"
                for="transferred-on"
            >
                Tanggal transfer eksternal
            </label>

            <input
                id="transferred-on"
                name="transferred_on"
                type="date"
                max="{{ now()->toDateString() }}"
                value="{{ now()->toDateString() }}"
                required
                class="deposit-form-control"
            />

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false"
            >
                Catat Transfer Selesai
            </x-glass-button>
        </form>
    </x-glass-card>
@endif

{{-- ==========================================
     INFORMASI TRANSFER SELESAI
     ========================================== --}}
@if($case->status === 'paid')
    <x-glass-card
        level="subtle"
        class="p-6 space-y-3 mt-5"
    >
        <h2 class="ui-heading-md">
            Pengembalian Telah Dicatat
        </h2>

        <p>
            {{ $rupiah($case->paid_amount) }}
            ·
            Referensi: {{ $case->payment_reference }}
        </p>

        <p class="ui-caption">
            Tanggal transfer eksternal:
            {{ $case->transferred_on }}.
            Catatan ini bukan bukti otomatis dari bank.
        </p>
    </x-glass-card>
@endif

{{-- ==========================================
     RIWAYAT VERSI AUDIT
     ========================================== --}}
@if($versions->isNotEmpty())
    <x-glass-card
        level="subtle"
        class="p-6 space-y-2 mt-5"
    >
        <h2 class="ui-heading-md">
            Riwayat Rincian Terkirim
            (Tidak Ditimpa)
        </h2>

        @foreach($versions as $version)
            <div class="ui-inset p-3">
                <p>
                    Revisi {{ $version->revision_no }}
                    ·
                    {{ $rupiah($version->refund_amount) }}
                    dikembalikan
                </p>

                <p class="ui-caption">
                    Dikirim: {{ $version->published_at }}
                </p>
            </div>
        @endforeach
    </x-glass-card>
@endif

@endif

@endsection
