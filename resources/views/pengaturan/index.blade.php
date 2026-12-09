@extends('layouts.glass')

@section('title', 'Pengaturan Kebijakan')

@section('content')
<x-glass-page-header
    eyebrow="Sistem"
    title="Pengaturan Kebijakan Deposit"
    description="Atur batas waktu respons Penghuni, pengingat, kebijakan deposit, dan aturan keausan wajar. Kebijakan disalin ke setiap kontrak baru dan disetujui Penghuni sebelum masa sewa." />

<form method="POST" action="{{ route('pengaturan.update') }}" class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3" data-submit-once>
    @csrf
    @method('PUT')

    <div class="flex flex-col gap-6 xl:col-span-2">
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Kebijakan Deposit</h2>
                <p class="ui-caption">Ditampilkan saat membuat kontrak, di portal Penghuni, dan pada laporan audit PDF.</p>
            </div>
            <x-glass-textarea label="Isi kebijakan deposit" id="deposit_policy" name="deposit_policy" rows="8" maxlength="5000" required
                :value="old('deposit_policy', $settings->depositPolicy())" />
        </x-glass-card>

        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Aturan Penilaian Kerusakan Wajar</h2>
                <p class="ui-caption">Dipakai saat memutuskan temuan audit. Temuan berlabel “Keausan wajar” selalu bernilai Rp0.</p>
            </div>
            <x-glass-textarea label="Aturan keausan wajar" id="wear_policy" name="wear_policy" rows="6" maxlength="3000" required
                :value="old('wear_policy', $settings->wearPolicy())" />
        </x-glass-card>
    </div>

    <div class="ui-sticky flex flex-col gap-6">
        <x-glass-card level="subtle" class="space-y-4 p-6">
            <div class="space-y-1">
                <h2 class="ui-heading-md">Batas Waktu Respons Penghuni</h2>
                <p class="ui-caption">Dihitung sejak rincian deposit diterbitkan atau direvisi.</p>
            </div>
            <x-glass-input label="Batas waktu respons (hari)" id="tenant_response_days" name="tenant_response_days" type="number" min="1" max="30" required
                :value="old('tenant_response_days', $settings->responseDays())" />
            <x-glass-input label="Kirim pengingat sebelum batas (jam)" id="reminder_hours_before" name="reminder_hours_before" type="number" min="1" max="240" required
                :value="old('reminder_hours_before', $settings->reminderHours())" />
            <input type="hidden" name="auto_approve_on_timeout" value="0">
            <x-glass-checkbox name="auto_approve_on_timeout" value="1" :checked="(bool) old('auto_approve_on_timeout', $settings->autoApprove())"
                label="Anggap disetujui otomatis bila Penghuni tidak merespons hingga batas waktu" />
            <p class="ui-caption">Jika dimatikan, kasus tetap menunggu dan Anda dapat memperpanjang batas waktu dari halaman audit deposit.</p>
        </x-glass-card>

        <x-glass-card level="subtle" class="space-y-3 p-6">
            <h2 class="ui-heading-md">Pratinjau di Kontrak</h2>
            <p class="ui-policy">{{ $settings->contractPolicy() }}</p>
        </x-glass-card>

        <x-glass-button type="submit" variant="primary">
            <span class="material-symbols-outlined" aria-hidden="true">save</span>
            Simpan Pengaturan
        </x-glass-button>
    </div>
</form>
@endsection
