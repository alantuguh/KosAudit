{{--
    Diskusi/klarifikasi per item deposit.
    Props: $case, $sortOrder, $itemName, $messages (Collection), $canPost (bool)
--}}
@php
    $messages = $messages ?? collect();
    $me = auth()->id();
@endphp
<details class="ui-disclosure mt-2" id="diskusi-{{ $sortOrder }}" @if ($messages->isNotEmpty() || (string) old('sort_order') === (string) $sortOrder) open @endif>
    <summary>
        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">forum</span>
        Diskusi item{{ $messages->isNotEmpty() ? ' (' . $messages->count() . ')' : '' }}
    </summary>

    <div class="ui-thread">
        @forelse ($messages as $m)
        <div class="ui-thread-msg" @if ((int) $m->user_id === (int) $me) data-mine @endif>
            <span class="ui-thread-meta">
                {{ $m->author_role === 'owner' ? 'Pengelola' : 'Penghuni' }} • {{ $m->author }} •
                {{ \Carbon\Carbon::parse($m->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M H:i') }}
            </span>
            <span class="whitespace-pre-line">{{ $m->body }}</span>
        </div>
        @empty
        <p class="ui-caption">Belum ada diskusi. Gunakan kolom ini untuk menanyakan atau menjelaskan item {{ $itemName }} secara spesifik.</p>
        @endforelse

        @if ($canPost)
        <form method="POST" action="{{ route('deposit.comment.store', ['case' => $case->id]) }}" class="ui-thread-form mt-1" data-submit-once>
            @csrf
            <input type="hidden" name="sort_order" value="{{ $sortOrder }}">
            <textarea name="body" rows="2" minlength="3" maxlength="1500" required class="ui-textarea" aria-label="Pesan diskusi {{ $itemName }}"
                placeholder="Tulis pertanyaan atau penjelasan tentang {{ $itemName }}…">{{ (string) old('sort_order') === (string) $sortOrder ? old('body') : '' }}</textarea>
            <x-glass-button type="submit" variant="secondary" :block="false" aria-label="Kirim pesan">
                <span class="material-symbols-outlined" aria-hidden="true">send</span>
            </x-glass-button>
        </form>
        @if ((string) old('sort_order') === (string) $sortOrder)
            @error('body')<p class="ui-caption ui-text-danger">{{ $message }}</p>@enderror
        @endif
        @endif
    </div>
</details>
