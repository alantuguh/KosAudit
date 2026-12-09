<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1">

    <meta
        name="csrf-token"
        content="{{ csrf_token() }}">

    <title>
        @yield('title', 'Dashboard') – KosAudit
    </title>

    {{-- ========================================
         GOOGLE FONTS
         ======================================== --}}

    {{-- Gambar latar dimuat lebih awal agar tidak berkedip saat pindah halaman --}}
    <link rel="preload" as="image" href="{{ asset('images/bg_sudut.jpg') }}">
    <meta name="view-transition" content="same-origin">

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com">

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin>

    {{-- Font utama antarmuka --}}
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    {{-- Material Symbols Outlined --}}
    <link
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined&display=block"
        rel="stylesheet">

    {{-- ========================================
         INITIAL THEME & SIDEBAR
         ======================================== --}}

    <script>
        (function () {
            var root = document.documentElement;

            try {
                var preference = localStorage.getItem(
                    'kosaudit-theme'
                );

                var theme =
                    preference === 'light' ||
                    preference === 'dark'
                        ? preference
                        : window.matchMedia(
                            '(prefers-color-scheme: dark)'
                        ).matches
                            ? 'dark'
                            : 'light';

                root.setAttribute(
                    'data-theme',
                    theme
                );

                var sidebarState = localStorage.getItem(
                    'kosaudit-sidebar'
                );

                if (sidebarState === 'collapsed') {
                    root.setAttribute(
                        'data-sidebar-collapsed',
                        ''
                    );
                }

            } catch (error) {
                // Gunakan tampilan default jika
                // penyimpanan browser tidak tersedia.
            }
        })();
    </script>

    {{-- ========================================
         VITE ASSETS
         ======================================== --}}

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

    @stack('styles')

    {{-- ========================================
         MATERIAL SYMBOLS FALLBACK STYLING
         ======================================== --}}

    <style>
        .material-symbols-outlined {
            font-family:
                'Material Symbols Outlined' !important;

            font-weight: normal;
            font-style: normal;
            font-size: 24px;
            line-height: 1;

            display: inline-block;
            white-space: nowrap;
            letter-spacing: normal;
            text-transform: none;
            word-wrap: normal;
            direction: ltr;

            font-feature-settings: 'liga';
            -webkit-font-feature-settings: 'liga';

            font-variation-settings:
                'FILL' 0,
                'wght' 400,
                'GRAD' 0,
                'opsz' 24;

            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;

            vertical-align: middle;
            flex-shrink: 0;
        }
    </style>

</head>

<body class="min-h-screen overflow-x-hidden antialiased">

    {{-- ========================================
         APP BACKGROUND
         ======================================== --}}

    <div
        class="ui-app-background"
        style="--app-background-image: url('{{ asset('images/bg_sudut.jpg') }}');">

        {{-- Sidebar --}}
        @include('partials.glass-sidebar')

        {{-- ====================================
             MAIN APPLICATION
             ==================================== --}}

        <div class="ui-shell-main">

            {{-- Header --}}
            @include('partials.glass-header')

            {{-- Main Content --}}
            <main class="ui-shell-content">

                {{-- Global Alert --}}
                <x-glass-alert />

                {{-- Page Content --}}
                @yield('content')

            </main>

        </div>

    </div>

    {{-- ========================================
         PAGE SCRIPTS
         ======================================== --}}

    {{-- Sidebar behavior berasal dari
         resources/js/sidebar.js melalui app.js --}}

    @stack('scripts')

</body>

</html>
