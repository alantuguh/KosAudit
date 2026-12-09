@extends('layouts.glass-mobile')

@section('title', 'Deposit Saya')

@section('content')
@php
    use App\Support\ItemIcon;
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;

    $stage = TP::stage($deposit);
    $rekening = $tenant->maskedBankAccount();
@endphp

<x-glass-page-header
    eyebrow="Deposit & Keberatan"
    title="Pengembalian Deposit"
    :description="$rental ? 'Kamar ' . $rental->room_number . ' • ' . $rental->rental_code : 'Belum ada kontrak yang terhubung dengan akun ini.'" />

@if (! $rental)
<x-glass-empty-state icon="account_balance_wallet" title="Belum ada kontrak">Hubungi pemilik kos apabila Anda sudah terdaftar.</x-glass-empty-state>
@else
<x-glass-card level="subtle" class="p-5">
    <div>
        <ol class="ui-steps" aria-label="Tahap pengembalian deposit">
            @foreach (TP::STEPS as $i => $label)
            <li class="ui-step" data-state="{{ $i < $stage ? 'done' : ($i === $stage ? 'current' : 'todo') }}">
                <span class="ui-step-dot"><span class="material-symbols-outlined" aria-hidden="true">{{ $i < $stage ? 'check' : TP::STEP_ICONS[$i] }}</span></span>
                {{ $label }}
            </li>
            @endforeach
        </ol>
    </div>
</x-glass-card>

<x-glass-card level="subtle" class="space-y-4 p-5">
    <div>
        <p class="ui-eyebrow">{{ $deposit ? ($deposit->status === 'paid' ? 'Dana Dikembalikan' : 'Estimasi Pengembalian Bersih') : 'Deposit Awal' }}</p>
        <p class="ui-amount">{{ StatusLabel::rupiah($deposit ? ($deposit->status === 'paid' ? $deposit->paid_amount : $deposit->refund_amount) : $rental->deposit_amount) }}</p>
    </div>
    <div>
        <dl class="ui-dl">
            <div><dt>Deposit awal</dt><dd class="ui-num">{{ StatusLabel::rupiah($deposit->deposit_amount ?? $rental->deposit_amount) }}</dd></div>
            @if ($deposit)
            <div><dt>Total potongan</dt><dd class="ui-num ui-text-danger">&minus; {{ StatusLabel::rupiah($deposit->deduction_total) }}</dd></div>
            <div><dt>Status</dt><dd><x-glass-badge :status="StatusLabel::depositDetailed($deposit, true)" /></dd></div>
            <div><dt>Pembayaran</dt><dd>{{ $deposit->status === 'paid' ? ($deposit->tenant_received_at ? 'Dana diterima' : 'Sudah ditransfer') : 'Belum ditransfer' }}</dd></div>
            @endif
        </dl>
    </div>
    @if ($deposit)
    @include('deposit.partials.deadline', ['case' => $deposit])
    @endif
    @unless ($deposit)
    <div class="ui-callout ui-tone-info">
        <span class="material-symbols-outlined" aria-hidden="true">info</span>
        <p>Rincian dikirim pengelola setelah check-out final dan verifikasi. Tidak ada hitung mundur atau pengembalian otomatis.</p>
    </div>
    @endunless
</x-glass-card>

@if ($deposit)
<x-glass-card level="subtle" class="space-y-4 p-5">
    <div class="flex items-center justify-between gap-3">
        <h2 class="ui-heading-md">Rincian Perbaikan</h2>
        <x-glass-badge tone="neutral">Revisi {{ $deposit->revision_no }}</x-glass-badge>
    </div>

    <ul class="flex flex-col gap-2">
        @forelse ($depositItems as $line)
        <li class="ui-inset space-y-2">
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 text-sm font-semibold">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">{{ ItemIcon::for($line['item']) }}</span>
                    {{ $line['item'] }}
                </span>
                @if ($line['decision'] === 'charged')
                <span class="ui-num ui-text-danger text-sm font-semibold">{{ StatusLabel::rupiah($line['amount']) }}</span>
                @else
                <x-glass-badge :tone="$line['decision'] === 'wear' ? 'info' : 'success'">{{ StatusLabel::decision($line['decision']) }}</x-glass-badge>
                @endif
            </div>
            <p class="ui-caption">{{ StatusLabel::condition($line['initial_condition']) }} → {{ StatusLabel::condition($line['final_condition']) }}</p>
            @if (! empty($line['reason']))
            <p class="ui-body-sm">{{ $line['reason'] }}</p>
            @endif
        </li>
        @empty
        <li class="ui-inset"><p class="ui-body-sm">Tidak ada potongan. Deposit kembali utuh.</p></li>
        @endforelse
    </ul>
</x-glass-card>
@endif

<x-glass-card level="subtle" class="space-y-3 p-5">
    <div class="flex items-center justify-between gap-3">
        <p class="ui-eyebrow">Rekening Tujuan</p>
        <a href="{{ route('deposit.tenant.index') }}#rekening" class="ui-link text-sm">{{ $rekening ? 'Ubah' : 'Lengkapi' }}</a>
    </div>
    <div class="flex items-center gap-3">
        <span class="ui-icon-tile ui-tone-brand"><span class="material-symbols-outlined" aria-hidden="true">account_balance</span></span>
        <div>
            <p class="font-semibold ui-num">{{ $rekening ?? 'Belum dicatat' }}</p>
            <p class="ui-caption">{{ $tenant->bank_account_holder ? 'a.n. ' . $tenant->bank_account_holder : 'Dipakai saat pengelola mentransfer deposit.' }}</p>
        </div>
    </div>
</x-glass-card>

@if ($deposit?->status === 'awaiting_tenant')
<x-glass-card level="subtle" class="ui-action-bar">
    <form method="POST" action="{{ route('deposit.tenant.approve', ['case' => $deposit->id]) }}" class="flex w-full flex-col gap-2" data-submit-once
        onsubmit="return confirm('Setujui nominal pengembalian {{ StatusLabel::rupiah($deposit->refund_amount) }}? Persetujuan tidak dapat dibatalkan.');">
        @csrf
        <input type="hidden" name="confirm" value="1">
        <x-glass-button type="submit" variant="primary">
            <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
            Setujui Rincian • Kembali {{ StatusLabel::rupiah($deposit->refund_amount) }}
        </x-glass-button>
        <x-glass-button :href="route('deposit.tenant.show', ['case' => $deposit->id]) . '#keberatan'" variant="secondary">
            Ajukan Keberatan
        </x-glass-button>
    </form>
</x-glass-card>
@elseif ($deposit)
@if ($deposit->status === 'paid' && ! $deposit->tenant_received_at)
<x-glass-card level="subtle" class="space-y-3 p-5">
    <p class="ui-body-sm">Pengelola sudah mentransfer deposit. Periksa bukti transfer, lalu konfirmasi bila dana sudah masuk ke rekening Anda.</p>
    @if ($deposit->transfer_proof_path)
    <x-glass-button :href="route('deposit.transfer.proof', ['case' => $deposit->id])" variant="secondary" target="_blank">
        <span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>
        Lihat Bukti Transfer
    </x-glass-button>
    @endif
    <form method="POST" action="{{ route('deposit.tenant.received', ['case' => $deposit->id]) }}" data-submit-once>
        @csrf
        <x-glass-button type="submit" variant="primary">
            <span class="material-symbols-outlined" aria-hidden="true">verified</span>
            Dana Sudah Saya Terima
        </x-glass-button>
    </form>
</x-glass-card>
@endif
<x-glass-button :href="route('deposit.tenant.show', ['case' => $deposit->id])" variant="secondary">
    <span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>
    Buka Rincian Lengkap
</x-glass-button>
@endif
@endif
@endsection
