
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Aktivasi KosAudit</title>
</head>
<body style="font-family:Arial,sans-serif;line-height:1.6">
    <h2>Undangan Aktivasi KosAudit</h2>

    <p>Halo, {{ $tenantName }}.</p>

    <p>
        Pemilik kos telah mendaftarkan akun Anda
        pada aplikasi KosAudit.
    </p>

    <p>
        Klik tautan berikut untuk membuat password
        dan mengaktifkan akun:
    </p>

    <p>
        <a href="{{ $activationUrl }}">
            Aktifkan Akun KosAudit
        </a>
    </p>

    <p>
        Tautan ini berlaku selama 48 jam
        dan hanya dapat digunakan satu kali.
    </p>

    <p>
        Jika Anda tidak merasa didaftarkan,
        abaikan email ini.
    </p>
</body>
</html>
