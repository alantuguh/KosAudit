@extends('layouts.glass')

@section('title', 'Pusat Bantuan')

@section('content')
@php
    $isOwner = auth()->user()->isOwner();

    $steps = $isOwner
        ? [
            ['meeting_room', 'Siapkan kamar & inventaris', 'Daftarkan kamar beserta item kondisinya di Data Kamar. Item ini menjadi acuan inspeksi.', route('kamar.index'), 'Data Kamar'],
            ['person_add', 'Undang penghuni', 'Penghuni menerima tautan aktivasi dan membuat kata sandi sendiri. Catat juga rekening pengembalian deposit.', route('penghuni.index'), 'Penghuni'],
            ['receipt_long', 'Buat kontrak sewa', 'Tentukan kamar, periode, dan nominal deposit. Kontrak berstatus Terjadwal sampai Check-in.', route('sewa.index'), 'Kontrak Sewa'],
            ['login', 'Inspeksi Check-in', 'Nilai setiap item pada hari masuk, lalu unggah foto bukti kondisi awal.', route('inspeksi.index'), 'Daftar Inspeksi'],
            ['logout', 'Inspeksi Check-out', 'Mulai pada atau setelah tanggal akhir sewa. Item Lecet, Rusak, atau Hilang wajib berfoto; Rusak/Hilang wajib bercatatan.', route('inspeksi.index'), 'Daftar Inspeksi'],
            ['inventory_2', 'Komparasi kondisi', 'Bandingkan Check-in dan Check-out per item beserta fotonya.', route('inspeksi.komparasi'), 'Komparasi Inspeksi'],
            ['account_balance_wallet', 'Audit & kembalikan deposit', 'Putuskan setiap temuan (dipotong, keausan wajar, atau tanpa potongan), kirim rincian, tanggapi keberatan, lalu catat transfer beserta buktinya.', route('deposit.perhitungan'), 'Audit Deposit'],
            ['summarize', 'Laporan & riwayat', 'Rekap deposit per periode (PDF/CSV) dan jejak seluruh aktivitas tersedia di menu Laporan Deposit dan Riwayat Aktivitas.', route('laporan.deposit'), 'Laporan Deposit'],
        ]
        : [
            ['gavel', 'Setujui kebijakan deposit', 'Baca dan setujui kebijakan deposit & kerusakan kontrak Anda di dashboard sebelum masa sewa.', route('portal.dashboard'), 'Dashboard'],
            ['person_pin', 'Pantau kontrak Anda', 'Dashboard menampilkan kamar, periode sewa, dan status inspeksi kontrak Anda.', route('portal.dashboard'), 'Dashboard'],
            ['fact_check', 'Lihat hasil inspeksi', 'Kondisi setiap barang saat Check-in dan Check-out tercatat beserta fotonya.', route('mobile.kondisi'), 'Kondisi Barang'],
            ['account_balance', 'Lengkapi rekening', 'Rekening dipakai pengelola saat mentransfer pengembalian deposit.', route('deposit.tenant.index') . '#rekening', 'Deposit Saya'],
            ['task_alt', 'Setujui atau ajukan keberatan', 'Periksa rincian potongan sebelum batas waktu respons. Tanyakan item lewat Diskusi item, lalu setujui atau ajukan keberatan dengan alasan dan foto.', route('deposit.tenant.index'), 'Deposit Saya'],
            ['payments', 'Terima pengembalian', 'Pengelola mentransfer dan mengunggah bukti transfer. Periksa buktinya, lalu tekan "Dana Sudah Saya Terima".', route('deposit.tenant.index'), 'Deposit Saya'],
        ];

    $faq = $isOwner
        ? [
            ['Mengapa tombol Check-out belum muncul?', 'Check-out hanya dapat dimulai untuk kontrak Aktif yang sudah Check-in, pada atau setelah tanggal akhir sewa.'],
            ['Apakah potongan dihitung otomatis?', 'Tidak. Setiap temuan yang memburuk harus Anda putuskan: dipotong (dengan alasan, nominal & foto), keausan wajar (Rp0), atau tanpa potongan. Item yang hilang wajib diverifikasi ulang terlebih dahulu.'],
            ['Apa arti SLA Deposit ' . $slaHours . ' jam?', 'Target waktu untuk setiap langkah Anda: menerbitkan rincian setelah Check-out, menanggapi keberatan, dan mencatat transfer setelah disetujui. Kasus yang melewati batas ditandai di sidebar.'],
            ['Bagaimana jika penghuni tidak merespons?', 'Rincian memiliki batas waktu respons (atur di Pengaturan Kebijakan). Pengingat dikirim otomatis; bila lewat batas, rincian dianggap disetujui atau dapat Anda perpanjang.'],
            ['Bagaimana jika ada salah input inspeksi?', 'Gunakan menu Koreksi di Daftar Inspeksi selama rincian deposit belum terbit. Nilai lama, alasan, dan pelaku koreksi tercatat.'],
            ['Bisakah rincian deposit diubah setelah dikirim?', 'Bisa melalui tanggapan atas keberatan penghuni. Setiap revisi tersimpan sebagai versi baru; versi lama tidak dihapus.'],
            ['Di mana foto bukti disimpan?', 'Di penyimpanan privat server, hanya dapat dibuka oleh Owner pemilik kontrak dan penghuninya.'],
        ]
        : [
            ['Kapan rincian deposit saya muncul?', 'Setelah pengelola menyelesaikan Check-out dan menerbitkan rincian potongan.'],
            ['Berapa lama waktu saya untuk merespons?', 'Batas waktu tampil di halaman rincian deposit. Pengingat dikirim sebelum batas; tanpa respons, rincian dianggap disetujui sesuai kebijakan kontrak.'],
            ['Bagaimana jika saya tidak setuju?', 'Pilih Ajukan Keberatan, tuliskan alasan (dan foto bila ada). Pengelola akan menanggapi dan dapat merevisi rincian.'],
            ['Apakah persetujuan bisa dibatalkan?', 'Tidak. Setelah disetujui, pengelola mentransfer sesuai nominal yang Anda setujui dan mengunggah bukti transfer untuk Anda periksa.'],
            ['Siapa yang bisa melihat foto kamar saya?', 'Hanya Anda dan pengelola kontrak Anda.'],
        ];
@endphp

<x-glass-page-header
    eyebrow="Pusat Bantuan"
    title="Panduan KosAudit"
    :description="$isOwner
        ? 'Alur kerja audit aset kamar dari kontrak hingga pengembalian deposit.'
        : 'Hak Anda dan langkah-langkah memantau kondisi kamar serta deposit.'" />

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

    <x-glass-card level="subtle" class="space-y-4 p-6 xl:col-span-2">
        <h2 class="ui-heading-md">Alur Kerja</h2>

        <ol class="ui-step-list">
            @foreach ($steps as $i => [$icon, $title, $text, $url, $cta])
            <li class="ui-inset flex items-start gap-4">
                <span class="ui-icon-tile ui-tone-brand">
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                </span>
                <div class="min-w-0 flex-1 space-y-1">
                    <p class="font-semibold">{{ $i + 1 }}. {{ $title }}</p>
                    <p class="ui-body-sm">{{ $text }}</p>
                </div>
                <a href="{{ $url }}" class="ui-link hidden whitespace-nowrap text-sm sm:inline">{{ $cta }} →</a>
            </li>
            @endforeach
        </ol>
    </x-glass-card>

    <div class="flex flex-col gap-6">
        @if (! $isOwner)
        <x-glass-card level="subtle" class="space-y-3 p-6">
            <h2 class="ui-heading-md">Kontak Pengelola</h2>
            @if ($manager)
            @php $wa = \App\Support\WhatsApp::link($manager->phone, 'Halo, saya penghuni ' . $propertyName . '.'); @endphp
            <div class="flex items-center gap-3">
                <x-glass-avatar :name="$manager->name" />
                <div class="min-w-0">
                    <p class="font-semibold">{{ $manager->name }}</p>
                    <p class="ui-caption">{{ $manager->phone ?: $manager->email }}</p>
                </div>
            </div>
            @if ($wa)
            <x-glass-button :href="$wa" variant="primary" target="_blank" rel="noopener noreferrer">
                <span class="material-symbols-outlined" aria-hidden="true">chat</span>
                Hubungi via WhatsApp
            </x-glass-button>
            @else
            <x-glass-button :href="'mailto:' . $manager->email" variant="secondary">
                <span class="material-symbols-outlined" aria-hidden="true">mail</span>
                Kirim Email
            </x-glass-button>
            @endif
            @else
            <p class="ui-body-sm">Kontak pengelola tampil setelah Anda memiliki kontrak sewa.</p>
            @endif
        </x-glass-card>
        @endif

        <x-glass-card level="subtle" id="hak-penghuni" class="space-y-3 p-6">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">menu_book</span>
                <h2 class="ui-heading-md">Pedoman Hak Penghuni</h2>
            </div>
            <ul class="ui-body-sm list-disc space-y-2 pl-5">
                <li>Keausan wajar akibat pemakaian normal (cat memudar, lantai sedikit kusam) <strong>tidak</strong> boleh dibebankan ke deposit.</li>
                <li>Setiap potongan wajib memiliki alasan tertulis dan foto bukti Check-out pada item terkait.</li>
                <li>Potongan tidak boleh melebihi estimasi biaya perbaikan maupun nilai deposit.</li>
                <li>Penghuni berhak mengajukan keberatan sebelum menyetujui; setiap revisi tersimpan.</li>
                <li>Barang yang tidak ditemukan saat Check-out wajib diverifikasi ulang sebelum dianggap hilang.</li>
                <li>Pengembalian ditransfer ke rekening yang tercatat setelah penghuni menyetujui rincian, disertai bukti transfer.</li>
            </ul>
        </x-glass-card>
    </div>
</div>

<x-glass-card level="subtle" class="space-y-3 p-6">
    <h2 class="ui-heading-md">Pertanyaan Umum</h2>
    <div class="flex flex-col gap-2">
        @foreach ($faq as [$question, $answer])
        <details class="ui-inset ui-faq">
            <summary class="font-semibold">{{ $question }}</summary>
            <p class="ui-body-sm mt-2">{{ $answer }}</p>
        </details>
        @endforeach
    </div>
</x-glass-card>
@endsection
