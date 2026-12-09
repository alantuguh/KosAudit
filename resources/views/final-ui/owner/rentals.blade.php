@extends('layouts.glass')

@section('title', 'Kontrak Sewa')

@section('content')
@php
    use App\Support\StatusLabel;

    $today = now('Asia/Jakarta')->toDateString();
    $fmt = fn ($d) => \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y');

    $rows = $rentals->map(function ($r) use ($today, $fmt) {
        $startReached = $r->start_date <= $today;
        $endReached = $r->end_date !== null && $r->end_date <= $today;

        // Status deposit ala tampilan lama; kontrak aktif = "Terisi".
        $statusDeposit = match (true) {
            $r->deposit_status !== null => StatusLabel::deposit($r->deposit_status),
            $r->status === 'checkout_done' => 'Menunggu Verifikasi',
            $r->status === 'active' => 'Terisi',
            default => StatusLabel::rental($r->status),
        };

        // Aksi utama sesuai tahap kontrak.
        // Aksi tahap kontrak (Detail selalu tampil terpisah).
        $actions = [];
        if (in_array($r->status, ['completed', 'cancelled'], true)) {
            // Riwayat: cukup detail (dan komparasi bila ada).
            if ($r->checkout_final_id && $r->checkin_id) {
                $actions[] = ['Komparasi', route('inspeksi.komparasi.show', ['rental' => $r->id]), 'secondary', 'compare'];
            }
        } elseif ($r->status === 'scheduled') {
            $actions[] = $startReached
                ? ['Mulai Check-in', route('inspeksi.checkin.create', ['rental' => $r->id]), 'primary', 'login']
                : ['Inspeksi', route('inspeksi.index'), 'secondary', 'assignment_turned_in'];
        } elseif ($r->checkout_final_id && $r->checkin_id) {
            $actions[] = ['Komparasi', route('inspeksi.komparasi.show', ['rental' => $r->id]), 'secondary', 'compare'];
            $actions[] = ['Audit Deposit', route('deposit.audit.show', ['rental' => $r->id]),
                in_array($r->deposit_status, [null, 'draft', 'disputed', 'approved'], true) ? 'primary' : 'secondary', 'account_balance_wallet'];
        } elseif ($r->checkin_id && $r->status === 'active' && $endReached) {
            $actions[] = [$r->checkout_id ? 'Lanjutkan Check-out' : 'Mulai Check-out', route('inspeksi.checkout.create', ['rental' => $r->id]), 'primary', 'logout'];
        } elseif ($r->checkin_id) {
            $actions[] = ['Bukti Check-in', route('inspeksi.evidence.show', ['inspection' => $r->checkin_id]), 'secondary', 'photo_library'];
        }

        $needsAction = ($r->status === 'scheduled' && $startReached)
            || ($r->status === 'active' && $endReached)
            || ($r->status === 'checkout_done' && in_array($r->deposit_status, [null, 'draft', 'disputed', 'approved'], true));

        return [
            'id' => $r->id,
            'kode' => $r->rental_code,
            'penghuni' => $r->tenant_name,
            'kamar' => $r->room_number,
            'tipe' => StatusLabel::roomType($r->room_type),
            'periode' => $fmt($r->start_date) . ' – ' . ($r->end_date ? $fmt($r->end_date) : 'Terbuka'),
            'deposit' => StatusLabel::rupiah($r->deposit_amount),
            'kontrak' => StatusLabel::rental($r->status),
            'status_deposit' => $statusDeposit,
            'actions' => $actions,
            'danger' => $r->deposit_status === 'disputed',
            'tags' => trim(($needsAction ? 'action ' : '') . 'st-' . $r->status),
        ];
    });

    $perluTindakan = $rows->filter(fn ($r) => str_contains($r['tags'], 'action'))->count();
    $terjadwal = $rows->filter(fn ($r) => str_contains($r['tags'], 'st-scheduled'))->count();
    $aktif = $rows->filter(fn ($r) => str_contains($r['tags'], 'st-active'))->count();

    $reopenModal = $errors->hasAny(['tenant_id', 'room_id', 'start_date', 'end_date', 'deposit_amount', 'notes']);
@endphp

<x-glass-page-header
    eyebrow="Kontrak & Deposit"
    title="Kontrak Sewa"
    description="Catat penghuni, kamar, tanggal masuk, dan nominal deposit sebelum inspeksi check-in dilakukan.">
    <x-slot:actions>
        <x-glass-button type="button" variant="primary" :block="false" data-modal-open="modal-tambah-sewa">
            <span class="material-symbols-outlined" aria-hidden="true">contract_edit</span>
            Buat Kontrak
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

<nav class="ui-filter-group" aria-label="Filter kontrak">
    <a href="{{ route('sewa.index', ['tab' => 'aktif']) }}" class="ui-chip" aria-pressed="{{ $tab === 'aktif' ? 'true' : 'false' }}" @if ($tab === 'aktif') aria-current="page" @endif>Aktif &amp; Terjadwal</a>
    <a href="{{ route('sewa.index', ['tab' => 'riwayat']) }}" class="ui-chip" aria-pressed="{{ $tab === 'riwayat' ? 'true' : 'false' }}" @if ($tab === 'riwayat') aria-current="page" @endif>Riwayat (Selesai / Dibatalkan)</a>
</nav>

@if ($search !== '')
<div class="flex flex-wrap items-center gap-2">
    <x-glass-badge tone="info" icon="filter_alt">Filter: “{{ $search }}”</x-glass-badge>
    <a href="{{ route('sewa.index', ['tab' => $tab]) }}" class="ui-link text-sm">Tampilkan semua</a>
</div>
@endif

@if ($rows->isEmpty())
<x-glass-empty-state icon="receipt_long" :title="$search !== '' ? 'Kontrak tidak ditemukan' : ($tab === 'riwayat' ? 'Belum ada riwayat kontrak' : 'Belum ada kontrak aktif atau terjadwal')">
    {{ $tab === 'riwayat'
        ? 'Kontrak yang selesai atau dibatalkan akan tampil di sini.'
        : 'Buat kontrak untuk menghubungkan penghuni dengan kamar. Setelah itu lakukan inspeksi check-in pada tanggal mulai sewa.' }}

    <x-slot:actions>
        <x-glass-button type="button" variant="primary" :block="false" data-modal-open="modal-tambah-sewa">
            <span class="material-symbols-outlined" aria-hidden="true">add</span>
            Buat Kontrak Pertama
        </x-glass-button>
    </x-slot:actions>
</x-glass-empty-state>
@else
<x-glass-table
    id="sewa-table"
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25, 50]"
    search-placeholder="Cari kode, penghuni, atau kamar..."
    info-label="kontrak"
    :filters="$tab === 'riwayat'
        ? ['all' => 'Semua (' . $rows->count() . ')', 'st-completed' => 'Selesai', 'st-cancelled' => 'Dibatalkan']
        : [
            'all' => 'Semua (' . $rows->count() . ')',
            'action' => 'Perlu Tindakan (' . $perluTindakan . ')',
            'st-active' => 'Aktif (' . $aktif . ')',
            'st-scheduled' => 'Terjadwal (' . $terjadwal . ')',
        ]">
    <x-slot:head>
        <tr>
            <th scope="col">Kode Sewa</th>
            <th scope="col">Penghuni</th>
            <th scope="col">Kamar</th>
            <th scope="col">Periode</th>
            <th scope="col" class="ui-cell-num">Deposit</th>
            <th scope="col">Status Deposit</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>

    @foreach ($rows as $s)
    <tr data-tags="{{ $s['tags'] }}" @if ($s['danger']) data-tone="danger" @endif>
        <td class="ui-num font-semibold">
            <span class="ui-code" title="{{ $s['kode'] }}">{{ $s['kode'] }}</span>
        </td>
        <td data-label="Penghuni">
            <div class="flex items-center gap-3">
                <x-glass-avatar :name="$s['penghuni']" />
                <span class="font-semibold">{{ $s['penghuni'] }}</span>
            </div>
        </td>
        <td data-label="Kamar">
            <a href="{{ route('kamar.show', $s['kamar']) }}" class="ui-link font-semibold">Kamar {{ $s['kamar'] }}</a>
            <span class="ui-caption block">{{ $s['tipe'] }}</span>
        </td>
        <td data-label="Periode" class="ui-num whitespace-nowrap">{{ $s['periode'] }}</td>
        <td data-label="Deposit" class="ui-cell-num font-semibold">{{ $s['deposit'] }}</td>
        <td data-label="Status">
            <x-glass-badge :status="$s['status_deposit']" />
            <span class="ui-caption mt-1 block">Kontrak: {{ $s['kontrak'] }}</span>
        </td>
        <td class="ui-cell-end">
            {{-- Detail + satu tombol langkah berikutnya. Edit & Batal ada di halaman Detail Kontrak. --}}
            @php
                $primary = collect($s['actions'])->firstWhere(2, 'primary') ?? collect($s['actions'])->last();
            @endphp
            <div class="ui-row-actions">
                <a href="{{ route('sewa.show', ['rental' => $s['id']]) }}" class="ui-tool-btn" aria-label="Detail kontrak {{ $s['kode'] }}">
                    <span class="material-symbols-outlined" aria-hidden="true">visibility</span>Detail
                </a>
                @if ($primary)
                <a href="{{ $primary[1] }}" @class(['ui-tool-btn', 'ui-tool-btn-primary' => $primary[2] === 'primary'])>
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $primary[3] }}</span>{{ $primary[0] }}
                </a>
                @endif
            </div>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif

{{-- Modal: buat kontrak --}}
<x-glass-modal
    id="modal-tambah-sewa"
    title="Buat Kontrak Sewa"
    description="Kontrak berstatus Terjadwal. Lanjutkan dengan inspeksi check-in pada tanggal mulai sewa."
    :open="$reopenModal">
    <form method="POST" action="{{ route('sewa.store') }}" class="ui-modal-form" data-submit-once>
        @csrf

        <div class="ui-form-grid">
            <x-glass-select
                label="Penghuni"
                id="tenant_id"
                name="tenant_id"
                placeholder="Pilih penghuni"
                required
                :options="$tenants->pluck('name', 'id')->all()"
                :value="old('tenant_id')" />

            <x-glass-select
                label="Kamar (hanya kamar Kosong)"
                id="room_id"
                name="room_id"
                :placeholder="$rooms->isEmpty() ? 'Tidak ada kamar Kosong' : 'Pilih kamar'"
                required
                :options="$rooms->mapWithKeys(fn ($room) => [$room->id => 'Kamar ' . $room->room_number . ' • ' . StatusLabel::roomType($room->type) . ' • ' . StatusLabel::rupiah($room->monthly_price)])->all()"
                :value="old('room_id')" />

            <x-glass-input label="Tanggal Mulai Sewa" id="start_date" name="start_date" type="date" :value="old('start_date')" required />

            <div class="ui-field">
                <x-glass-input label="Tanggal Selesai Sewa" id="end_date" name="end_date" type="date" :value="old('end_date')" />
                <p class="ui-hint">Opsional. Check-out dapat dilakukan mulai tanggal ini.</p>
            </div>

            <div class="ui-field">
                <x-glass-input label="Nominal Deposit (Rp)" id="deposit_amount" name="deposit_amount" type="number" :value="old('deposit_amount', 500000)" required min="0" step="1" inputmode="numeric" />
                <p class="ui-hint">Angka saja, tanpa titik.</p>
            </div>

            <x-glass-input label="Catatan" id="notes" name="notes" :value="old('notes')" maxlength="1000" placeholder="Opsional" />
        </div>

        <details class="ui-disclosure ui-inset">
            <summary><span class="material-symbols-outlined text-[18px]" aria-hidden="true">gavel</span>Kebijakan deposit &amp; kerusakan yang akan disalin ke kontrak</summary>
            <p class="ui-policy">{{ app(\App\Services\AppSettings::class)->contractPolicy() }}</p>
            <p class="ui-caption mt-2">Penghuni wajib menyetujui kebijakan ini dari portalnya. <a href="{{ route('pengaturan.edit') }}" class="ui-link">Ubah kebijakan</a></p>
        </details>

        <p class="ui-caption">Benturan jadwal dan kelayakan kamar diperiksa otomatis oleh sistem.</p>

        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                Simpan Kontrak
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>
@endsection
