<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Profil Saya: setiap pengguna (Owner & Penghuni) hanya mengelola akunnya sendiri.
 * Tidak ada parameter ID di route, sehingga tidak mungkin mengubah akun orang lain.
 */
final class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profil.edit', [
            'user' => $request->user(),
            'mobile' => $request->user()->isTenant() && $request->boolean('m'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Nomor HP Penghuni wajib (dipakai Owner untuk WhatsApp); Owner boleh mengosongkan.
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => [$user->isTenant() ? 'required' : 'nullable', 'string', 'regex:' . RegisterTenantRequest::PHONE_REGEX],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Format nomor HP tidak valid. Contoh: 081234567890.',
        ]);

        $user->forceFill([
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ?: null,
        ])->save();

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'current_password.current_password' => 'Password lama tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
        ]);

        // Password di-hash otomatis oleh cast "hashed" pada model User.
        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Keluarkan sesi di perangkat lain dan cabut token API; perangkat ini tetap masuk.
        $request->session()->regenerate();
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        $user->tokens()->delete();

        return back()->with('success', 'Password berhasil diganti. Sesi di perangkat lain telah dikeluarkan.');
    }
}
