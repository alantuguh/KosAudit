@include('errors.layout', [
    'code' => 500,
    'icon' => 'error',
    'title' => 'Terjadi kendala pada sistem',
    'message' => 'Permintaan tidak dapat diproses saat ini. Coba muat ulang halaman beberapa saat lagi.',
])
