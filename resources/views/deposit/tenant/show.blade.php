
@extends('layouts.glass')

@section('title', 'Rincian Deposit Saya')

@section('content')

@php
    $rupiah = fn ($n) =>
        'Rp' . number_format((int) $n, 0, ',', '.');

    $labels = [
        'draft' => 'Sedang Direvisi Owner',
        'awaiting_tenant' => 'Menunggu Konfirmasi Anda',
        'disputed' => 'Keberatan Sedang Ditinjau',
        'approved' => 'Anda Sudah Menyetujui',
        'paid' => 'Pengembalian Dicatat Owner',
    ];
@endphp

{{-- ==========================================
     KOSAUDIT — TENANT DEPOSIT UI FIX

     Memperbaiki:
     - Kontras textarea keberatan
     - Tema Terang / Gelap / Sistem
     - Ukuran thumbnail bukti foto

     Tidak mengubah backend atau route.
     ========================================== --}}

<style>
    /* Default: sistem terang */
    :root {
        --ka-dispute-bg: #ffffff;
        --ka-dispute-text: #193b2a;
        --ka-dispute-placeholder: #526e5b;
        --ka-dispute-border: #789782;
        --ka-dispute-focus: #27704c;
        --ka-dispute-scheme: light;
    }

    /* Sistem mengikuti OS ketika tema tidak dipaksa */
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]):not([data-theme="dark"]) {
            --ka-dispute-bg: #183b2b;
            --ka-dispute-text: #ffffff;
            --ka-dispute-placeholder: #cbded0;
            --ka-dispute-border: #9bbca6;
            --ka-dispute-focus: #f0d18a;
            --ka-dispute-scheme: dark;
        }
    }

    /* Tema terang eksplisit */
    :root[data-theme="light"],
    body[data-theme="light"] {
        --ka-dispute-bg: #ffffff;
        --ka-dispute-text: #193b2a;
        --ka-dispute-placeholder: #526e5b;
        --ka-dispute-border: #789782;
        --ka-dispute-focus: #27704c;
        --ka-dispute-scheme: light;
    }

    /* Tema gelap eksplisit */
    :root[data-theme="dark"],
    body[data-theme="dark"] {
        --ka-dispute-bg: #183b2b;
        --ka-dispute-text: #ffffff;
        --ka-dispute-placeholder: #cbded0;
        --ka-dispute-border: #9bbca6;
        --ka-dispute-focus: #f0d18a;
        --ka-dispute-scheme: dark;
    }

    /* Form alasan keberatan */
    html body form.ka-deposit-dispute-form
    textarea.ka-dispute-reason {
        display: block;
        width: 100%;
        min-height: 120px;
        padding: 12px 14px;

        background-color: var(--ka-dispute-bg) !important;
        color: var(--ka-dispute-text) !important;
        -webkit-text-fill-color:
            var(--ka-dispute-text) !important;

        border: 1px solid var(--ka-dispute-border) !important;
        border-radius: 12px;

        caret-color: var(--ka-dispute-text);
        color-scheme: var(--ka-dispute-scheme);

        font: inherit;
        line-height: 1.6;
        opacity: 1 !important;

        resize: vertical;
        box-sizing: border-box;
    }

    /* Placeholder */
    html body form.ka-deposit-dispute-form
    textarea.ka-dispute-reason::placeholder {
        color: var(--ka-dispute-placeholder) !important;
        -webkit-text-fill-color:
            var(--ka-dispute-placeholder) !important;
        opacity: 1 !important;
    }

    /* Fokus keyboard */
    html body form.ka-deposit-dispute-form
    textarea.ka-dispute-reason:focus-visible {
        outline: 3px solid var(--ka-dispute-focus);
        outline-offset: 2px;
    }

    /* Input foto pendukung */
    .ka-deposit-dispute-form input[type="file"] {
        color: var(--ka-dispute-text);
        color-scheme: var(--ka-dispute-scheme);
        max-width: 100%;
    }

    .ka-deposit-dispute-form
    input[type="file"]::file-selector-button {
        background: var(--ka-dispute-bg);
        color: var(--ka-dispute-text);

        border: 1px solid var(--ka-dispute-border);
        border-radius: 8px;

        padding: 9px 12px;
        margin-right: 12px;

        cursor: pointer;
    }

    /* Thumbnail bukti inspeksi */
    .ka-photo-link {
        display: block;
        width: 96px;
        height: 96px;
        max-width: 100%;
        overflow: hidden;
        border-radius: 10px;
    }

    .ka-photo-link img.ka-evidence-thumbnail {
        display: block;
        width: 96px !important;
        height: 96px !important;
        max-width: 100% !important;

        object-fit: cover !important;
        border-radius: 10px;

        border: 1px solid var(--ka-dispute-border);
    }

    .ka-photo-link:focus-visible {
        outline: 3px solid var(--ka-dispute-focus);
        outline-offset: 3px;
    }

    /* Adaptasi layar kecil */
    @media (max-width: 640px) {
        html body form.ka-deposit-dispute-form
        textarea.ka-dispute-reason {
            font-size: 16px;
        }
    }

    /* Menghormati preferensi pengurangan animasi */
    @media (prefers-reduced-motion: reduce) {
        .ka-photo-link,
        .ka-dispute-reason {
            transition: none !important;
        }
    }
</style>

{{-- ==========================================
     HEADER HALAMAN
     ========================================== --}}

<x-glass-page-header
    eyebrow="Tahap 11B–D • Portal Penghuni"
    title="Rincian Deposit"
    description="Periksa keputusan item dan foto pendukung sebelum menyetujui atau mengajukan keberatan."
/>

{{-- PESAN BERHASIL --}}

@if(session('success'))
    <div
        role="status"
        class="ui-inset p-4 mt-4"
    >
        {{ session('success') }}
    </div>
@endif

{{-- PESAN VALIDASI --}}

@if($errors->any())
    <div
        role="alert"
        class="ui-inset p-4 mt-4"
    >
        <ul class="list-disc ml-5">
            @foreach($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- ==========================================
     RINGKASAN DEPOSIT
     ========================================== --}}

<x-glass-card
    level="subtle"
    class="p-6 space-y-4 mt-5"
>
    <h2 class="ui-heading-md">
        {{ $rental->rental_code }}
        · Revisi {{ $version->revision_no }}
    </h2>

    <p class="ui-caption">
        Status:
        {{ $labels[$audit->status] ?? $audit->status }}.
        Angka di bawah adalah revisi terakhir
        yang secara resmi dikirim.
    </p>

    <dl class="ui-dl">
        <div>
            <dt>Deposit Awal</dt>
            <dd>
                {{ $rupiah($version->deposit_amount) }}
            </dd>
        </div>

        <div>
            <dt>Total Potongan Terverifikasi</dt>
            <dd>
                {{ $rupiah($version->deduction_total) }}
            </dd>
        </div>

        <div>
            <dt>Nominal Pengembalian</dt>
            <dd class="font-bold">
                {{ $rupiah($version->refund_amount) }}
            </dd>
        </div>
    </dl>
</x-glass-card>

{{-- ==========================================
     RINCIAN KEPUTUSAN BARANG
     ========================================== --}}

<x-glass-card
    level="subtle"
    class="p-6 space-y-4 mt-5"
>
    <h2 class="ui-heading-md">
        Rincian Keputusan Barang
    </h2>

    @forelse($items as $item)

        <div class="ui-inset p-4 space-y-3">

            <p class="font-semibold">
                {{ $item['item'] }}
            </p>

            <p class="ui-caption">
                Kondisi
                {{ $item['initial_condition'] }}
                →
                {{ $item['final_condition'] }}
            </p>


{{-- Estimasi biaya dari snapshot audit --}}
@if(array_key_exists('estimated_replacement_cost', $item)
    && $item['estimated_replacement_cost'] !== null)

    <p class="text-sm">
        Estimasi biaya perbaikan/penggantian:
        <strong>
            {{ $rupiah($item['estimated_replacement_cost']) }}
        </strong>
    </p>

@else
    <p class="ui-caption">
        Estimasi biaya belum tercatat pada revisi ini.
    </p>
@endif


            <p>
                {{ $item['decision'] === 'charged'
                    ? 'Potongan'
                    : 'Tanpa Potongan'
                }}:

                <strong>
                    {{ $rupiah($item['amount']) }}
                </strong>
            </p>

            @if($item['reason'])
                <p class="text-sm whitespace-pre-line">
                    Dasar keputusan:
                    {{ $item['reason'] }}
                </p>
            @endif

            {{-- FOTO AWAL DAN AKHIR --}}

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                {{-- FOTO CHECK-IN --}}
                <div class="space-y-2">

                    <p class="ui-caption">
                        Foto awal
                    </p>

                    <div class="flex flex-wrap gap-3">

                        @forelse(
                            $item['before_photo_ids']
                            as $photoId
                        )

                            @php
                                $url = route(
                                    'deposit.evidence.photo',
                                    [
                                        'case' => $audit->id,
                                        'photo' => $photoId
                                    ]
                                );
                            @endphp

                            <a
                                href="{{ $url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="Lihat foto awal {{ $item['item'] }}"
                                class="ka-photo-link"
                            >
                                <img
                                    src="{{ $url }}"
                                    class="ka-evidence-thumbnail"
                                    loading="lazy"
                                    alt="Foto awal {{ $item['item'] }}"
                                />
                            </a>

                        @empty
                            <p class="ui-caption">
                                Tidak tersedia
                            </p>
                        @endforelse

                    </div>
                </div>

                {{-- FOTO CHECK-OUT --}}
                <div class="space-y-2">

                    <p class="ui-caption">
                        Foto akhir
                    </p>

                    <div class="flex flex-wrap gap-3">

                        @forelse(
                            $item['after_photo_ids']
                            as $photoId
                        )

                            @php
                                $url = route(
                                    'deposit.evidence.photo',
                                    [
                                        'case' => $audit->id,
                                        'photo' => $photoId
                                    ]
                                );
                            @endphp

                            <a
                                href="{{ $url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="Lihat foto akhir {{ $item['item'] }}"
                                class="ka-photo-link"
                            >
                                <img
                                    src="{{ $url }}"
                                    class="ka-evidence-thumbnail"
                                    loading="lazy"
                                    alt="Foto akhir {{ $item['item'] }}"
                                />
                            </a>

                        @empty
                            <p class="ui-caption">
                                Tidak tersedia
                            </p>
                        @endforelse

                    </div>
                </div>

            </div>
        </div>

    @empty

        <p class="ui-caption">
            Tidak ada temuan kondisi memburuk;
            potongan Rp0.
        </p>

    @endforelse
</x-glass-card>

{{-- ==========================================
     RIWAYAT KEBERATAN
     ========================================== --}}

@if($dispute)

    <x-glass-card
        level="subtle"
        class="p-6 space-y-3 mt-5"
    >
        <h2 class="ui-heading-md">
            Riwayat Keberatan
        </h2>

        <p class="whitespace-pre-line">
            {{ $dispute->reason }}
        </p>

        <p class="ui-caption">
            Status keberatan:
            {{ $dispute->status }}
        </p>

        @if($disputePhoto)
            <a
                class="ui-link"
                href="{{ route(
                    'deposit.dispute.photo',
                    [
                        'case' => $audit->id,
                        'photo' => $disputePhoto->id
                    ]
                ) }}"
                target="_blank"
                rel="noopener noreferrer"
            >
                Foto yang Anda Lampirkan
            </a>
        @endif

        @if($dispute->owner_response)
            <p class="whitespace-pre-line">
                Tanggapan Owner:
                {{ $dispute->owner_response }}
            </p>
        @endif

    </x-glass-card>

@endif

{{-- ==========================================
     KONFIRMASI PENGHUNI
     ========================================== --}}

@if($audit->status === 'awaiting_tenant')

    <x-glass-card
        level="subtle"
        class="p-6 space-y-5 mt-5"
    >

        <h2 class="ui-heading-md">
            Konfirmasi Anda
        </h2>

        {{-- PERSETUJUAN --}}
        <form
            method="POST"
            action="{{ route(
                'deposit.tenant.approve',
                ['case' => $audit->id]
            ) }}"
            class="space-y-3"
            data-submit-once
        >
            @csrf

            <label class="flex gap-3 items-start">

                <input
                    type="checkbox"
                    name="confirm"
                    value="1"
                    required
                    class="mt-1"
                />

                <span>
                    Saya sudah meninjau seluruh rincian
                    dan menyetujui nominal pengembalian
                    {{ $rupiah($version->refund_amount) }}.
                </span>

            </label>

            <x-glass-button
                type="submit"
                variant="primary"
                :block="false"
            >
                Setuju Nominal Pengembalian
            </x-glass-button>

        </form>

        <hr class="opacity-30" />

        {{-- PENGAJUAN KEBERATAN --}}
        <form
            method="POST"
            action="{{ route(
                'deposit.tenant.dispute',
                ['case' => $audit->id]
            ) }}"
            enctype="multipart/form-data"
            class="ka-deposit-dispute-form space-y-3"
            data-submit-once
        >
            @csrf

            {{-- LABEL ALASAN --}}
            <label
                class="block font-medium"
                for="reason"
            >
                Alasan keberatan
                (minimal 10 karakter)
            </label>

            {{-- TEXTAREA SUDAH DIPERBAIKI --}}
            <textarea
                id="reason"
                name="reason"
                rows="4"
                minlength="10"
                maxlength="3000"
                required
                class="ka-dispute-reason"
                placeholder="Jelaskan item atau nominal yang tidak sesuai dan alasan Anda..."
            >{{ old('reason') }}</textarea>

            {{-- UPLOAD FOTO --}}
            <label
                class="block font-medium"
                for="photo"
            >
                Foto pendukung
                (opsional; JPG/PNG/WebP, maksimal 3 MB)
            </label>

            <input
                id="photo"
                name="photo"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="block w-full"
            />

            {{-- SUBMIT KEBERATAN --}}
            <x-glass-button
                type="submit"
                variant="secondary"
                :block="false"
            >
                Ajukan Keberatan
            </x-glass-button>

        </form>

    </x-glass-card>

{{-- ==========================================
     DEPOSIT SUDAH DICATAT
     ========================================== --}}

@elseif($audit->status === 'paid')

    <x-glass-card
        level="subtle"
        class="p-6 space-y-2 mt-5"
    >
        <h2 class="ui-heading-md">
            Pengembalian Dicatat oleh Owner
        </h2>

        <p>
            Nominal:
            {{ $rupiah($audit->paid_amount) }}
            · Referensi:
            {{ $audit->payment_reference }}
        </p>

        <p class="ui-caption">
            Pencatatan manual, bukan konfirmasi
            otomatis dari bank.
            Periksa rekening Anda.
        </p>

    </x-glass-card>

@endif

{{-- ==========================================
     KEMBALI KE DAFTAR DEPOSIT
     ========================================== --}}

<div class="mt-6">

    <x-glass-button
        :href="route('deposit.tenant.index')"
        variant="secondary"
        :block="false"
    >
        Kembali ke Daftar Deposit
    </x-glass-button>

</div>

@endsection
