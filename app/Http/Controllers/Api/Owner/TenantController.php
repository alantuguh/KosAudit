<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use App\Http\Requests\Tenant\UpdateTenantRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TenantInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantController extends Controller
{
    use ResolvesPerPage;

    /**
     * GET /api/owner/tenants
     *
     * Menampilkan daftar akun dengan role Tenant.
     */
    public function index(
        Request $request
    ): AnonymousResourceCollection {
        $search = $request->input('search');

        $tenants = User::tenants()
            ->when(
                $request->filled('search'),
                function ($query) use ($search): void {
                    $query->where(
                        function ($q) use ($search): void {
                            $q->where(
                                'name',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'email',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'phone',
                                'like',
                                "%{$search}%"
                            );
                        }
                    );
                }
            )
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return UserResource::collection($tenants);
    }

    /**
     * POST /api/owner/tenants
     *
     * Membuat akun melalui undangan aktivasi.
     */
    public function store(
        RegisterTenantRequest $request,
        TenantInvitationService $service
    ): JsonResponse {
        $tenant = $service->inviteNewTenant(
            $request->user(),
            $request->validated()
        );

        return (new UserResource($tenant))
            ->additional([
                'message' =>
                    'Akun penghuni berhasil dibuat. '
                    . 'Undangan aktivasi telah diproses.',
            ])
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    /**
     * GET /api/owner/tenants/{tenant}
     *
     * Hanya akun dengan role Tenant yang boleh
     * diakses melalui endpoint ini.
     */
    public function show(User $tenant): UserResource
    {
        $this->ensureTenant($tenant);

        return new UserResource($tenant);
    }

    /**
     * PUT/PATCH /api/owner/tenants/{tenant}
     *
     * Memperbarui data penghuni secara transaksional.
     */
    public function update(
        UpdateTenantRequest $request,
        User $tenant
    ): UserResource {
        $this->ensureTenant($tenant);

        $data = $request->safe()->only([
            'name',
            'email',
            'phone',
            'password',
        ]);

        // Password kosong bukan perintah
        // untuk mengosongkan password akun.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $updatedTenant = DB::transaction(
            function () use ($tenant, $data): User {

                // Kunci baris untuk mencegah dua
                // proses Update bersamaan.
                $lockedTenant = User::query()
                    ->lockForUpdate()
                    ->findOrFail($tenant->getKey());

                // Validasi ulang setelah lock.
                $this->ensureTenant($lockedTenant);

                $lockedTenant->update($data);

                // Jika password berubah,
                // cabut token API sebelumnya.
                if (array_key_exists('password', $data)) {
                    $lockedTenant->tokens()->delete();
                }

                return $lockedTenant;
            },
            attempts: 3
        );

        return (new UserResource(
            $updatedTenant->refresh()
        ))->additional([
            'message' =>
                'Data penghuni berhasil diperbarui.',
        ]);
    }

    /**
     * DELETE /api/owner/tenants/{tenant}
     *
     * Kebijakan:
     * 1. Target wajib ber-role Tenant.
     * 2. Akun dengan riwayat kontrak tidak
     *    boleh dihapus melalui CRUD biasa.
     * 3. Akun tanpa kontrak di-soft delete.
     * 4. Token API dicabut.
     */
    public function destroy(
        User $tenant
    ): JsonResponse {
        $this->ensureTenant($tenant);

        DB::transaction(
            function () use ($tenant): void {

                // Kunci akun sebelum pemeriksaan.
                $lockedTenant = User::query()
                    ->lockForUpdate()
                    ->findOrFail($tenant->getKey());

                $this->ensureTenant($lockedTenant);

                // Query database langsung sengaja
                // digunakan agar seluruh kontrak,
                // termasuk yang soft deleted,
                // tetap diperhitungkan.
                $hasRentalHistory = DB::table('rentals')
                    ->where(
                        'tenant_id',
                        $lockedTenant->getKey()
                    )
                    ->exists();

                if ($hasRentalHistory) {
                    throw ValidationException::withMessages([
                        'tenant' =>
                            'Akun penghuni mempunyai '
                            . 'riwayat kontrak sewa. '
                            . 'Akun tidak dapat dihapus '
                            . 'untuk menjaga integritas '
                            . 'data inspeksi dan deposit.',
                    ]);
                }

                // Token baru dicabut setelah
                // seluruh validasi lulus.
                $lockedTenant->tokens()->delete();

                // User memakai SoftDeletes.
                // Tidak menggunakan forceDelete().
                $lockedTenant->delete();
            },
            attempts: 3
        );

        return response()->json([
            'message' =>
                'Akun penghuni berhasil diarsipkan.',
        ]);
    }

    /**
     * Memastikan target benar-benar Tenant.
     *
     * Mencegah endpoint Penghuni digunakan
     * untuk melihat, mengubah, atau
     * menghapus akun Owner.
     */
    private function ensureTenant(User $tenant): void
    {
        abort_unless($tenant->isTenant(), 404);
    }
}
