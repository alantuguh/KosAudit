{{-- Penanda jenis inspeksi (Check-in / Check-out) bergaya segmented klasik. --}}
<div class="ui-segment ui-type-switch" role="group" aria-label="Jenis inspeksi">
    @foreach (['check_in' => ['login', 'Check-in'], 'check_out' => ['logout', 'Check-out']] as $value => [$icon, $label])
    <span class="ui-segment-item">
        <span @class(['ui-segment-option', 'is-active' => $type === $value]) @if ($type === $value) aria-current="step" @endif>
            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
            {{ $label }}
        </span>
    </span>
    @endforeach
</div>
