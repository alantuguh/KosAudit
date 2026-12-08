@extends('layouts.glass')

@section('title', 'Deposit Saya')

@section('content')
@php
    use App\Support\StatusLabel;
    use App\Support\TenantPortal as TP;

    $user = auth()->user();
    $rekening = $user->maskedBankAccount();
    $menunggu = collect($cases->items())->where('status', 'awaiting_tenant')->count();
@endphp

<x-glass-page-header
    eyebrow="Portal Penghuni • Deposit"
    title="Deposit Saya"
    description="Lihat hasil verifikasi pengelola, berikan persetujuan atau keberatan, dan atur rekening pengembalian." />

@if ($menunggu > 0)
<x-glass-alert type="warning" title="Perlu tindakan Anda">
    {{ $menunggu }} rincian deposit menunggu persetujuan Anda.
</x-glass-alert>
@endif

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <div class="min-w-0 xl:col-span-2">
        @if ($cases->isEmpty())
        <x-glass-empty-state icon="account_balance_wallet" title="Belum ada rincian pengembalian">
            Setelah check-out final dan pengelola memverifikasi temuan, rincian pengembalian deposit akan tampil di sini. Tidak ada pemotongan atau transfer otomatis.
        </x-glass-empty-state>
        @else
        <x-glass-table
            id="deposit-saya-table"
            title="Rincian Pengembalian"
            :searchable="false"
            :per-page="10"
            :per-page-options="[10]"
            info-label="rincian">
            <x-slot:head>
                <tr>
                    <th scope="col">Kontrak</th>
                    <th scope="col" class="ui-cell-num">Potongan</th>
                    <th scope="col" class="ui-cell-num">Kembali</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
                </tr>
            </x-slot:head>

            @foreach ($cases as $case)
            <tr>
                <td>
                    <p class="font-semibold"><span class="ui-code" title="{{ $case->rental_code }}">{{ $case->rental_code }}</span></p>
                    <p class="ui-caption">Revisi {{ $case->revision_no }} • {{ TP::date($case->updated_at, 'd M Y') }}</p>
                </td>
                <td class="ui-cell-num ui-text-danger">&minus; {{ StatusLabel::rupiah($case->deduction_total) }}</td>
                <td class="ui-cell-num font-semibold">{{ StatusLabel::rupiah($case->status === 'paid' ? $case->paid_amount : $case->refund_amount) }}</td>
                <td><x-glass-badge :status="StatusLabel::depositForTenant($case->status)" /></td>
                <td class="ui-cell-end">
                    <x-glass-button :href="route('deposit.tenant.show', ['case' => $case->id])" :variant="$case->status === 'awaiting_tenant' ? 'primary' : 'secondary'" size="sm" :block="false">
                        {{ $case->status === 'awaiting_tenant' ? 'Tinjau & Setujui' : 'Lihat Rincian' }}
                    </x-glass-button>
                </td>
            </tr>
            @endforeach
        </x-glass-table>
        @if ($cases->hasPages())
        <div>{{ $cases->links() }}</div>
        @endif
        @endif
    </div>

    <x-glass-card level="subtle" id="rekening" class="space-y-4 p-6">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-[22px]" aria-hidden="true">account_balance</span>
            <h2 class="ui-heading-md">Rekening Pengembalian</h2>
        </div>

        <div class="ui-highlight space-y-1">
            <p class="ui-eyebrow">Rekening tujuan</p>
            <p class="text-lg font-bold ui-num">{{ $rekening ?? 'Belum dicatat' }}</p>
            @if ($user->bank_account_holder)
            <p class="ui-caption">a.n. {{ $user->bank_account_holder }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('portal.bank.update') }}" class="ui-modal-form" data-submit-once>
            @csrf
            <x-glass-input label="Nama Bank" id="bank_name" name="bank_name" :value="old('bank_name', $user->bank_name)" required maxlength="50" placeholder="BCA / BRI / Mandiri" list="bank-list" />
            <x-glass-input label="Nomor Rekening" id="bank_account_number" name="bank_account_number" :value="old('bank_account_number', $user->bank_account_number)" required inputmode="numeric" maxlength="30" />
            <x-glass-input label="Atas Nama" id="bank_account_holder" name="bank_account_holder" :value="old('bank_account_holder', $user->bank_account_holder ?? $user->name)" maxlength="100" />
            <x-glass-button type="submit" variant="primary">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                {{ $rekening ? 'Perbarui Rekening' : 'Simpan Rekening' }}
            </x-glass-button>
        </form>
        <p class="ui-caption">Rekening hanya terlihat oleh Anda dan pengelola kontrak Anda.</p>
    </x-glass-card>
</div>

@include('partials.bank-datalist')
@endsection
