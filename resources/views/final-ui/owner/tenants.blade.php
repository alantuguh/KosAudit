@extends('layouts.glass')

@section('title', 'Data Penghuni')

@section('content')
@php
    use App\Support\StatusLabel;
    use App\Support\WhatsApp;

    $inviteFields = ['name', 'email', 'phone', 'bank_name', 'bank_account_number', 'bank_account_holder'];
    $reopenInvite = $errors->hasAny($inviteFields) && ! old('_bank_tenant');
    $reopenBank = $errors->hasAny(['bank_name', 'bank_account_number', 'bank_account_holder']) && old('_bank_tenant');
@endphp

<x-glass-page-header
    eyebrow="Manajemen Penghuni"
    title="Data Penghuni"
    description="Kelola akun penghuni, kontak WhatsApp, dan rekening pengembalian deposit.">
    <x-slot:actions>
        <x-glass-button type="button" variant="primary" :block="false" data-modal-open="modal-undang-penghuni">
            <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
            Undang Penghuni
        </x-glass-button>
    </x-slot:actions>
</x-glass-page-header>

@if ($search !== '')
<div class="flex flex-wrap items-center gap-2">
    <x-glass-badge tone="info" icon="filter_alt">Filter: “{{ $search }}”</x-glass-badge>
    <a href="{{ route('penghuni.index') }}" class="ui-link text-sm">Tampilkan semua</a>
</div>
@endif

@if ($tenants->isEmpty())
<x-glass-empty-state icon="group" :title="$search !== '' ? 'Penghuni tidak ditemukan' : 'Belum ada penghuni terdaftar'">
    Undang penghuni agar mereka dapat meninjau hasil inspeksi dan menyetujui pengembalian deposit dari portal penghuni.

    <x-slot:actions>
        <x-glass-button type="button" variant="primary" :block="false" data-modal-open="modal-undang-penghuni">
            <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
            Undang Penghuni Pertama
        </x-glass-button>
    </x-slot:actions>
</x-glass-empty-state>
@else
<x-glass-table
    id="penghuni-table"
    :stack="true"
    :per-page="10"
    :per-page-options="[10, 25, 50]"
    search-placeholder="Cari nama, email, atau nomor HP..."
    :filters="[
        'all' => 'Semua (' . $tenants->count() . ')',
        'kontrak' => 'Punya Kontrak (' . $contracts->count() . ')',
        'pending' => 'Menunggu Aktivasi (' . $tenants->whereNull('activated_at')->count() . ')',
    ]"
    info-label="penghuni">
    <x-slot:head>
        <tr>
            <th scope="col">Penghuni</th>
            <th scope="col">Kamar</th>
            <th scope="col">WhatsApp</th>
            <th scope="col">Rekening</th>
            <th scope="col">Status</th>
            <th scope="col">Akun</th>
            <th scope="col" class="ui-cell-end"><span class="sr-only">Aksi</span></th>
        </tr>
    </x-slot:head>

    @foreach ($tenants as $tenant)
    @php
        $contract = $contracts->get($tenant->id);
        $wa = WhatsApp::link($tenant->phone);
        $rekening = $tenant->maskedBankAccount();
        $status = $contract
            ? ($contract->status === 'active' ? 'Aktif' : StatusLabel::rental($contract->status))
            : 'Belum ada kontrak sewa';
        $tags = trim(($contract ? 'kontrak ' : '') . ($tenant->activated_at ? '' : 'pending'));
    @endphp
    <tr data-tags="{{ $tags }}">
        <td>
            <div class="flex items-center gap-3">
                <x-glass-avatar :name="$tenant->name" :tone="$tenant->activated_at ? 'brand' : 'warning'" />
                <div class="min-w-0">
                    <a href="{{ route('penghuni.show', $tenant) }}" class="font-semibold leading-tight">{{ $tenant->name }}</a>
                    <p class="ui-caption">{{ $tenant->email }}</p>
                </div>
            </div>
        </td>

        <td data-label="Kamar">
            @if ($contract)
            <a href="{{ route('kamar.show', $contract->room_number) }}" class="ui-link">Kamar {{ $contract->room_number }}</a>
            <span class="ui-caption block ui-num">{{ $contract->rental_code }}</span>
            @else
            <span class="ui-text-muted">Belum ditetapkan</span>
            @endif
        </td>

        <td data-label="WhatsApp" class="ui-num">
            @if ($wa)
            <a href="{{ $wa }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-semibold">
                {{ $tenant->phone }}
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">open_in_new</span>
                <span class="sr-only">(buka WhatsApp di tab baru)</span>
            </a>
            @else
            <span class="ui-text-muted">{{ $tenant->phone ?: 'Belum dicatat' }}</span>
            @endif
        </td>

        <td data-label="Rekening">
            <div class="flex items-center gap-1">
                <span @class(['ui-num', 'ui-text-muted' => ! $rekening])>{{ $rekening ?? 'Belum dicatat' }}</span>
                <button
                    type="button"
                    class="ui-icon-btn ui-icon-btn-sm"
                    data-modal-open="modal-rekening"
                    data-bank-tenant="{{ $tenant->id }}"
                    data-bank-tenant-name="{{ $tenant->name }}"
                    data-bank-name="{{ $tenant->bank_name }}"
                    data-bank-number="{{ $tenant->bank_account_number }}"
                    data-bank-holder="{{ $tenant->bank_account_holder }}"
                    aria-label="Ubah rekening {{ $tenant->name }}"
                    title="Ubah rekening">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $rekening ? 'edit' : 'add_card' }}</span>
                </button>
            </div>
            @if ($tenant->bank_account_holder)
            <span class="ui-caption block">a.n. {{ $tenant->bank_account_holder }}</span>
            @endif
        </td>

        <td data-label="Status"><x-glass-badge :status="$status" /></td>

        <td data-label="Akun">
            @include('penghuni.partials.undangan-aktivasi', ['tenant' => ['id' => $tenant->id, 'activated' => $tenant->activated_at !== null]])
        </td>

        <td class="ui-cell-end">
            <div class="flex flex-wrap justify-end gap-2">
                <x-glass-button :href="route('penghuni.show', $tenant)" variant="secondary" size="sm" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                    Detail
                </x-glass-button>
                <x-glass-button :href="route('penghuni.edit', $tenant)" variant="secondary" size="sm" :block="false">
                    <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                    Ubah
                </x-glass-button>
            </div>
        </td>
    </tr>
    @endforeach
</x-glass-table>
@endif

{{-- Modal: undang penghuni --}}
<x-glass-modal
    id="modal-undang-penghuni"
    title="Undang Penghuni"
    description="Penghuni membuat kata sandi sendiri melalui tautan aktivasi satu kali yang dikirim ke email."
    :open="$reopenInvite">
    <form method="POST" action="{{ route('penghuni.store') }}" class="ui-modal-form" data-submit-once>
        @csrf

        <x-glass-input label="Nama Lengkap" id="name" name="name" :value="old('name')" required maxlength="255" autocomplete="off" placeholder="Contoh: Nabila Salma" />

        <div class="ui-form-grid">
            <x-glass-input label="Email Akun" id="email" name="email" type="email" :value="old('email')" required maxlength="255" autocomplete="off" placeholder="nama@email.com" />

            <div class="ui-field">
                <x-glass-input label="Nomor WhatsApp" id="phone" name="phone" type="tel" :value="old('phone')" required inputmode="tel"
                    pattern="(\+62|62|0)8[0-9]{7,12}" title="Nomor HP Indonesia, contoh 081234567890" placeholder="081234567890" />
                <p class="ui-hint">Diawali 08, 628, atau +628.</p>
            </div>
        </div>

        <p class="ui-eyebrow pt-2">Rekening pengembalian deposit (opsional)</p>
        <div class="ui-form-grid">
            <x-glass-input label="Nama Bank" id="invite_bank_name" name="bank_name" :value="old('_bank_tenant') ? null : old('bank_name')" maxlength="50" placeholder="BCA / BRI / Mandiri" list="bank-list" />
            <x-glass-input label="Nomor Rekening" id="invite_bank_account_number" name="bank_account_number" :value="old('_bank_tenant') ? null : old('bank_account_number')" inputmode="numeric" maxlength="30" placeholder="1234567890" />
        </div>
        <x-glass-input label="Atas Nama" id="invite_bank_account_holder" name="bank_account_holder" :value="old('_bank_tenant') ? null : old('bank_account_holder')" maxlength="100" placeholder="Sesuai buku tabungan" />

        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">forward_to_inbox</span>
                Buat Akun &amp; Kirim Undangan
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>

{{-- Modal: rekening pengembalian deposit --}}
<x-glass-modal
    id="modal-rekening"
    title="Rekening Pengembalian Deposit"
    description="Dipakai saat mencatat transfer pengembalian deposit."
    :open="$reopenBank">
    <form method="POST" action="{{ old('_bank_tenant') ? route('penghuni.bank.update', ['tenant' => old('_bank_tenant')]) : '#' }}"
        class="ui-modal-form" data-bank-form data-action-template="{{ route('penghuni.bank.update', ['tenant' => '__ID__']) }}" data-submit-once>
        @csrf
        <input type="hidden" name="_bank_tenant" value="{{ old('_bank_tenant') }}" data-bank-field="tenant">

        <p class="ui-body-sm">Penghuni: <strong data-bank-field="tenant-name">{{ old('_bank_tenant_name') }}</strong></p>
        <input type="hidden" name="_bank_tenant_name" value="{{ old('_bank_tenant_name') }}" data-bank-field="tenant-name-input">

        <div class="ui-form-grid">
            <x-glass-input label="Nama Bank" id="bank_name" name="bank_name" :value="old('_bank_tenant') ? old('bank_name') : null" required maxlength="50" placeholder="BCA / BRI / Mandiri" list="bank-list" data-bank-field="name" />
            <x-glass-input label="Nomor Rekening" id="bank_account_number" name="bank_account_number" :value="old('_bank_tenant') ? old('bank_account_number') : null" required inputmode="numeric" maxlength="30" data-bank-field="number" />
        </div>
        <x-glass-input label="Atas Nama" id="bank_account_holder" name="bank_account_holder" :value="old('_bank_tenant') ? old('bank_account_holder') : null" maxlength="100" data-bank-field="holder" />

        <div class="ui-modal-footer">
            <x-glass-button type="button" variant="secondary" :block="false" data-modal-close>Batal</x-glass-button>
            <x-glass-button type="submit" variant="primary" :block="false">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Simpan Rekening
            </x-glass-button>
        </div>
    </form>
</x-glass-modal>

@include('partials.bank-datalist')
@endsection

@push('scripts')
<script>
    // Isi modal rekening sesuai baris penghuni yang dipilih.
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-bank-tenant]');
        const form = document.querySelector('[data-bank-form]');

        if (!trigger || !form) {
            return;
        }

        const set = (key, value) => {
            const el = form.querySelector(`[data-bank-field="${key}"]`);
            if (el) {
                'value' in el ? (el.value = value || '') : (el.textContent = value || '');
            }
        };

        form.action = form.dataset.actionTemplate.replace('__ID__', trigger.dataset.bankTenant);
        set('tenant', trigger.dataset.bankTenant);
        set('tenant-name', trigger.dataset.bankTenantName);
        set('tenant-name-input', trigger.dataset.bankTenantName);
        set('name', trigger.dataset.bankName);
        set('number', trigger.dataset.bankNumber);
        set('holder', trigger.dataset.bankHolder);
    });
</script>
@endpush
