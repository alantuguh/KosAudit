@extends('layouts.glass')

@section('title', 'Daftar Inspeksi')

@section('content')
@php
    use App\Support\StatusLabel;

    $today = now('Asia/Jakarta')->startOfDay();
    $fmt = fn ($d) => \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y');

    $rows = collect($rentals)->map(function ($r) use ($today, $fmt) {
        $start = \Carbon\Carbon::parse($r->start_date, 'Asia/Jakarta')->startOfDay();
        $end = $r->end_date ? \Carbon\Carbon::parse($r->end_date, 'Asia/Jakarta')->startOfDay() : null;

        $checkInDone = $r->checkin_completed_id !== null;
        $checkOutStarted = $r->checkout_any_id !== null;
        $checkOutDone = $r->checkout_completed_id !== null;
        $within = $today->gte($start) && ($end === null || $today->lte($end));

        // Aturan yang sama dengan backend (backend tetap memvalidasi ulang).
        $canCheckIn = $r->checkin_any_id === null && $r->rental_status === 'scheduled' && $r->room_status === 'kosong' && $within;
        $checkoutReached = $end !== null && $today->gte($end);
        $canCheckOut = $checkInDone && ! $checkOutDone && $r->rental_status === 'active' && $checkoutReached;

        $checkIn = match (true) {
            $checkInDone => ['Selesai', 'success', 'task_alt'],
            $r->checkin_any_id !== null => ['Dalam proses', 'warning', 'pending'],
            $canCheckIn => ['Siap diperiksa', 'info', 'schedule'],
            default => ['Mulai ' . $fmt($r->start_date), 'neutral', 'event'],
        };

        $checkOut = match (true) {
            $checkOutDone => ['Selesai', 'success', 'task_alt'],
            $checkOutStarted => ['Draft', 'warning', 'edit_note'],
            ! $checkInDone => ['—', 'neutral', null],
            $canCheckOut => ['Siap diperiksa', 'info', 'schedule'],
            $end === null => ['Tanpa tanggal akhir', 'neutral', null],
            default => ['Mulai ' . $fmt($r->end_date), 'neutral', 'event'],
        };

        $actions = [];
        if ($canCheckIn) {
            $actions[] = ['Mulai Check-in', route('inspeksi.checkin.create', ['rental' => $r->id]), 'primary', 'login'];
        }
        if ($canCheckOut) {
            $actions[] = [$checkOutStarted ? 'Lanjutkan Check-out' : 'Mulai Check-out', route('inspeksi.checkout.create', ['rental' => $r->id]), 'primary', 'logout'];
        }
        if ($checkInDone && $checkOutDone) {
            $actions[] = ['Komparasi', route('inspeksi.komparasi.show', ['rental' => $r->id]), 'secondary', 'compare'];
        }
        if ($checkInDone) {
            $actions[] = ['Bukti Check-in', route('inspeksi.evidence.show', ['inspection' => $r->checkin_completed_id]), 'secondary', 'photo_library'];
        }
        if ($checkInDone) {
            $actions[] = ['Koreksi', route('inspeksi.koreksi', ['inspection' => $r->checkout_completed_id ?? $r->checkin_completed_id]), 'secondary', 'edit_note'];
        }

        $tags = [];
        if ($canCheckIn || $canCheckOut) $tags[] = 'action';
        if (! $checkInDone) $tags[] = 'checkin';
        if ($checkInDone && ! $checkOutDone) $tags[] = 'checkout';
        if ($checkOutDone) $tags[] = 'done';

        return [
            'id' => $r->id,
            'penghuni' => $r->tenant_name,
            'kode' => $r->rental_code,
            'kamar' => $r->room_number,
            'kamarStatus' => StatusLabel::room($r->room_status),
            'periode' => $fmt($r->start_date) . ' – ' . ($r->end_date ? $fmt($r->end_date) : 'Terbuka'),
            'kontrak' => StatusLabel::rental($r->rental_status),
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'actions' => $actions,
            'tags' => implode(' ', $tags),
        ];
    });

    $count = fn (string $tag) => $rows->filter(fn ($r) => str_contains($r['tags'], $tag))->count();
@endphp

<x-glass-page-header
    eyebrow="Audit Kondisi Kamar"
    title="Daftar Inspeksi"
    description="Kelola pemeriksaan check-in, check-out, foto bukti, dan komparasi kondisi kamar per kontrak.">
    <x-slot:actions>
        <x-glass-button :href="route('inspeksi.komparasi')" variant="secondary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">compare</span>
            Komparasi Inspeksi
        </x-glass-button>
        <x-glass-button :href="route('sewa.index')" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">add</span>
            Kontrak Baru
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<section aria-label="Ringkasan inspeksi" class="grid grid-cols-2 gap-4 xl:grid-cols-4 xl:gap-6">
    <x-glass-stat-card label="Perlu Diperiksa" :value="$count('action')" unit="Kontrak" icon="pending_actions" tone="warning" subtitle="Check-in / check-out jatuh tempo" />
    <x-glass-stat-card label="Belum Check-in" :value="$count('checkin')" unit="Kontrak" icon="login" tone="info" subtitle="Kontrak terjadwal" />
    <x-glass-stat-card label="Menunggu Check-out" :value="$count('checkout')" unit="Kontrak" icon="logout" tone="brand" subtitle="Penghuni sedang menempati" />
    <x-glass-stat-card label="Selesai Diperiksa" :value="$count('done')" unit="Kontrak" icon="task_alt" tone="success" subtitle="Siap komparasi & audit" />
</section>

@if ($rows->isEmpty())
<x-glass-empty-state icon="assignment_turned_in" title="Belum ada kontrak untuk diperiksa">
    Inspeksi dilakukan per kontrak sewa. Buat kontrak terlebih dahulu, lalu lakukan Check-in pada tanggal mulai sewa.

    <x-slot:actions>
        <x-glass-button :href="route('sewa.index')" variant="primary" :block="false">Buka Kontrak Sewa</x-glass-button>
    </x-slot:actions>
</x-glass-empty-state>
@else
<x-glass-table
    id="inspeksi-table"
    title="Pemeriksaan Kontrak"
    description="Pilih kontrak untuk melakukan inspeksi, melihat bukti foto, atau membandingkan kondisi awal dan akhir."
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25, 50]"
    search-placeholder="Cari penghuni, kamar, atau kode..."
    info-label="kontrak"
    :filters="[
        'all' => 'Semua',
        'action' => 'Perlu Diperiksa',
        'checkin' => 'Belum Check-in',
        'checkout' => 'Menunggu Check-out',
        'done' => 'Selesai Diperiksa',
    ]">
    <x-slot:head>
        <tr>
            <th scope="col">Penghuni</th>
            <th scope="col">Kamar</th>
            <th scope="col">Periode</th>
            <th scope="col">Check-in</th>
            <th scope="col">Check-out</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>

    @foreach ($rows as $row)
    <tr data-tags="{{ $row['tags'] }}">
        <td>
            <div class="flex items-center gap-3">
                <x-glass-avatar :name="$row['penghuni']" />
                <div class="min-w-0">
                    <p class="font-semibold leading-tight">{{ $row['penghuni'] }}</p>
                    <p class="ui-caption"><span class="ui-code" title="{{ $row['kode'] }}">{{ $row['kode'] }}</span></p>
                </div>
            </div>
        </td>
        <td data-label="Kamar">
            <a href="{{ route('kamar.show', $row['kamar']) }}" class="ui-link font-semibold">Kamar {{ $row['kamar'] }}</a>
            <span class="ui-caption block">Kontrak {{ $row['kontrak'] }}</span>
        </td>
        <td data-label="Periode" class="ui-num whitespace-nowrap">{{ $row['periode'] }}</td>
        <td data-label="Check-in">
            <x-glass-badge :tone="$row['checkIn'][1]" :icon="$row['checkIn'][2]">{{ $row['checkIn'][0] }}</x-glass-badge>
        </td>
        <td data-label="Check-out">
            <x-glass-badge :tone="$row['checkOut'][1]" :icon="$row['checkOut'][2]">{{ $row['checkOut'][0] }}</x-glass-badge>
        </td>
        <td class="ui-cell-end">
            <div class="flex flex-wrap justify-end gap-2">
                @forelse ($row['actions'] as [$label, $url, $variant, $icon])
                <x-glass-button :href="$url" :variant="$variant" size="sm" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                    {{ $label }}
                </x-glass-button>
                @empty
                <span class="ui-caption">Belum tersedia</span>
                @endforelse
            </div>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif

<x-glass-card level="subtle" class="p-6">
    <div class="flex items-start gap-4">
        <span class="ui-icon-tile ui-tone-info">
            <span class="material-symbols-outlined" aria-hidden="true">info</span>
        </span>
        <div class="space-y-1">
            <h2 class="ui-heading-md">Aturan Pemeriksaan</h2>
            <p class="ui-body-sm">Check-in dilakukan dalam periode sewa saat kamar Kosong. Check-out dapat dimulai pada atau setelah tanggal akhir sewa. Komparasi tersedia setelah Check-in dan Check-out final.</p>
        </div>
    </div>
</x-glass-card>
@endsection
