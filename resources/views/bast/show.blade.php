<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $documentNo }} – BAST Check-in Kamar {{ $inspection->room_number }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #17251d; --muted: #5b6b61; --line: #d5ddd7; --brand: #236948; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2ef; color: var(--ink); font: 14px/1.55 "Plus Jakarta Sans", system-ui, sans-serif; }
        .toolbar { position: sticky; top: 0; display: flex; justify-content: space-between; gap: 12px; padding: 12px 20px; background: #fff; border-bottom: 1px solid var(--line); }
        .toolbar a, .toolbar button { font: inherit; font-weight: 600; padding: 8px 14px; border-radius: 10px; border: 1px solid var(--line); background: #fff; color: var(--ink); text-decoration: none; cursor: pointer; }
        .toolbar button { background: var(--brand); border-color: var(--brand); color: #fff; }
        .sheet { max-width: 820px; margin: 24px auto; padding: 48px 56px; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 16px; border-bottom: 2px solid var(--ink); }
        h1 { margin: 0; font-size: 20px; letter-spacing: -0.01em; }
        h2 { margin: 28px 0 10px; font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        .muted { color: var(--muted); }
        .brand { font-weight: 800; color: var(--brand); }
        dl { display: grid; grid-template-columns: 180px 1fr; gap: 6px 16px; margin: 0; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 10px; border: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { background: #f4f7f5; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; }
        .num { text-align: center; width: 48px; }
        .cond { font-weight: 700; }
        .cond-baik { color: #1f7a4a; } .cond-lecet { color: #9a6a12; } .cond-rusak, .cond-tidak_ada { color: #a3302a; }
        .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-top: 40px; text-align: center; }
        .signs .line { margin-top: 72px; border-top: 1px solid var(--ink); padding-top: 6px; font-weight: 700; }
        footer { margin-top: 32px; font-size: 12px; color: var(--muted); }
        /* Layar HP: dokumen disusun atas-bawah, tabel bisa digeser. */
        @media screen and (max-width: 640px) {
            body { font-size: 12.5px; }
            .toolbar { padding: 10px 12px; }
            .toolbar a, .toolbar button { padding: 8px 12px; white-space: nowrap; }
            .sheet { margin: 0; padding: 22px 16px; border: 0; border-radius: 0; }
            header.doc { flex-direction: column; }
            header.doc > div:last-child { text-align: left !important; }
            h1 { font-size: 18px; }
            dl { grid-template-columns: 1fr; gap: 2px; }
            dt { margin-top: 8px; font-size: 11.5px; }
            dd { overflow-wrap: anywhere; }
            table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .signs { gap: 16px; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; border: 0; border-radius: 0; padding: 0; max-width: none; }
            @page { size: A4; margin: 18mm; }
        }
    </style>
</head>

<body>
    @php
        $fmt = fn ($d, $f = 'd F Y') => $d ? \Carbon\Carbon::parse($d)->timezone('Asia/Jakarta')->locale('id')->translatedFormat($f) : '—';
        $labels = ['baik' => 'Baik', 'lecet' => 'Lecet', 'rusak' => 'Rusak', 'tidak_ada' => 'Tidak Ada'];
    @endphp

    <div class="toolbar">
        <a href="{{ $backUrl }}">← Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <main class="sheet">
        <header class="doc">
            <div>
                <p class="brand" style="margin:0">KosAudit • {{ $propertyName }}</p>
                <h1>Berita Acara Serah Terima (BAST) Check-in</h1>
                <p class="muted" style="margin:4px 0 0">{{ $propertyAddress }}</p>
            </div>
            <div style="text-align:right">
                <p class="muted" style="margin:0">Nomor dokumen</p>
                <p style="margin:0;font-weight:700">{{ $documentNo }}</p>
                <p class="muted" style="margin:4px 0 0">{{ $fmt($inspection->completed_at, 'd F Y, H:i') }} WIB</p>
            </div>
        </header>

        <p style="margin-top:20px">
            Pada tanggal <strong>{{ $fmt($inspection->completed_at) }}</strong> telah dilakukan serah terima kamar beserta inventarisnya
            dari pengelola kepada penghuni dengan kondisi sebagaimana tercatat di bawah ini.
        </p>

        <h2>Data Kontrak</h2>
        <dl>
            <dt>Kode kontrak</dt><dd>{{ $inspection->rental_code }}</dd>
            <dt>Kamar</dt><dd>Kamar {{ $inspection->room_number }} ({{ \App\Support\StatusLabel::roomType($inspection->room_type) }})</dd>
            <dt>Periode sewa</dt><dd>{{ $fmt($inspection->start_date) }} – {{ $fmt($inspection->end_date) }}</dd>
            <dt>Deposit</dt><dd>{{ \App\Support\StatusLabel::rupiah($inspection->deposit_amount) }}</dd>
            <dt>Penghuni</dt><dd>{{ $inspection->tenant_name }} • {{ $inspection->tenant_phone ?: $inspection->tenant_email }}</dd>
            <dt>Pengelola</dt><dd>{{ $inspection->owner_name }}</dd>
            <dt>Pemeriksa</dt><dd>{{ $inspection->inspector_name ?? $inspection->owner_name }}</dd>
        </dl>

        <h2>Kondisi Inventaris</h2>
        <table>
            <thead>
                <tr>
                    <th class="num">No</th>
                    <th>Item</th>
                    <th class="num">Jml</th>
                    <th>Kondisi</th>
                    <th>Catatan</th>
                    <th class="num">Foto</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                <tr>
                    <td class="num">{{ $item->sort_order }}</td>
                    <td>{{ $item->item_name_snapshot }}</td>
                    <td class="num">{{ $item->quantity_snapshot }}</td>
                    <td class="cond cond-{{ $item->condition }}">{{ $labels[$item->condition] ?? '—' }}</td>
                    <td>{{ $item->notes ?: '—' }}</td>
                    <td class="num">{{ $item->photo_count }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        @if ($inspection->notes)
        <h2>Catatan Umum</h2>
        <p>{{ $inspection->notes }}</p>
        @endif

        <div class="signs">
            <div>
                <p class="muted">Pihak yang menyerahkan</p>
                <p class="line">{{ $inspection->owner_name }}</p>
                <p class="muted">Pengelola</p>
            </div>
            <div>
                <p class="muted">Pihak yang menerima</p>
                <p class="line">{{ $inspection->tenant_name }}</p>
                <p class="muted">Penghuni</p>
            </div>
        </div>

        <footer>
            Dokumen ini dibuat otomatis oleh KosAudit dari hasil inspeksi Check-in final yang tersimpan dan tidak dapat diubah.
            Foto bukti tersimpan privat dan dapat dilihat oleh pengelola serta penghuni melalui aplikasi.
        </footer>
    </main>
</body>

</html>
