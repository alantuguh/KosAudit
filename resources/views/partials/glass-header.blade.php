{{-- Header klasik: tombol navigasi di kiri, menu akun (avatar + panah) di kanan --}}
<header class="ui-glass ui-glass-subtle ui-header">
    <div class="ui-header-inner">

        {{-- Mobile: buka drawer • Desktop: ciutkan / lebarkan sidebar --}}
        <button
            type="button"
            class="ui-icon-btn ui-sidebar-toggle"
            data-sidebar-toggle
            aria-controls="app-sidebar"
            aria-label="Tampilkan atau sembunyikan navigasi"
            title="Navigasi">
            <span class="material-symbols-outlined" aria-hidden="true">menu</span>
        </button>

        <x-glass-account-menu />

    </div>
</header>
