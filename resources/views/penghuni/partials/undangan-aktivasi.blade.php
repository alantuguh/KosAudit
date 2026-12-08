{{--
    Status aktivasi akun penghuni + kirim ulang undangan.
    Menerima: $tenant['id'], $tenant['activated'].
    Hanya Owner yang dapat mengakses halaman dan endpoint pengiriman ulang.
--}}
<div class="flex flex-col items-start gap-2">
    <span class="ui-caption ui-num">#{{ $tenant['id'] }}</span>

    @if ($tenant['activated'])
    <x-glass-badge tone="success" icon="verified">Aktif</x-glass-badge>
    @else
    <x-glass-badge tone="warning" icon="schedule">Menunggu Aktivasi</x-glass-badge>

    <form method="POST" action="{{ route('penghuni.invitation.resend', ['tenant' => $tenant['id']]) }}" data-submit-once>
        @csrf
        <x-glass-button type="submit" variant="secondary" size="sm" :block="false">
            <span class="material-symbols-outlined" aria-hidden="true">forward_to_inbox</span>
            Kirim Ulang
        </x-glass-button>
    </form>
    @endif
</div>
