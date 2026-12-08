<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateTenantRequest;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Detail, ubah, dan arsip akun Penghuni dari panel Owner.
 *
 * Daftar dan undangan penghuni tetap di FinalOwnerUiController
 * dan WorkspaceController. Parameter {tenant} di-resolve oleh
 * Route::bind (routes/api.php) sehingga hanya user ber-role tenant
 * yang dapat dibuka; ID milik Owner menghasilkan 404.
 */
final class TenantController extends Controller
{
    /**
     * GET /penghuni/{tenant}
     */
    public function show(Request $request, User $tenant): View
    {
        $this->ensureTenant($tenant);

        // Hanya kontrak dengan Owner yang sedang login.
        $rentals = Rental::query()
            ->with(['room' => fn ($query) => $query->withTrashed()])
            ->where('owner_id', $request->user()->id)
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('id')
            ->get();

        $latestInvitation = $tenant->tenantInvitations()
            ->latest('id')
            ->first(['id', 'expires_at', 'used_at', 'revoked_at', 'created_at']);

        $hasRentalHistory = DB::table('rentals')
            ->where('tenant_id', $tenant->id)
            ->exists();

        return view('final-ui.owner.penghuni.show', compact(
            'tenant',
            'rentals',
            'latestInvitation',
            'hasRentalHistory'
        ));
    }

    /**
     * GET /penghuni/{tenant}/edit
     */
    public function edit(User $tenant): View
    {
        $this->ensureTenant($tenant);

        return view('final-ui.owner.penghuni.edit', compact('tenant'));
    }

    /**
     * PUT /penghuni/{tenant}
     *
     * Kata sandi tidak diubah dari web: Penghuni membuatnya
     * sendiri melalui tautan aktivasi.
     */
    public function update(UpdateTenantRequest $request, User $tenant): RedirectResponse
    {
        $this->ensureTenant($tenant);

        $data = $request->safe()->only(['name', 'email', 'phone']);

        DB::transaction(function () use ($tenant, $data): void {
            $locked = User::query()
                ->lockForUpdate()
                ->findOrFail($tenant->getKey());

            $this->ensureTenant($locked);

            $locked->update($data);
        }, attempts: 3);

        $message = 'Data penghuni '.($data['name'] ?? $tenant->name).' berhasil diperbarui.';
        $emailChanged = isset($data['email']) && $data['email'] !== $tenant->email;
        if (! $tenant->isActivated() && $emailChanged) {
            $message .= ' Email berubah: kirim ulang undangan agar tautan aktivasi diterima di alamat baru.';
        }

        return redirect()
            ->route('penghuni.show', $tenant)
            ->with('success', $message);
    }

    /**
     * DELETE /penghuni/{tenant}
     *
     * Kebijakan sama dengan API Owner:
     * akun yang memiliki riwayat kontrak tidak dapat dihapus,
     * akun tanpa kontrak di-soft delete dan undangannya dicabut.
     */
    public function destroy(User $tenant): RedirectResponse
    {
        $this->ensureTenant($tenant);

        DB::transaction(function () use ($tenant): void {
            $locked = User::query()
                ->lockForUpdate()
                ->findOrFail($tenant->getKey());

            $this->ensureTenant($locked);

            $hasRentalHistory = DB::table('rentals')
                ->where('tenant_id', $locked->getKey())
                ->exists();

            if ($hasRentalHistory) {
                throw ValidationException::withMessages([
                    'tenant' => 'Akun penghuni mempunyai riwayat kontrak sewa. '
                        .'Akun tidak dapat dihapus untuk menjaga integritas data inspeksi dan deposit.',
                ]);
            }

            // Undangan yang belum dipakai tidak boleh lagi digunakan.
            $locked->tenantInvitations()
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $locked->tokens()->delete();
            $locked->delete();
        }, attempts: 3);

        return redirect()
            ->route('penghuni.index')
            ->with('success', 'Akun penghuni '.$tenant->name.' berhasil diarsipkan.');
    }

    private function ensureTenant(User $user): void
    {
        abort_unless($user->isTenant(), 404);
    }
}
