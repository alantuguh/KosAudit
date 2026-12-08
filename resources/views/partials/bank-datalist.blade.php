{{-- Saran nama bank untuk input rekening (bebas diketik). --}}
<datalist id="bank-list">
    @foreach (['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'BTN', 'Bank Jateng', 'SeaBank', 'Bank Jago', 'GoPay', 'OVO', 'DANA'] as $bank)
    <option value="{{ $bank }}"></option>
    @endforeach
</datalist>
