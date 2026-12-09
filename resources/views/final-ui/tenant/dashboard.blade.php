@extends('layouts.glass')

@section('title', 'Portal Penghuni')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;
    use App\Support\WhatsApp;

    $firstName = \Illuminate\Support\Str::of($tenant->name)->explode(' ')->first();
    $stage = TP::stage($deposit);
    $rekening = $tenant->maskedBankAccount();
    $latestItems = TP::latestItems($items, $checkIn, $checkOut);
    $findings = $latestItems->filter(fn ($i) => $i->condition && $i->condition !== 'baik');
    $latestInspectionId = ($checkOut ?? $checkIn)?->id;
    $latestPhotos = $photos->where('inspection_id', $latestInspectionId)->take(3);
    $wa = $manager ? WhatsApp::link($manager->phone, 'Halo, saya penghuni Kamar ' . ($rental->room_number ?? '') . '.') : null;
@endphp

<x-glass-page-header
    :eyebrow="TP::eyebrow($rental, $deposit)"
    :title="'Halo, ' . $firstName"
    :description="TP::intro($rental, $deposit)" />

@if (! $rental)
<x-glass-empty-state icon="home_work" title="Belum Ada Kontrak Sewa">
    Belum ada kontrak yang terhubung dengan akun Anda. Hubungi pemilik kos apabila Anda sudah terdaftar.
</x-glass-empty-state>
@else
@if (! $rental->policy_accepted_at && in_array($rental->status, ['draft', 'scheduled', 'active'], true))
<x-glass-card level="premium" id="kebijakan" class="space-y-4 p-6">
    <div class="flex items-start gap-4">
        <span class="ui-icon-tile ui-tone-warning"><span class="material-symbols-outlined" aria-hidden="true">gavel</span></span>
        <div class="space-y-1">
            <h2 class="ui-heading-md">Setujui Kebijakan Deposit &amp; Kerusakan</h2>
            <p class="ui-body-sm">Kebijakan ini disepakati sebelum masa sewa agar penilaian kerusakan, keausan wajar, dan batas waktu respons deposit jelas sejak awal.</p>
        </div>
    </div>
    <p class="ui-policy ui-inset">{{ $rental->policy_snapshot ?: app(\App\Services\AppSettings::class)->contractPolicy() }}</p>
    <form method="POST" action="{{ route('portal.policy.accept', ['rental' => $rental->id]) }}" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between" data-submit-once>
        @csrf
        <x-glass-checkbox name="agree" value="1" required label="Saya sudah membaca dan menyetujui kebijakan deposit & kerusakan kontrak ini." />
        <x-glass-button type="submit" variant="primary" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">verified</span>
            Saya Setuju
        </x-glass-button>
    </form>
    @error('agree')<p class="ui-caption ui-text-danger">{{ $message }}</p>@enderror
</x-glass-card>
@endif
<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">

    {{-- Kolom kiri --}}
    <div class="flex min-w-0 flex-col gap-6 xl:col-span-7">

        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[22px]" aria-hidden="true">meeting_room</span>
                    <h2 class="ui-heading-md">Informasi Sewa</h2>
                </div>
                <x-glass-badge :status="match ($rental->status) { 'checkout_done' => 'Check-out', 'active' => 'Aktif', default => StatusLabel::rental($rental->status) }" />
            </div>

            <dl class="ui-dl">
                <div><dt>Kamar</dt><dd>Kamar {{ $rental->room_number }} • {{ TP::floor($rental->room_number) }} • {{ StatusLabel::roomType($rental->room_type) }}</dd></div>
                <div><dt>Kode kontrak</dt><dd class="ui-num">{{ $rental->rental_code }}</dd></div>
                <div><dt>Durasi sewa</dt><dd>{{ TP::duration($rental) }}</dd></div>
                <div><dt>Tanggal masuk</dt><dd class="ui-num">{{ TP::date($rental->start_date) }}</dd></div>
                <div><dt>Tanggal keluar</dt><dd class="ui-num">{{ TP::date($rental->end_date) }}</dd></div>
                <div>
                    <dt>Deposit</dt>
                    <dd class="flex items-center gap-2"><span class="ui-num">{{ StatusLabel::rupiah($rental->deposit_amount) }}</span><x-glass-badge tone="success" icon="check_circle">Tercatat</x-glass-badge></dd>
                </div>
                <div>
                    <dt>Kebijakan deposit</dt>
                    <dd>@if ($rental->policy_accepted_at)<x-glass-badge tone="success" icon="verified">Disetujui {{ TP::date($rental->policy_accepted_at) }}</x-glass-badge>@elseif (in_array($rental->status, ['draft', 'scheduled', 'active'], true))<a href="#kebijakan" class="ui-link">Belum disetujui</a>@else<span class="ui-caption">Tidak tercatat (kontrak sebelum fitur kebijakan)</span>@endif</dd>
                </div>
            </dl>
        </x-glass-card>

        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[22px]" aria-hidden="true">fact_check</span>
                    <h2 class="ui-heading-md">Hasil Inspeksi</h2>
                </div>
                @if ($checkIn || $checkOut)
                <x-glass-button :href="route('mobile.kondisi')" variant="secondary" size="sm" :block="false">
                    Lihat komparasi foto
                    <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                </x-glass-button>
                @endif
            </div>

            @if (! $checkIn && ! $checkOut)
            <div class="ui-inset flex items-center gap-3">
                <span class="material-symbols-outlined ui-text-muted" aria-hidden="true">pending</span>
                <p class="ui-body-sm">Belum ada inspeksi final. Hasil check-in tampil setelah serah terima kunci.</p>
            </div>
            @else
            <div class="grid grid-cols-3 gap-3">
                @foreach ($latestPhotos as $photo)
                <a href="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" target="_blank" rel="noopener noreferrer" class="ui-photo-real">
                    <img src="{{ route('portal.inspection.photo', ['photo' => $photo->id]) }}" alt="Foto {{ $photo->item_name_snapshot }}" loading="lazy">
                    <x-glass-badge tone="neutral" class="ui-photo-tag">{{ $photo->item_name_snapshot }}</x-glass-badge>
                </a>
                @endforeach
                @for ($i = $latestPhotos->count(); $i < 3; $i++)
                <div class="ui-photo">
                    <span class="material-symbols-outlined" aria-hidden="true">image</span>
                </div>
                @endfor
            </div>

            <div class="flex flex-col gap-2">
                @forelse ($findings->take(4) as $item)
                <div class="ui-inset flex items-center gap-3">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ ItemIcon::for($item->item_name_snapshot) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">{{ $item->item_name_snapshot }}</p>
                        <p class="ui-caption">{{ $item->notes ?: 'Tidak ada catatan.' }}</p>
                    </div>
                    <x-glass-badge :status="StatusLabel::condition($item->condition)" />
                </div>
                @empty
                <div class="ui-inset flex items-center gap-3">
                    <span class="material-symbols-outlined" aria-hidden="true">verified</span>
                    <p class="ui-body-sm">Semua {{ $latestItems->count() }} item dalam kondisi baik pada inspeksi {{ $checkOut ? 'check-out' : 'check-in' }}.</p>
                </div>
                @endforelse
            </div>

            <p class="ui-caption">
                Check-in {{ $checkIn ? 'final ' . TP::date($checkIn->completed_at, 'd M Y H:i') : 'belum final' }}
                • Check-out {{ $checkOut ? 'final ' . TP::date($checkOut->completed_at, 'd M Y H:i') : 'belum final' }}
            </p>
            @endif
        </x-glass-card>

        @if ($allRentals->count() > 1)
        <x-glass-card level="subtle" class="space-y-3 p-6" aria-label="Riwayat kontrak sewa">
            <h2 class="ui-heading-md">Riwayat Kontrak Sewa</h2>
            @foreach ($allRentals as $past)
            <div class="ui-inset flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold">Kamar {{ $past->room_number }}</p>
                    <p class="ui-caption ui-num">{{ $past->rental_code }} • {{ TP::date($past->start_date, 'd M Y') }}</p>
                </div>
                <x-glass-badge :status="StatusLabel::rental($past->status)" />
            </div>
            @endforeach
        </x-glass-card>
        @endif
    </div>

    {{-- Kolom kanan --}}
    <div class="flex flex-col gap-6 xl:col-span-5">

        <x-glass-card level="subtle" class="space-y-5 p-6">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">account_balance_wallet</span>
                <h2 class="ui-heading-md">Pengembalian Deposit</h2>
            </div>

            <div>
                <ol class="ui-steps" aria-label="Tahap pengembalian deposit">
                    @foreach (TP::STEPS as $i => $label)
                    @php $state = $i < $stage ? 'done' : ($i === $stage ? 'current' : 'todo'); @endphp
                    <li class="ui-step" data-state="{{ $state }}">
                        <span class="ui-step-dot">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $i < $stage ? 'check' : TP::STEP_ICONS[$i] }}</span>
                        </span>
                        {{ $label }}
                    </li>
                    @endforeach
                </ol>
            </div>

            <div>
                <dl class="ui-dl">
                    <div><dt>Deposit awal</dt><dd class="ui-num">{{ StatusLabel::rupiah($deposit->deposit_amount ?? $rental->deposit_amount) }}</dd></div>
                    @forelse ($depositItems->where('decision', 'charged') as $line)
                    <div><dt>{{ $line['item'] }}</dt><dd class="ui-num">&minus; {{ StatusLabel::rupiah($line['amount']) }}</dd></div>
                    @empty
                    @if ($deposit)
                    <div><dt>Potongan</dt><dd class="ui-num">Rp 0</dd></div>
                    @endif
                    @endforelse
                    @foreach ($depositItems->whereIn('decision', ['waived', 'wear']) as $line)
                    <div><dt>{{ $line['item'] }} ({{ $line['decision'] === 'wear' ? 'keausan wajar' : 'tanpa potongan' }})</dt><dd class="ui-num">Rp 0</dd></div>
                    @endforeach
                    @if ($deposit)
                    <div><dt>Status</dt><dd><x-glass-badge :status="StatusLabel::depositDetailed($deposit, true)" /></dd></div>
                    @endif
                </dl>
            </div>

            @if ($deposit)
            @include('deposit.partials.deadline', ['case' => $deposit])
            @endif

            <div class="ui-highlight space-y-1">
                <p class="ui-eyebrow">{{ $deposit ? 'Nominal Bersih Kembali' : 'Deposit Tercatat' }}</p>
                <p class="ui-amount">{{ StatusLabel::rupiah($deposit ? ($deposit->status === 'paid' ? $deposit->paid_amount : $deposit->refund_amount) : $rental->deposit_amount) }}</p>
                <p class="ui-caption">
                    @if (! $deposit)
                    Rincian pengembalian dikirim pengelola setelah check-out final dan verifikasi.
                    @elseif ($deposit->status === 'paid')
                    Ditransfer {{ TP::date($deposit->transferred_on) }}{{ $rekening ? ' ke ' . $rekening : '' }}.
                    @else
                    Ke rekening {{ $rekening ?? '(belum dicatat)' }} setelah Anda menyetujui.
                    @endif
                </p>
            </div>

            @if (! $rekening)
            <x-glass-button :href="route('deposit.tenant.index') . '#rekening'" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">add_card</span>
                Lengkapi Rekening Pengembalian
            </x-glass-button>
            @endif
        </x-glass-card>

        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Konfirmasi &amp; Persetujuan</h2>
                <p class="ui-body-sm">
                    {{ match ($deposit?->status) {
                        'awaiting_tenant' => 'Apakah Anda menyetujui rincian kondisi kamar dan potongan deposit di atas?',
                        'disputed' => 'Keberatan Anda sudah terkirim dan sedang ditinjau pengelola.',
                        'approved' => ($deposit->approval_source === 'timeout' ? 'Rincian disetujui otomatis karena batas waktu terlewati.' : 'Anda telah menyetujui rincian.') . ' Dana belum ditransfer; pengelola akan mengunggah bukti transfer.',
                        'paid' => $deposit->tenant_received_at ? 'Proses pengembalian deposit telah selesai dan dana sudah Anda terima.' : 'Pengelola sudah mentransfer. Periksa bukti transfer lalu konfirmasi penerimaan dana.',
                        default => 'Tombol persetujuan aktif setelah pengelola mengirim rincian deposit.',
                    } }}
                </p>
            </div>

            @if ($deposit?->status === 'awaiting_tenant')
            <form method="POST" action="{{ route('deposit.tenant.approve', ['case' => $deposit->id]) }}" data-submit-once
                onsubmit="return confirm('Setujui rincian dan nominal pengembalian {{ StatusLabel::rupiah($deposit->refund_amount) }}? Persetujuan tidak dapat dibatalkan.');">
                @csrf
                <input type="hidden" name="confirm" value="1">
                <x-glass-button type="submit" variant="primary">
                    <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                    Setujui Rincian • Kembali {{ StatusLabel::rupiah($deposit->refund_amount) }}
                </x-glass-button>
            </form>
            <x-glass-button :href="route('deposit.tenant.show', ['case' => $deposit->id]) . '#keberatan'" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">gavel</span>
                Ajukan Keberatan
            </x-glass-button>
            @elseif ($deposit)
            <x-glass-button :href="route('deposit.tenant.show', ['case' => $deposit->id])" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>
                Buka Rincian Deposit
            </x-glass-button>
            @endif
        </x-glass-card>

        <x-glass-card level="subtle" class="space-y-3 p-6">
            <h2 class="ui-heading-md">Dokumen &amp; Layanan</h2>
            @if ($checkIn)
            <a href="{{ route('portal.bast') }}" target="_blank" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">description</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">BAST Check-in Awal</span>
                    <span class="ui-caption block">Ditandatangani {{ TP::date($checkIn->completed_at) }}</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">download</span>
            </a>
            @endif
            <a href="{{ route('help') }}#hak-penghuni" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-info"><span class="material-symbols-outlined" aria-hidden="true">menu_book</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">Pedoman Hak Penghuni</span>
                    <span class="ui-caption block">Standar penalti wajar &amp; batas keausan normal</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            </a>
            @if ($manager)
            <a href="{{ $wa ?? 'mailto:' . $manager->email }}" target="_blank" rel="noopener noreferrer" class="ui-inset ui-search-hit">
                <span class="ui-icon-tile ui-icon-tile-sm ui-tone-success"><span class="material-symbols-outlined" aria-hidden="true">chat</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ $manager->name }} (Pengelola Kos)</span>
                    <span class="ui-caption block">{{ $wa ? 'Bantuan langsung via WhatsApp' : 'Hubungi via email' }}</span>
                </span>
                <span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>
            </a>
            @endif
        </x-glass-card>
    </div>
</div>
@endif
@endsection
