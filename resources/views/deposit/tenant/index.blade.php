@extends('layouts.glass')
@section('title', 'Deposit Saya')
@section('content')
@php $rupiah=fn($n)=>'Rp'.number_format((int)$n,0,',','.'); @endphp
<x-glass-page-header eyebrow="Portal Penghuni • Deposit" title="Rincian Pengembalian Deposit" description="Lihat hasil verifikasi Owner dan berikan konfirmasi atau keberatan." />
<x-glass-card level="subtle" class="p-6 space-y-4 mt-5">
    @forelse($cases as $case)
        <div class="ui-inset p-4 flex flex-wrap justify-between items-center gap-3">
            <div>
                <p class="font-semibold">{{ $case->rental_code }}</p>
                <p class="ui-caption">Revisi {{ $case->revision_no }} · {{ $case->status }} · Pengembalian {{ $rupiah($case->refund_amount) }}</p>
            </div>
            <x-glass-button :href="route('deposit.tenant.show', ['case'=>$case->id])" variant="primary" :block="false">Lihat Rincian</x-glass-button>
        </div>
    @empty
        <p class="ui-caption">Belum ada rincian pengembalian deposit. Setelah Check-out final dan Owner memverifikasi temuan, rincian akan diterbitkan di sini. Tidak ada pemotongan atau transfer otomatis.</p>
    @endforelse
    {{ $cases->links() }}
</x-glass-card>
@endsection
