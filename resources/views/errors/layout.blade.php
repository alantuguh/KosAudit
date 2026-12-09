{{--
    Halaman error yang ramah (403/404/419/500), bergaya sama dengan halaman login.
    Variabel: $code, $icon, $title, $message
--}}
@php
    try {
        $user = auth()->user();
    } catch (\Throwable) {
        $user = null; // mis. database tidak terhubung saat error 500
    }
    $home = $user ? ($user->isOwner() ? route('dashboard') : route('portal.dashboard')) : route('login');
    $role = $user ? ($user->isOwner() ? 'Pemilik' : 'Penghuni') : null;
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | KosAudit</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen overflow-x-hidden antialiased">
    <div class="ui-app-background" data-theme="dark" style="--app-background-image: url('{{ asset('images/bg_sudut.jpg') }}');">
        <main class="flex min-h-screen items-center justify-center px-5 py-10">
            <section class="w-full max-w-[460px]">
                <x-glass-card level="premium" class="space-y-5 p-6 text-center sm:p-8">
                    <span class="ui-icon-tile ui-tone-warning mx-auto">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                    </span>
                    <div class="space-y-2">
                        <p class="ui-eyebrow">Kode {{ $code }}</p>
                        <h1 class="ui-heading-lg">{{ $title }}</h1>
                        <p class="ui-body-sm">{{ $message }}</p>
                        @if ($user)
                        <p class="ui-caption">Anda sedang masuk sebagai <strong>{{ $user->name }}</strong> ({{ $role }}).</p>
                        @endif
                    </div>
                    <div class="flex flex-col gap-2">
                        <x-glass-button :href="$home" variant="primary">
                            <span class="material-symbols-outlined" aria-hidden="true">home</span>
                            {{ $user ? 'Kembali ke Beranda Saya' : 'Ke Halaman Masuk' }}
                        </x-glass-button>
                        @if ($user)
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-glass-button type="submit" variant="secondary">
                                <span class="material-symbols-outlined" aria-hidden="true">switch_account</span>
                                Masuk dengan Akun Lain
                            </x-glass-button>
                        </form>
                        @endif
                    </div>
                </x-glass-card>
            </section>
        </main>
    </div>
</body>

</html>
