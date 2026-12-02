@extends('final-ui.mobile.layout')
@section('title', 'Kondisi Kamar')
@section('screen')
<section class="card"><p class="eyebrow">Audit Kondisi Kamar</p><h1>Hasil Inspeksi</h1><p class="muted">Hanya pemeriksaan final dari kontrak Anda. Catatan dan foto bersifat privat.</p></section>
@if(!$rental)
<section class="card"><div class="empty">Belum ada kontrak untuk ditampilkan.</div></section>
@else
<section class="card"><h2>Kamar {{ $rental->room_number }}</h2><p class="muted">{{ $rental->rental_code }}</p><div class="row"><span>Check-in</span><strong>{{ $checkIn ? 'Selesai' : 'Belum final' }}</strong></div><div class="row"><span>Check-out</span><strong>{{ $checkOut ? 'Selesai' : 'Belum final' }}</strong></div></section>
@foreach(['Check-in'=>$checkIn,'Check-out'=>$checkOut] as $label=>$inspection)
    <section class="card"><h2>{{ $label }} — Kondisi Barang</h2>
        @if($inspection)
            @foreach($items->get($inspection->id, collect()) as $item)
                <div class="item"><h3>{{ $item->item_name_snapshot }}</h3><span class="tag">{{ match($item->condition){'baik'=>'Baik','lecet'=>'Lecet','rusak'=>'Rusak','tidak_ada'=>'Tidak Ada',default=>'Belum Dinilai'} }}</span><p class="muted">Jumlah: {{ $item->quantity_snapshot }}</p>@if($item->notes)<p>{{ $item->notes }}</p>@endif
                    @php $itemPhotos = $photos->where('inspection_item_id', $item->id); @endphp
                    @if($itemPhotos->isNotEmpty())
                        <div class="photos">@foreach($itemPhotos as $photo)
                            <figure><a href="{{ route('portal.inspection.photo', ['photo'=>$photo->id]) }}" target="_blank" rel="noopener noreferrer"><img src="{{ route('portal.inspection.photo', ['photo'=>$photo->id]) }}" alt="Bukti foto {{ $item->item_name_snapshot }} pada {{ $label }}" loading="lazy"></a><figcaption>Foto {{ $item->item_name_snapshot }}</figcaption></figure>
                        @endforeach</div>
                    @endif
                </div>
            @endforeach
        @else<div class="empty">{{ $label }} belum final. Belum tersedia data kondisi yang dapat dilihat.</div>@endif
    </section>
@endforeach
@endif
@endsection
