@extends('layouts.glass')
@section('title', 'Audit Deposit')
@section('content')
<x-glass-page-header eyebrow="Tahap 11A–D • Deposit" title="Audit Deposit" description="Verifikasi temuan setelah Check-out final; potongan tidak dihitung otomatis." />
<x-glass-card level="subtle" class="p-6 space-y-4 mt-5">
    <h2 class="ui-heading-md">Kontrak Siap Audit</h2>
    @forelse($rentals as $rental)
        <div class="ui-inset p-4 flex flex-wrap justify-between items-center gap-3">
            <div class="space-y-1">
                <p class="font-semibold">Kamar {{ $rental->room_number }} · {{ $rental->tenant_name }}</p>
                <p class="ui-caption ui-num">{{ $rental->rental_code }}</p>
                <p class="ui-caption">Deposit awal Rp{{ number_format((int) $rental->deposit_amount, 0, ',', '.') }} · Audit: {{ $rental->case_status ?? 'Belum dibuat' }}</p>
            </div>
            <x-glass-button :href="route('deposit.audit.show', ['rental' => $rental->id])" variant="primary" :block="false">Buka Audit</x-glass-button>
        </div>
    @empty
        <div class="ui-inset p-4"><p class="ui-caption">Belum ada kontrak dengan dua pemeriksaan final dan status Check-out selesai.</p></div>
    @endforelse
    {{ $rentals->links() }}
</x-glass-card>
@endsection
