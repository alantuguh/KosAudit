@include('errors.layout', [
    'code' => 403,
    'icon' => 'lock',
    'title' => 'Halaman ini bukan untuk akun Anda',
    'message' => 'Halaman yang dibuka hanya dapat diakses oleh peran lain atau bukan milik akun ini, misalnya halaman Pemilik dibuka dengan akun Penghuni. Data tetap aman; silakan kembali ke beranda Anda atau masuk dengan akun yang sesuai.',
])
