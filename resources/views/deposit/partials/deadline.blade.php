{{-- Batas waktu respons Penghuni. Props: $case --}}
@if (($case->status ?? null) === 'awaiting_tenant' && ! empty($case->response_due_at))
@php
    $due = \Carbon\CarbonImmutable::parse($case->response_due_at);
    $late = now()->gte($due);
    $hoursLeft = max(0, (int) floor(now()->diffInMinutes($due, false) / 60));
    $left = $late ? 'batas waktu terlewati' : ($hoursLeft >= 24 ? 'sisa ' . intdiv($hoursLeft, 24) . ' hari ' . ($hoursLeft % 24) . ' jam' : 'sisa ' . $hoursLeft . ' jam');
@endphp
<span class="ui-deadline" @if ($late || $hoursLeft < 24) data-tone="danger" @endif>
    <span class="material-symbols-outlined" aria-hidden="true">timer</span>
    Batas respons {{ $due->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB • {{ $left }}
</span>
@endif
