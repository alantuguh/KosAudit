
{{--
    Partial status aktivasi akun.

    Menerima:
    $tenant['id']
    $tenant['activated']

    Hanya Owner yang dapat mengakses halaman
    dan endpoint pengiriman ulang.
--}}

<div class="flex flex-col items-start gap-2">

    {{-- Identitas akun --}}
    <span class="ui-caption ui-num">
        #{{ $tenant['id'] }}
    </span>

    @if ($tenant['activated'])

        {{-- Akun sudah aktif --}}
        <span
            class="inline-flex items-center gap-1
                   rounded-lg border border-emerald-500/30
                   px-2 py-1 text-xs font-semibold
                   text-emerald-700 dark:text-emerald-300">

            <span
                class="material-symbols-outlined"
                aria-hidden="true"
                style="font-size: 16px">
                verified
            </span>

            Aktif
        </span>

    @else

        {{-- Akun belum aktif --}}
        <span
            class="inline-flex items-center gap-1
                   rounded-lg border border-amber-500/40
                   px-2 py-1 text-xs font-semibold
                   text-amber-700 dark:text-amber-300">

            <span
                class="material-symbols-outlined"
                aria-hidden="true"
                style="font-size: 16px">
                schedule
            </span>

            Menunggu Aktivasi
        </span>

        {{-- Kirim ulang undangan --}}
        <form
            method="POST"
            action="{{ route(
                'penghuni.invitation.resend',
                ['tenant' => $tenant['id']]
            ) }}">

            @csrf

            <x-glass-button
                type="submit"
                variant="secondary"
                size="sm"
                :block="false">

                <span
                    class="material-symbols-outlined"
                    aria-hidden="true">
                    forward_to_inbox
                </span>

                Kirim Ulang
            </x-glass-button>

        </form>

    @endif

</div>
