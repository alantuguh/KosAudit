{{--
    Riwayat revisi deposit yang transparan: nominal, perubahan per item, alasan, keberatan & tanggapan.
    Props: $versions (asc), $disputes (Collection), $forTenant (bool)
--}}
@php
    use App\Support\StatusLabel;
    $rupiah = fn ($v) => StatusLabel::rupiah((int) $v);
    $byRevision = $disputes->keyBy('revision_no');
    $prevItems = collect();
    $prev = null;
@endphp
<ol class="ui-timeline">
    @foreach ($versions as $v)
    @php
        $items = collect(json_decode($v->snapshot, true) ?: [])->keyBy('item');
        $delta = $prev ? (int) $v->deduction_total - (int) $prev->deduction_total : 0;
        $changes = collect();
        if ($prev) {
            foreach ($items as $name => $it) {
                $old = $prevItems->get($name);
                if ($old === null) {
                    $changes->push("{$name}: item baru, " . StatusLabel::decision($it['decision']) . ' ' . $rupiah($it['amount']));
                } elseif ((int) $old['amount'] !== (int) $it['amount'] || $old['decision'] !== $it['decision']) {
                    $changes->push("{$name}: " . StatusLabel::decision($old['decision']) . ' ' . $rupiah($old['amount']) . ' → ' . StatusLabel::decision($it['decision']) . ' ' . $rupiah($it['amount']));
                }
            }
            foreach ($prevItems as $name => $old) {
                if (! $items->has($name)) {
                    $changes->push("{$name}: dihapus dari rincian (sebelumnya " . $rupiah($old['amount']) . ')');
                }
            }
        }
        $d = $byRevision->get($v->revision_no);
    @endphp
    <li>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="font-semibold">Revisi {{ $v->revision_no }} diterbitkan</p>
            <p class="ui-caption">{{ \Carbon\Carbon::parse($v->published_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB</p>
        </div>
        <p class="ui-body-sm mt-1">
            Deposit {{ $rupiah($v->deposit_amount) }} • Potongan {{ $rupiah($v->deduction_total) }} •
            <strong>Kembali {{ $rupiah($v->refund_amount) }}</strong>
            @if ($prev && $delta !== 0)
                <span class="{{ $delta > 0 ? 'ui-diff-up' : 'ui-diff-down' }}">({{ $delta > 0 ? 'potongan naik ' : 'potongan turun ' }}{{ $rupiah(abs($delta)) }})</span>
            @elseif ($prev)
                <span class="ui-caption">(total tidak berubah)</span>
            @endif
        </p>
        @if ($changes->isNotEmpty())
        <ul class="ui-caption mt-1 list-disc pl-5">
            @foreach ($changes as $c)<li>{{ $c }}</li>@endforeach
        </ul>
        @endif
        @if ($items->where('decision', 'charged')->isNotEmpty())
        <details class="ui-disclosure mt-1">
            <summary><span class="material-symbols-outlined text-[18px]" aria-hidden="true">list</span>Alasan potongan revisi ini</summary>
            <ul class="ui-caption list-disc pl-5">
                @foreach ($items->where('decision', 'charged') as $name => $it)
                <li><strong>{{ $name }}</strong> {{ $rupiah($it['amount']) }} — {{ $it['reason'] ?? '—' }}</li>
                @endforeach
            </ul>
        </details>
        @endif
    </li>
    @if ($d)
    <li data-tone="danger">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="font-semibold">{{ $forTenant ? 'Anda mengajukan keberatan' : 'Penghuni mengajukan keberatan' }} (Revisi {{ $d->revision_no }})</p>
            <p class="ui-caption">{{ \Carbon\Carbon::parse($d->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB</p>
        </div>
        <p class="ui-body-sm ui-quote mt-1 whitespace-pre-line">“{{ $d->reason }}”</p>
        @if (! empty($d->finding_ids))
            @php $names = collect(json_decode($v->snapshot, true) ?: [])->whereIn('finding_id', json_decode($d->finding_ids, true) ?: [])->pluck('item'); @endphp
            @if ($names->isNotEmpty())<p class="ui-caption mt-1">Item yang dikeberatkan: {{ $names->join(', ') }}</p>@endif
        @endif
        @if ($d->owner_response)
        <div class="ui-inset mt-2 space-y-1">
            <p class="ui-eyebrow">Tanggapan Pengelola • {{ \Carbon\Carbon::parse($d->responded_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</p>
            <p class="ui-body-sm whitespace-pre-line">{{ $d->owner_response }}</p>
        </div>
        @else
        <p class="ui-caption mt-1">Menunggu tanggapan pengelola.</p>
        @endif
    </li>
    @endif
    @php $prevItems = $items; $prev = $v; @endphp
    @endforeach
</ol>
