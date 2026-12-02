
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Portal Penghuni') — KosAudit</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined"
        rel="stylesheet"
    >

    {{-- Tema diterapkan sebelum halaman tampil --}}
    <script>
        (function () {
            try {
                const mode =
                    localStorage.getItem('kosaudit-mobile-theme')
                    ?? localStorage.getItem('kosaudit-theme')
                    ?? 'system';

                if (mode === 'light' || mode === 'dark') {
                    document.documentElement.setAttribute(
                        'data-theme',
                        mode
                    );
                }
            } catch (error) {
                // Gunakan preferensi sistem.
            }
        })();
    </script>

    <style>
        /* ==========================================
           KOSAUDIT — REFINED GLASS MOBILE
           ========================================== */

        :root {
            color-scheme: dark;

            --bg: #10271e;
            --surface: rgba(50, 75, 62, .76);
            --surface-strong: rgba(30, 58, 43, .88);
            --surface-soft: rgba(65, 92, 75, .56);

            --line: rgba(221, 239, 225, .25);
            --text: #f6faf6;
            --muted: #d2e1d5;

            --accent: #276d4b;
            --accent-hover: #35835c;
            --focus: #f0d18a;
            --danger: #ffc0b5;

            --shadow:
                0 14px 34px rgba(4, 20, 12, .22);

            --overlay:
                linear-gradient(
                    135deg,
                    rgba(11, 33, 24, .78),
                    rgba(26, 51, 38, .54)
                );
        }

        :root[data-theme="light"] {
            color-scheme: light;

            --bg: #e7efe8;
            --surface: rgba(251, 254, 251, .78);
            --surface-strong: rgba(245, 251, 246, .91);
            --surface-soft: rgba(235, 246, 237, .68);

            --line: rgba(55, 86, 65, .26);
            --text: #203b2b;
            --muted: #476450;

            --accent: #276b49;
            --accent-hover: #185437;
            --focus: #966221;
            --danger: #923727;

            --shadow:
                0 12px 30px rgba(27, 51, 31, .10);

            --overlay:
                linear-gradient(
                    135deg,
                    rgba(225, 238, 228, .83),
                    rgba(226, 238, 229, .66)
                );
        }

        @media (prefers-color-scheme: light) {
            :root:not([data-theme]) {
                color-scheme: light;

                --bg: #e7efe8;
                --surface: rgba(251, 254, 251, .78);
                --surface-strong: rgba(245, 251, 246, .91);
                --surface-soft: rgba(235, 246, 237, .68);

                --line: rgba(55, 86, 65, .26);
                --text: #203b2b;
                --muted: #476450;

                --accent: #276b49;
                --accent-hover: #185437;
                --focus: #966221;
                --danger: #923727;

                --shadow:
                    0 12px 30px rgba(27, 51, 31, .10);

                --overlay:
                    linear-gradient(
                        135deg,
                        rgba(225, 238, 228, .83),
                        rgba(226, 238, 229, .66)
                    );
            }
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 100px;
        }

        body {
            margin: 0;
            min-height: 100dvh;
            background: var(--bg);
            color: var(--text);

            font-family:
                "Plus Jakarta Sans",
                system-ui,
                sans-serif;

            font-size: 14px;
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Background tanaman khas KosAudit */

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;

            background-color: var(--bg);
            background-image:
                var(--overlay),
                var(--ka-bg-image, none);

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        a {
            color: inherit;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        button,
        select,
        summary,
        a {
            touch-action: manipulation;
        }

        :is(
            a,
            button,
            input,
            select,
            textarea,
            summary
        ):focus-visible {
            outline: 3px solid var(--focus);
            outline-offset: 3px;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .material-symbols-outlined {
            font-size: 22px;
            line-height: 1;
            font-weight: normal;
        }

        /* ==========================================
           MOBILE SHELL
           ========================================== */

        .shell {
            position: relative;
            z-index: 1;

            width: 100%;
            max-width: 480px;
            min-height: 100dvh;

            margin-inline: auto;
            padding: 12px 12px 0;
        }

        /* ==========================================
           FLOATING HEADER
           ========================================== */

        .top {
            position: sticky;
            top: 10px;
            z-index: 60;

            min-height: 64px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;

            padding: 10px 13px;

            background: var(--surface-strong);
            border: 1px solid var(--line);
            border-radius: 17px;
            box-shadow: var(--shadow);

            backdrop-filter: blur(22px) saturate(130%);
            -webkit-backdrop-filter:
                blur(22px) saturate(130%);
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 9px;

            min-width: 0;
            font-size: 1rem;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
        }

        .brand-icon {
            display: grid;
            place-items: center;

            width: 38px;
            height: 38px;
            flex-shrink: 0;

            border-radius: 11px;
            color: var(--text);
            background: var(--surface-soft);
            border: 1px solid var(--line);
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .theme-select {
            max-width: 94px;
            min-height: 40px;

            padding: 7px;
            border: 1px solid var(--line);
            border-radius: 10px;

            background: var(--surface-soft);
            color: var(--text);
            font-size: .78rem;
        }

        .top details {
            position: relative;
        }

        .top summary {
            min-height: 40px;
            display: flex;
            align-items: center;

            cursor: pointer;
            list-style: none;
            white-space: nowrap;

            padding: 7px 9px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: var(--surface-soft);
            font-weight: 700;
        }

        .top summary::-webkit-details-marker {
            display: none;
        }

        .menu {
            position: absolute;
            right: 0;
            top: calc(100% + 12px);

            width: min(230px, calc(100vw - 32px));
            z-index: 70;

            padding: 15px;

            background: var(--surface-strong);
            color: var(--text);
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: var(--shadow);

            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
        }

        .menu strong {
            display: block;
            overflow-wrap: anywhere;
        }

        .menu form {
            margin-top: 12px;
        }

        .menu button {
            width: 100%;
            min-height: 44px;
            cursor: pointer;

            background: var(--surface-soft);
            color: var(--text);

            border: 1px solid var(--line);
            border-radius: 10px;
        }

        /* ==========================================
           MAIN CONTENT
           ========================================== */

        main {
            display: grid;
            align-content: start;
            gap: 15px;

            padding: 18px 0
                calc(120px + env(safe-area-inset-bottom));
        }

        .card {
            min-width: 0;
            padding: 20px;

            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 19px;
            box-shadow: var(--shadow);

            backdrop-filter: blur(18px) saturate(120%);
            -webkit-backdrop-filter:
                blur(18px) saturate(120%);

            overflow-wrap: anywhere;
        }

        .card h1,
        .card h2,
        .card h3 {
            margin: 0 0 12px;
            line-height: 1.3;
            letter-spacing: -.025em;
        }

        .card h1 {
            font-size: clamp(1.5rem, 5vw, 2rem);
            font-weight: 800;
        }

        .card h2 {
            font-size: 1.15rem;
            font-weight: 750;
        }

        .card h3 {
            font-size: 1rem;
        }

        .card p {
            overflow-wrap: anywhere;
        }

        .eyebrow {
            color: var(--muted);
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .muted,
        small {
            color: var(--muted);
        }

        .muted {
            font-size: .9rem;
        }

        /* Data kontrak dan inspeksi */

        .row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;

            padding: 12px 0;
            border-bottom: 1px solid var(--line);
        }

        .row:last-child {
            border-bottom: 0;
        }

        .row span:first-child {
            color: var(--muted);
        }

        .row strong {
            min-width: 0;
            text-align: right;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .figure {
            margin: 9px 0;
            font-size: clamp(1.65rem, 7vw, 2rem);
            font-weight: 800;
            letter-spacing: -.04em;
            font-variant-numeric: tabular-nums;
        }

        .tag {
            display: inline-block;
            padding: 4px 9px;

            border-radius: 9px;
            border: 1px solid var(--line);
            background: var(--surface-soft);

            font-size: .78rem;
            font-weight: 700;
        }

        .empty {
            padding: 15px;
            border: 1px dashed var(--line);
            border-radius: 13px;
            background: var(--surface-soft);
            color: var(--muted);
        }

        /* ==========================================
           BUTTONS AND FORMS
           ========================================== */

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;

            min-height: 44px;
            padding: 12px 16px;

            border-radius: 11px;
            border: 1px solid transparent;

            background: var(--accent);
            color: #fff;

            text-align: center;
            text-decoration: none;
            font-weight: 700;

            cursor: pointer;
            transition:
                background .2s ease,
                transform .2s ease;
        }

        .btn:hover {
            background: var(--accent-hover);
        }

        .btn-secondary {
            background: var(--surface-soft);
            color: var(--text);
            border-color: var(--line);
        }

        .btn-secondary:hover {
            background: var(--surface-strong);
        }

        .btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]),
        textarea,
        select:not(.theme-select) {
            max-width: 100%;
            min-height: 44px;

            padding: 10px 12px;
            border: 1px solid var(--line);
            border-radius: 10px;

            color: var(--text);
            background: var(--surface-soft);
        }

        textarea {
            width: 100%;
            min-height: 100px;
            resize: vertical;
        }

        label {
            overflow-wrap: anywhere;
        }

        /* ==========================================
           INSPECTION ITEMS AND PHOTOS
           ========================================== */

        .item {
            margin: 12px 0;
            padding: 15px;

            background: var(--surface-soft);
            border: 1px solid var(--line);
            border-radius: 13px;
        }

        .item h3 {
            margin-top: 0;
        }

        .photos {
            display: grid;
            grid-template-columns:
                repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .photos figure {
            margin: 0;
            min-width: 0;
        }

        .photos img {
            display: block;
            width: 100%;
            height: 150px;

            object-fit: cover;
            border-radius: 11px;
            border: 1px solid var(--line);
        }

        .photos figcaption {
            margin-top: 7px;
            color: var(--muted);
            font-size: .78rem;
            overflow-wrap: anywhere;
        }

        /* ==========================================
           FLOATING BOTTOM NAVIGATION
           ========================================== */

        .bottom-nav {
            position: fixed;
            z-index: 50;

            left: 50%;
            bottom: calc(
                12px + env(safe-area-inset-bottom)
            );

            transform: translateX(-50%);

            width: min(
                calc(100vw - 24px),
                456px
            );

            display: grid;
            grid-template-columns:
                repeat(4, minmax(0, 1fr));

            gap: 3px;
            padding: 7px;

            background: var(--surface-strong);
            border: 1px solid var(--line);
            border-radius: 17px;
            box-shadow:
                0 -6px 26px rgba(5, 21, 12, .17);

            backdrop-filter: blur(22px) saturate(130%);
            -webkit-backdrop-filter:
                blur(22px) saturate(130%);
        }

        .bottom-nav a {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;

            min-width: 0;
            min-height: 55px;

            padding: 7px 3px;
            border-radius: 11px;

            color: var(--muted);
            font-size: .7rem;
            font-weight: 600;
            line-height: 1.25;
            text-align: center;
            text-decoration: none;
        }

        .bottom-nav a[aria-current="page"] {
            background: var(--accent);
            color: #fff;
            font-weight: 800;
        }

        .bottom-nav .symbol {
            font-size: 22px;
        }

        /* ==========================================
           RESPONSIVE
           ========================================== */

        @media (max-width: 360px) {
            .shell {
                padding-inline: 8px;
            }

            .top {
                padding: 8px;
            }

            .brand {
                font-size: .9rem;
                gap: 5px;
            }

            .brand-icon {
                width: 34px;
                height: 34px;
            }

            .card {
                padding: 15px;
            }

            .bottom-nav {
                width: calc(100vw - 16px);
            }

            .bottom-nav a {
                font-size: .65rem;
            }

            .photos {
                grid-template-columns: 1fr;
            }

            .photos img {
                height: 180px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto;
            }

            *,
            *::before,
            *::after {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>

<body
    style="--ka-bg-image: url('{{ asset('images/bg_sudut.jpg') }}');"
>

<a class="sr-only" href="#main-content">
    Lewati ke konten utama
</a>

<div class="shell">

    {{-- HEADER --}}
    <header class="top">

        <a
            class="brand"
            href="{{ route('mobile.beranda') }}"
            aria-label="KosAudit — Beranda"
        >
            <span class="brand-icon">
                <span
                    class="material-symbols-outlined"
                    aria-hidden="true"
                >verified_user</span>
            </span>

            <span>KosAudit</span>
        </a>

        <div class="top-actions">

            {{-- Pilihan tema --}}
            <label>
                <span class="sr-only">
                    Tema tampilan
                </span>

                <select
                    id="mobile-theme"
                    class="theme-select"
                    aria-label="Tema tampilan"
                >
                    <option value="system">Sistem</option>
                    <option value="light">Terang</option>
                    <option value="dark">Gelap</option>
                </select>
            </label>

            {{-- Menu akun --}}
            <details>
                <summary aria-label="Menu akun">
                    {{ strtoupper(mb_substr($tenant->name, 0, 2)) }}
                    <span
                        class="material-symbols-outlined"
                        aria-hidden="true"
                    >expand_more</span>
                </summary>

                <div class="menu">
                    <strong>{{ $tenant->name }}</strong>

                    <form
                        method="POST"
                        action="{{ route('logout') }}"
                    >
                        @csrf

                        <button type="submit">
                            Keluar
                        </button>
                    </form>
                </div>
            </details>

        </div>
    </header>

    {{-- KONTEN HALAMAN --}}
    <main id="main-content" tabindex="-1">
        @yield('screen')
    </main>

    {{-- NAVIGASI MOBILE --}}
    <nav
        class="bottom-nav"
        aria-label="Navigasi utama penghuni"
    >

        <a
            href="{{ route('mobile.beranda') }}"
            @if(request()->routeIs('mobile.beranda'))
                aria-current="page"
            @endif
        >
            <span
                class="material-symbols-outlined symbol"
                aria-hidden="true"
            >home</span>
            <span>Beranda</span>
        </a>

        <a
            href="{{ route('mobile.kondisi') }}"
            @if(request()->routeIs('mobile.kondisi'))
                aria-current="page"
            @endif
        >
            <span
                class="material-symbols-outlined symbol"
                aria-hidden="true"
            >fact_check</span>
            <span>Kondisi</span>
        </a>

        <a
            href="{{ route('mobile.deposit') }}"
            @if(request()->routeIs('mobile.deposit'))
                aria-current="page"
            @endif
        >
            <span
                class="material-symbols-outlined symbol"
                aria-hidden="true"
            >account_balance_wallet</span>
            <span>Deposit</span>
        </a>

        <a href="{{ route('portal.dashboard') }}">
            <span
                class="material-symbols-outlined symbol"
                aria-hidden="true"
            >desktop_windows</span>
            <span>Versi Web</span>
        </a>

    </nav>

</div>

{{-- THEME CONTROLLER --}}
<script>
    (function () {
        const select = document.getElementById('mobile-theme');

        if (!select) {
            return;
        }

        let preference = 'system';

        try {
            preference =
                localStorage.getItem('kosaudit-mobile-theme')
                ?? localStorage.getItem('kosaudit-theme')
                ?? 'system';
        } catch (error) {
            preference = 'system';
        }

        if (!['system', 'light', 'dark'].includes(preference)) {
            preference = 'system';
        }

        select.value = preference;

        select.addEventListener('change', function () {
            const value = select.value;

            if (value === 'system') {
                document.documentElement.removeAttribute(
                    'data-theme'
                );
            } else {
                document.documentElement.setAttribute(
                    'data-theme',
                    value
                );
            }

            try {
                localStorage.setItem(
                    'kosaudit-mobile-theme',
                    value
                );

                localStorage.setItem(
                    'kosaudit-theme',
                    value
                );
            } catch (error) {
                // Penyimpanan preferensi tidak tersedia.
            }
        });
    })();
</script>

</body>
</html>
