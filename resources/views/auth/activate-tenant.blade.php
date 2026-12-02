<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="referrer" content="no-referrer">

    <title>Aktivasi Akun – KosAudit</title>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])
</head>

<body class="min-h-screen antialiased"
      style="background:#18372d;color:#f5f5ef;">

    <main class="mx-auto flex min-h-screen
                 max-w-lg items-center px-5 py-10">

        <section class="w-full rounded-2xl
                        border border-white/20
                        bg-white/10 p-8 shadow-xl">

            <p class="mb-2 text-sm font-semibold">
                KosAudit
            </p>

            <h1 class="mb-3 text-2xl font-bold">
                Aktifkan Akun Penghuni
            </h1>

            <p class="mb-6 text-sm text-white/80">
                Buat password pribadi untuk mulai
                menggunakan Portal Penghuni.
            </p>

            <form
                method="POST"
                action="{{ route('tenant.activation.store', ['token' => $token]) }}"
                class="space-y-5">

                @csrf

                <div>
                    <label for="password"
                           class="mb-2 block text-sm font-medium">
                        Password Baru
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3 text-slate-900">

                    @error('password')
                        <p class="mt-2 text-sm text-red-200">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation"
                           class="mb-2 block text-sm font-medium">
                        Konfirmasi Password
                    </label>

                    <input
                        type="password"
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3 text-slate-900">
                </div>

                <button
                    type="submit"
                    class="w-full rounded-xl px-4 py-3
                           font-semibold text-white"
                    style="background:#28754d;">
                    Aktifkan Akun
                </button>

            </form>

            <p class="mt-6 text-sm text-white/70">
                Sudah punya akun?
                <a href="{{ route('login') }}"
                   class="font-semibold underline">
                    Masuk ke KosAudit
                </a>
            </p>

        </section>
    </main>

</body>
</html>
