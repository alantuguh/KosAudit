@extends('layouts.glass')

@section('title', 'Dashboard Pemilik')

@section('content')
@php
    $s = $dash['roomStatuses'];
    $total = $dash['totalRooms'];
    $rows = $dash['rows'];
    $actionCount = $rows->filter(fn ($r) => str_contains($r['tags'], 'action'))->count();
@endphp

<div class="flex w-full flex-col gap-6">

    {{-- Sapaan --}}
    <x-glass-card level="premium" class="p-6">
        <div>
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="ui-heading-lg">Selamat Datang, {{ auth()->user()->name }}</h1>

                    <x-glass-badge tone="success" :dot="true">
                        {{ config('kosaudit.property_name') }} &bull; {{ $total }} Kamar Total
                    </x-glass-badge>
                </div>

                <p class="ui-body-sm flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">verified</span>
                    Ringkasan kamar, inspeksi, dan deposit tersambung langsung ke database.
                </p>
            </div>

        </div>
    </x-glass-card>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
        {{-- Kartu dapat diklik: membuka halaman terkait dengan filter yang sesuai --}}
        <a href="{{ route('kamar.index', ['filter' => 'status-terisi']) }}" class="ui-stat-link" aria-label="Lihat kamar terisi">
            <x-glass-stat-card label="Kamar Terisi" :value="$s['terisi']" :unit="'/ ' . $total" icon="bed" tone="brand" subtitle="Lihat di Data Kamar" />
        </a>
        <a href="{{ route('kamar.index', ['filter' => 'status-kosong']) }}" class="ui-stat-link" aria-label="Lihat kamar kosong">
            <x-glass-stat-card label="Kamar Kosong" :value="$s['kosong']" unit="Unit" icon="meeting_room" tone="neutral" subtitle="Tersedia untuk disewa" />
        </a>
        <a href="{{ route('penghuni.index') }}" class="ui-stat-link" aria-label="Lihat daftar penghuni">
            <x-glass-stat-card label="Tenant Terdaftar" :value="$dash['totalTenants']" unit="Akun" icon="group" tone="info" subtitle="Lihat di Penghuni" />
        </a>
        <a href="{{ route('kamar.index', ['filter' => 'status-perbaikan']) }}" class="ui-stat-link" aria-label="Lihat kamar yang butuh perbaikan">
            <x-glass-stat-card label="Butuh Perbaikan" :value="$s['perawatan']" unit="Kamar" icon="construction" tone="warning" subtitle="Kelola di Data Kamar" />
        </a>
    </div>

    {{-- Aktivitas & keberatan --}}
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">

        <div class="min-w-0 lg:col-span-8">
            @if ($rows->isEmpty())
            <x-glass-empty-state icon="assignment" title="Aktivitas Terbaru">
                Belum ada aktivitas inspeksi dari kontrak milik akun ini. Mulai dari Daftar Inspeksi setelah kontrak sewa dibuat.

                <x-slot:actions>
                    <x-glass-button :href="route('inspeksi.index')" variant="primary" :block="false">
                        Buka Daftar Inspeksi
                    </x-glass-button>
                </x-slot:actions>
            </x-glass-empty-state>
            @else
            <x-glass-table
                id="dashboard-table"
                title="Aktivitas Terbaru"
                description="Catatan check-in, check-out, serta status penahanan dan verifikasi deposit"
                :per-page="5"
                :per-page-options="[5, 10, 30]"
                search-placeholder="Cari aktivitas..."
                :filters="['all' => 'Semua', 'checkout' => 'Check-out', 'action' => 'Perlu Tindakan (' . $actionCount . ')']"
                info-label="aktivitas inspeksi">
                <x-slot:head>
                    <tr>
                        <th>Penghuni</th>
                        <th>Kamar</th>
                        <th>Inspeksi</th>
                        <th>Tanggal</th>
                        <th>Status Audit</th>
                        <th class="ui-cell-end"><span class="sr-only">Aksi</span></th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                <tr data-tags="{{ $row['tags'] }}" @if ($row['keberatan']) data-tone="danger" @endif>
                    <td>
                        <div class="flex items-center gap-3">
                            <x-glass-avatar :name="$row['nama']" :tone="$row['tone']" />

                            <div>
                                <p class="font-semibold leading-tight">{{ $row['nama'] }}</p>
                                <p class="ui-caption">{{ $row['hp'] ?: 'Nomor belum dicatat' }}</p>
                            </div>
                        </div>
                    </td>

                    <td>
                        <a href="{{ route('kamar.show', $row['kamar']) }}" class="ui-link font-semibold">Kamar {{ $row['kamar'] }}</a>
                        <span class="ui-caption block">{{ $row['tipe'] }}</span>
                    </td>

                    <td>
                        @if ($row['jenis'] === 'Check-out')
                        <x-glass-badge tone="warning" icon="logout">Check-out</x-glass-badge>
                        @else
                        <x-glass-badge tone="success" icon="login">Check-in</x-glass-badge>
                        @endif
                    </td>

                    <td class="whitespace-nowrap tabular-nums">{{ $row['tanggal'] }}</td>

                    <td><x-glass-badge :status="$row['status']" /></td>

                    <td class="ui-cell-end">
                        <x-glass-button :href="$row['url']" :variant="$row['variant']" size="sm" :block="false">
                            {{ $row['aksi'] }}
                        </x-glass-button>
                    </td>
                </tr>
                @endforeach
            </x-glass-table>
            @endif
        </div>

        <div class="flex flex-col gap-6 lg:col-span-4">

            <x-glass-card level="subtle" class="space-y-4 p-6">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">report_problem</span>
                        <h3 class="ui-heading-md">Keberatan Penghuni</h3>
                    </div>

                    <x-glass-badge :tone="$dash['openDisputes'] > 0 ? 'danger' : 'neutral'">{{ $dash['openDisputes'] }} Aktif</x-glass-badge>
                </div>

                <p class="ui-body-sm">Tinjau sanggahan inventaris sebelum rincian deposit direvisi dan dana dikembalikan.</p>

                @forelse ($dash['disputes'] as $d)
                <div class="ui-inset space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold">{{ $d->tenant_name }} <span class="ui-caption">Kmr {{ $d->room_number }}</span></p>
                        <x-glass-badge :status="$d->status === 'open' ? 'Perlu Ditinjau' : 'Dalam Diskusi'" />
                    </div>

                    <p class="ui-quote">“{{ \Illuminate\Support\Str::limit($d->reason, 140) }}”</p>

                    <div class="grid grid-cols-1 gap-2">
                        <x-glass-button :href="route('inspeksi.komparasi.show', ['rental' => $d->rental_id])" :variant="$loop->first ? 'primary' : 'secondary'" size="sm">
                            <span class="material-symbols-outlined" aria-hidden="true">compare</span>
                            Buka Komparasi Foto
                        </x-glass-button>
                        <x-glass-button :href="route('deposit.audit.show', ['rental' => $d->rental_id])" variant="secondary" size="sm">
                            <span class="material-symbols-outlined" aria-hidden="true">image_search</span>
                            {{ $d->status === 'open' ? 'Tanggapi Keberatan' : 'Buka Bukti' }}
                        </x-glass-button>
                    </div>
                </div>
                @empty
                <div class="ui-inset flex items-center gap-3">
                    <span class="material-symbols-outlined ui-text-muted" aria-hidden="true">task_alt</span>
                    <p class="ui-body-sm">Belum ada keberatan aktif. Semua rincian deposit diterima penghuni.</p>
                </div>
                @endforelse

                @if ($dash['attention']->where('status', 'draft')->isNotEmpty())
                <a href="{{ route('deposit.perhitungan') }}" class="ui-link text-sm">
                    {{ $dash['attention']->where('status', 'draft')->count() }} audit deposit masih draft →
                </a>
                @endif
            </x-glass-card>

            <x-glass-card level="subtle" class="p-6">
                <div class="flex items-start gap-4">
                    <span class="ui-icon-tile ui-tone-brand">
                        <span class="material-symbols-outlined" aria-hidden="true">auto_awesome</span>
                    </span>

                    <div class="space-y-2">
                        <h4 class="ui-heading-md">Audit Berbasis Foto</h4>
                        <p class="ui-body-sm">
                            Transparansi audit foto komparasi sebelum dan sesudah huni mengurangi sengketa deposit kos dan mempercepat serah terima.
                        </p>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <x-glass-badge tone="brand" icon="photo_library">{{ $dash['photoCount'] }} foto bukti</x-glass-badge>
                            <a href="{{ route('inspeksi.komparasi') }}">
                                <x-glass-badge tone="info" icon="compare">{{ $dash['readyComparisons'] }} komparasi siap</x-glass-badge>
                            </a>
                        </div>
                    </div>
                </div>
            </x-glass-card>

        </div>
    </div>

</div>
@endsection
