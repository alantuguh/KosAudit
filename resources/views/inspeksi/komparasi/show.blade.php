@extends('layouts.glass')

@section('title', 'Hasil Komparasi Inspeksi')

@section('content')
@php
    $resultLabels = [
        'tetap' => 'Tetap',
        'membaik' => 'Membaik',
        'memburuk' => 'Memburuk',
        'perlu_verifikasi' => 'Perlu Verifikasi',
    ];
    $resultColors = [
        'tetap' => 'text-emerald-200',
        'membaik' => 'text-sky-200',
        'memburuk' => 'text-amber-200',
        'perlu_verifikasi' => 'text-rose-200',
    ];
    $dateId = fn ($date) => $date
        ? \Carbon\Carbon::parse($date)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y H:i') . ' WIB'
        : '—';
@endphp

<x-glass-page-header
    eyebrow="Tahap 10 • Audit Kondisi"
    title="Hasil Komparasi"
    description="Perbandingan snapshot final, catatan, dan foto bukti Check-in serta Check-out." />

<x-glass-card level="subtle" class="p-6 space-y-4">
    <h2 class="ui-heading-md">Kontrak & Riwayat Inspeksi</h2>
    <dl class="ui-dl">
        <div><dt>Kode kontrak</dt><dd class="ui-num">{{ $rental->rental_code }}</dd></div>
        <div><dt>Penghuni</dt><dd>{{ $tenant->name }}</dd></div>
        <div><dt>Kamar</dt><dd>{{ $room->room_number }}</dd></div>
        <div><dt>Check-in final</dt><dd>{{ $dateId($checkIn->completed_at) }}</dd></div>
        <div><dt>Check-out final</dt><dd>{{ $dateId($checkOut->completed_at) }}</dd></div>
    </dl>
    <p class="ui-caption">Hasil otomatis bukan penetapan kesalahan Penghuni. Potongan deposit dan sanggahan diproses pada Tahap 11.</p>
    <x-glass-button :href="route('inspeksi.komparasi')" variant="secondary" :block="false">Kembali ke Daftar Komparasi</x-glass-button>
</x-glass-card>

<x-glass-card level="subtle" class="p-6 space-y-4 mt-6">
    <h2 class="ui-heading-md">Ringkasan {{ $totals['total'] }} Item</h2>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach (['tetap' => 'Tetap', 'membaik' => 'Membaik', 'memburuk' => 'Memburuk', 'perlu_verifikasi' => 'Perlu Verifikasi'] as $key => $label)
            <div class="ui-inset p-4 space-y-1">
                <p class="ui-caption">{{ $label }}</p>
                <p class="text-2xl font-bold ui-num">{{ $totals[$key] }}</p>
            </div>
        @endforeach
    </div>
    @if ($totals['perlu_verifikasi'] > 0)
        <div class="ui-inset p-4" role="alert">
            <p class="font-semibold">Ada snapshot yang perlu diverifikasi.</p>
            <p class="ui-caption">Terdapat perbedaan identitas, jumlah, atau kelengkapan data item. Jangan menarik kesimpulan sebelum memeriksa data sumber.</p>
        </div>
    @endif
</x-glass-card>

<section class="space-y-4 mt-6" aria-labelledby="compare-items-title">
    <h2 id="compare-items-title" class="ui-heading-md">Detail Per Item</h2>
    @foreach ($rows as $row)
        <x-glass-card level="subtle" class="p-6 space-y-4">
            <div class="flex flex-wrap justify-between items-start gap-3">
                <div>
                    <h3 class="font-semibold">{{ $row['sort_order'] }}. {{ $row['item_name'] }}</h3>
                    <p class="ui-caption">Jumlah snapshot: {{ $row['quantity'] ?? '—' }}</p>
                </div>
                <strong class="{{ $resultColors[$row['result']] ?? '' }}">{{ $resultLabels[$row['result']] ?? 'Perlu Verifikasi' }}</strong>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div class="ui-inset p-4 space-y-3">
                    <div>
                        <p class="ui-caption">Kondisi Check-in</p>
                        <p class="font-semibold">{{ $row['initial_condition'] }}</p>
                        @if ($row['initial_notes'])
                            <p class="text-sm mt-1 whitespace-pre-line">{{ $row['initial_notes'] }}</p>
                        @endif
                    </div>
                    <div>
                        <p class="ui-caption">Foto bukti awal ({{ $row['initial_photos']->count() }})</p>
                        @if ($row['initial_photos']->isEmpty())
                            <p class="ui-caption">Belum ada foto</p>
                        @else
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 mt-2">
                                @foreach ($row['initial_photos'] as $photo)
                                    @php $url = route('inspeksi.evidence.image', ['inspection' => $checkIn->id, 'photo' => $photo->id]); @endphp
                                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="Buka foto Check-in {{ $row['item_name'] }}">
                                        <img src="{{ $url }}" loading="lazy" alt="Foto awal {{ $row['item_name'] }}" class="w-full aspect-square object-cover rounded-lg">
                                        <span class="ui-caption">Diunggah {{ $dateId($photo->created_at) }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
                <div class="ui-inset p-4 space-y-3">
                    <div>
                        <p class="ui-caption">Kondisi Check-out</p>
                        <p class="font-semibold">{{ $row['final_condition'] }}</p>
                        @if ($row['final_notes'])
                            <p class="text-sm mt-1 whitespace-pre-line">{{ $row['final_notes'] }}</p>
                        @endif
                    </div>
                    <div>
                        <p class="ui-caption">Foto bukti akhir ({{ $row['final_photos']->count() }})</p>
                        @if ($row['final_photos']->isEmpty())
                            <p class="ui-caption">Belum ada foto</p>
                        @else
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 mt-2">
                                @foreach ($row['final_photos'] as $photo)
                                    @php $url = route('inspeksi.checkout.photo.image', ['rental' => $rental->id, 'photo' => $photo->id]); @endphp
                                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="Buka foto Check-out {{ $row['item_name'] }}">
                                        <img src="{{ $url }}" loading="lazy" alt="Foto akhir {{ $row['item_name'] }}" class="w-full aspect-square object-cover rounded-lg">
                                        <span class="ui-caption">Diunggah {{ $dateId($photo->created_at) }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            @unless ($row['snapshot_valid'])
                <div class="ui-inset p-3" role="alert">
                    <p class="text-sm font-semibold">Snapshot item tidak cocok antara Check-in dan Check-out; perlu pemeriksaan manual.</p>
                </div>
            @endunless
        </x-glass-card>
    @endforeach
</section>
@endsection
