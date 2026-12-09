<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    {{-- Tanpa maximum-scale / user-scalable=no: pengguna harus tetap bisa zoom (WCAG 1.4.4) --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Portal Penghuni') – KosAudit</title>

    {{-- Gambar latar dimuat lebih awal agar tidak berkedip saat pindah halaman --}}
    <link rel="preload" as="image" href="{{ asset('images/bg_sudut.jpg') }}">
    <meta name="view-transition" content="same-origin">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined&display=block" rel="stylesheet">

    {{-- Terapkan tema lebih awal agar tidak berkedip --}}
    <script>
        (function() {
            try {
                var p = localStorage.getItem("kosaudit-theme");
                var t = p === "light" || p === "dark" ?
                    p :
                    (matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
                document.documentElement.setAttribute("data-theme", t);
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>

<body class="ui-has-tabbar min-h-screen overflow-x-hidden antialiased">
    @php
    $tabs = [
        ['route' => 'mobile.beranda', 'icon' => 'home', 'label' => 'Beranda'],
        ['route' => 'mobile.kondisi', 'icon' => 'checklist', 'label' => 'Kondisi'],
        ['route' => 'mobile.deposit', 'icon' => 'account_balance_wallet', 'label' => 'Deposit'],
        // Versi Web menyimpan pilihan desktop agar HP tidak dialihkan kembali ke tampilan mobile.
        ['route' => 'portal.dashboard', 'url' => route('tampilan.switch', ['mode' => 'desktop']), 'icon' => 'desktop_windows', 'label' => 'Versi Web'],
    ];
    $notifCount = $shell->unreadCount(auth()->user());
    @endphp

    <div
        class="ui-app-background"
        style="--app-background-image: url('{{ asset('images/bg_sudut.jpg') }}');">
        <div class="ui-mobile-shell">

            {{-- Header: brand portal penghuni, tema, dan keluar --}}
            <x-glass-card as="header" level="premium" class="ui-mobile-header">
                <div class="ui-mobile-header-inner">
                    <a href="{{ route('mobile.beranda') }}" class="flex min-w-0 items-center gap-3 no-underline">
                        <span class="ui-icon-tile ui-tone-brand">
                            <span class="material-symbols-outlined" aria-hidden="true">verified_user</span>
                        </span>
                        <span class="min-w-0">
                            <span class="ui-sidebar-title block">KosAudit</span>
                            <span class="ui-caption block">Portal Penghuni</span>
                        </span>
                    </a>

                    <div class="flex items-center gap-1">
                        <a href="{{ route('notifikasi.index', ['m' => 1]) }}" class="ui-icon-btn" aria-label="Pemberitahuan ({{ $notifCount }})" title="Pemberitahuan">
                            <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                            @if ($notifCount > 0)
                            <span class="ui-icon-btn-dot" aria-hidden="true"></span>
                            @endif
                        </a>

                        <button type="button" class="ui-icon-btn ui-theme-toggle" data-theme-toggle aria-label="Ganti tema" title="Ganti tema">
                            <span class="material-symbols-outlined ui-theme-icon-dark" aria-hidden="true">dark_mode</span>
                            <span class="material-symbols-outlined ui-theme-icon-light" aria-hidden="true">light_mode</span>
                        </button>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="ui-icon-btn" aria-label="Keluar" title="Keluar">
                                <span class="material-symbols-outlined" aria-hidden="true">logout</span>
                            </button>
                        </form>
                    </div>
                </div>
            </x-glass-card>

            <main class="ui-mobile-content">
                <x-glass-alert />

                @yield('content')
            </main>

            <x-glass-card as="nav" level="premium" class="ui-tabbar" aria-label="Navigasi portal penghuni">
                <div class="ui-tabbar-inner">
                    @foreach ($tabs as $tab)
                    <a
                        href="{{ $tab['url'] ?? route($tab['route']) }}"
                        class="ui-tabbar-item"
                        @if (request()->routeIs($tab['route'])) aria-current="page" @endif>
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $tab['icon'] }}</span>
                        {{ $tab['label'] }}
                    </a>
                    @endforeach
                </div>
            </x-glass-card>
        </div>
    </div>

    @stack('scripts')
</body>

</html>
