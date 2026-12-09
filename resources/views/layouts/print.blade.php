<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') – KosAudit</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #17251d; --muted: #5b6b61; --line: #d5ddd7; --brand: #236948; --danger: #a3302a; --ok: #1f7a4a; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2ef; color: var(--ink); font: 13px/1.55 "Plus Jakarta Sans", system-ui, sans-serif; }
        .toolbar { position: sticky; top: 0; z-index: 2; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 20px; background: #fff; border-bottom: 1px solid var(--line); }
        .toolbar a, .toolbar button { font: inherit; font-weight: 600; padding: 8px 14px; border-radius: 10px; border: 1px solid var(--line); background: #fff; color: var(--ink); text-decoration: none; cursor: pointer; }
        .toolbar button { background: var(--brand); border-color: var(--brand); color: #fff; }
        .toolbar .hint { color: var(--muted); font-size: 12px; }
        .sheet { max-width: 900px; margin: 24px auto; padding: 44px 52px; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 14px; border-bottom: 2px solid var(--ink); }
        h1 { margin: 0; font-size: 20px; letter-spacing: -0.01em; }
        h2 { margin: 26px 0 10px; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        p { margin: 0 0 6px; }
        .muted { color: var(--muted); }
        .brand { font-weight: 800; color: var(--brand); margin: 0; }
        dl { display: grid; grid-template-columns: 190px 1fr; gap: 5px 16px; margin: 0; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { background: #f4f7f5; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 800; background: #f4f7f5; }
        .danger { color: var(--danger); } .ok { color: var(--ok); }
        .cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
        .cards div { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; }
        .cards span { display: block; color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        .cards strong { font-size: 16px; }
        .box { border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; white-space: pre-line; }
        .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-top: 36px; text-align: center; }
        .signs .line { margin-top: 68px; border-top: 1px solid var(--ink); padding-top: 6px; font-weight: 700; }
        footer { margin-top: 28px; font-size: 11px; color: var(--muted); }
        /* Layar HP: toolbar ringkas, data kontrak disusun atas-bawah, tabel bisa digeser. */
        @media screen and (max-width: 640px) {
            body { font-size: 12.5px; }
            .toolbar { padding: 10px 12px; }
            .toolbar .hint { display: none; }
            .toolbar a, .toolbar button { padding: 8px 12px; white-space: nowrap; }
            .sheet { margin: 0; padding: 22px 16px; border: 0; border-radius: 0; }
            header.doc { flex-direction: column; }
            header.doc > div:last-child { text-align: left !important; }
            h1 { font-size: 18px; }
            dl { grid-template-columns: 1fr; gap: 2px; }
            dt { margin-top: 8px; font-size: 11.5px; }
            dd { overflow-wrap: anywhere; }
            .cards { grid-template-columns: repeat(2, 1fr); }
            table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .signs { gap: 16px; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; border: 0; border-radius: 0; padding: 0; max-width: none; }
            tr { page-break-inside: avoid; }
            @page { size: A4; margin: 16mm; }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <a href="@yield('back', url()->previous())">← Kembali</a>
        <span class="hint">Pilih tujuan <strong>“Simpan sebagai PDF”</strong> pada jendela cetak untuk mengunduh berkas PDF.</span>
        <button type="button" onclick="window.print()">Unduh PDF</button>
    </div>

    <main class="sheet">
        @yield('content')
        <footer>
            Dokumen dibuat otomatis oleh KosAudit pada {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') }} WIB.
            Data bersumber dari revisi resmi yang tersimpan permanen di sistem.
        </footer>
    </main>
    @if (request()->boolean('cetak'))
    {{-- Dibuka dari tombol "Unduh PDF": dialog Simpan sebagai PDF langsung muncul.
         Halaman ini tetap tampil di belakangnya sebagai cadangan bila dialog ditutup. --}}
    <script>
        window.addEventListener('load', () => {
            const ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
            ready.then(() => setTimeout(() => window.print(), 300));
        });
    </script>
    @endif
</body>

</html>
