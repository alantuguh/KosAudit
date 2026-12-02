
@extends('layouts.glass')

@section('title', 'Daftar Inspeksi')

@section('content')

<x-glass-page-header
    eyebrow="Audit Kondisi Kamar"
    title="Daftar Inspeksi"
    description="Kelola pemeriksaan Check-in, Check-out, dokumentasi, dan komparasi kondisi kamar." />

<x-glass-card level="subtle" class="p-6 space-y-5">

    <div class="space-y-1">
        <h2 class="ui-heading-md">
            Pemeriksaan Kontrak
        </h2>

        <p class="ui-caption">
            Pilih kontrak untuk melakukan inspeksi,
            melihat bukti foto, atau membandingkan
            kondisi awal dan akhir kamar.
        </p>
    </div>

    @php
        $today = \Carbon\Carbon::today();
    @endphp

    <div class="overflow-x-auto">

        <table class="w-full min-w-[850px] text-sm text-left">

            <thead>
                <tr class="border-b border-white/20">
                    <th scope="col" class="p-3">Penghuni</th>
                    <th scope="col" class="p-3">Kamar</th>
                    <th scope="col" class="p-3">Periode</th>
                    <th scope="col" class="p-3">Kontrak</th>
                    <th scope="col" class="p-3">Inspeksi</th>
                    <th scope="col" class="p-3">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($rentals as $r)

                    @php
                        // Status berasal dari query daftar inspeksi.
                        $checkInStarted =
                            $r->checkin_any_id !== null;

                        $checkInCompleted =
                            $r->checkin_completed_id !== null;

                        $checkOutStarted =
                            $r->checkout_any_id !== null;

                        $checkOutCompleted =
                            $r->checkout_completed_id !== null;

                        $startDate = \Carbon\Carbon::parse(
                            $r->start_date
                        )->startOfDay();

                        $endDate = $r->end_date
                            ? \Carbon\Carbon::parse(
                                $r->end_date
                            )->startOfDay()
                            : null;

                        $withinRentalPeriod =
                            $today->gte($startDate)
                            && (
                                $endDate === null
                                || $today->lte($endDate)
                            );

                        $canStartCheckIn =
                            ! $checkInStarted
                            && $r->rental_status === 'scheduled'
                            && $r->room_status === 'kosong'
                            && $withinRentalPeriod;

                        // Aturan tanggal akhir tetap
                        // divalidasi ulang oleh backend.
                        $checkoutDateReached =
                            $endDate !== null
                            && $today->gte($endDate);

                        $canOpenCheckOut =
                            $checkInCompleted
                            && ! $checkOutCompleted
                            && $r->rental_status === 'active'
                            && $checkoutDateReached;

                        $canCompare =
                            $checkInCompleted
                            && $checkOutCompleted;

                        $statusLabel = match (
                            $r->rental_status
                        ) {
                            'scheduled' => 'Terjadwal',
                            'active' => 'Aktif',
                            'completed' => 'Selesai',
                            'cancelled' => 'Dibatalkan',
                            default => ucfirst(
                                $r->rental_status
                            ),
                        };
                    @endphp

                    <tr class="border-b border-white/10 align-top">

                        {{-- Penghuni --}}
                        <td class="p-3">
                            <p class="font-semibold">
                                {{ $r->tenant_name }}
                            </p>

                            <p class="ui-caption break-all mt-1">
                                {{ $r->rental_code }}
                            </p>
                        </td>

                        {{-- Kamar --}}
                        <td class="p-3">
                            Kamar {{ $r->room_number }}
                        </td>

                        {{-- Periode --}}
                        <td class="p-3 whitespace-nowrap">

                            {{ $startDate
                                ->copy()
                                ->locale('id')
                                ->translatedFormat('d M Y') }}

                            <span class="ui-caption">–</span>

                            {{ $endDate
                                ? $endDate
                                    ->copy()
                                    ->locale('id')
                                    ->translatedFormat('d M Y')
                                : 'Tanpa tanggal akhir' }}

                        </td>

                        {{-- Status Kontrak --}}
                        <td class="p-3">
                            <span class="font-medium">
                                {{ $statusLabel }}
                            </span>
                        </td>

                        {{-- Status Inspeksi --}}
                        <td class="p-3">

                            @if ($checkOutCompleted)

                                <span class="text-emerald-300 font-semibold">
                                    Check-out selesai
                                </span>

                                <p class="ui-caption mt-1">
                                    Siap dikomparasikan
                                </p>

                            @elseif ($checkInCompleted)

                                <span class="text-emerald-300 font-semibold">
                                    Check-in selesai
                                </span>

                                @if ($checkOutStarted)
                                    <p class="ui-caption mt-1">
                                        Check-out dalam proses
                                    </p>
                                @else
                                    <p class="ui-caption mt-1">
                                        Menunggu Check-out
                                    </p>
                                @endif

                            @elseif ($checkInStarted)

                                <span class="ui-caption">
                                    Check-in dalam proses
                                </span>

                            @else

                                <span class="ui-caption">
                                    Belum diperiksa
                                </span>

                            @endif

                        </td>

                        {{-- Aksi --}}
                        <td class="p-3">

                            <div class="flex flex-col items-start gap-2">

                                {{-- Check-in baru --}}
                                @if ($canStartCheckIn)

                                    <a
                                        href="{{ route(
                                            'inspeksi.checkin.create',
                                            ['rental' => $r->id]
                                        ) }}"
                                        class="ui-link font-semibold"
                                    >
                                        Mulai Check-in
                                    </a>

                                @endif

                                {{-- Bukti Check-in --}}
                                @if ($checkInCompleted)

                                    <a
                                        href="{{ route(
                                            'inspeksi.evidence.show',
                                            [
                                                'inspection' =>
                                                    $r->checkin_completed_id
                                            ]
                                        ) }}"
                                        class="ui-link"
                                    >
                                        Lihat Bukti Check-in
                                    </a>

                                @endif

                                {{-- Check-out --}}
                                @if ($canOpenCheckOut)

                                    <a
                                        href="{{ route(
                                            'inspeksi.checkout.create',
                                            ['rental' => $r->id]
                                        ) }}"
                                        class="ui-link font-semibold"
                                    >
                                        {{ $checkOutStarted
                                            ? 'Lanjutkan Check-out'
                                            : 'Mulai Check-out' }}
                                    </a>

                                @elseif (
                                    $checkInCompleted
                                    && ! $checkOutCompleted
                                    && $r->rental_status === 'active'
                                )

                                    @if ($endDate && ! $checkoutDateReached)

                                        <span class="ui-caption">
                                            Check-out mulai
                                            {{ $endDate
                                                ->copy()
                                                ->locale('id')
                                                ->translatedFormat('d M Y') }}
                                        </span>

                                    @elseif ($endDate === null)

                                        <span class="ui-caption">
                                            Tanggal akhir belum ditetapkan
                                        </span>

                                    @endif

                                @endif

                                {{-- Komparasi final --}}
                                @if ($canCompare)

                                    <a
                                        href="{{ route(
                                            'inspeksi.komparasi.show',
                                            ['rental' => $r->id]
                                        ) }}"
                                        class="ui-link font-semibold"
                                    >
                                        Lihat Komparasi
                                    </a>

                                @endif

                                {{-- Tidak ada tindakan --}}
                                @if (
                                    ! $canStartCheckIn
                                    && ! $checkInCompleted
                                )

                                    <span class="ui-caption">
                                        Belum tersedia
                                    </span>

                                @endif

                            </div>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td
                            colspan="6"
                            class="p-8 text-center"
                        >
                            <p class="font-semibold">
                                Belum ada kontrak
                            </p>

                            <p class="ui-caption mt-2">
                                Kontrak yang tersedia akan
                                ditampilkan di halaman ini.
                            </p>
                        </td>
                    </tr>

                @endforelse
            </tbody>

        </table>

    </div>

    {{-- Pagination --}}
    @if ($rentals->hasPages())
        <div>
            {{ $rentals->links() }}
        </div>
    @endif

    {{-- Informasi operasional --}}
    <div class="ui-inset p-4 space-y-2">

        <p class="font-semibold text-sm">
            Informasi Pemeriksaan
        </p>

        <p class="ui-caption">
            Check-in dilakukan saat kontrak memenuhi
            persyaratan pemeriksaan awal.
        </p>

        <p class="ui-caption">
            Check-out dapat dilakukan setelah Check-in
            selesai dan tanggal akhir sewa tercapai.
            Kelayakan akhir tetap ditentukan oleh backend.
        </p>

        <p class="ui-caption">
            Komparasi tersedia setelah Check-in
            dan Check-out berstatus final.
        </p>

    </div>

</x-glass-card>

@endsection
