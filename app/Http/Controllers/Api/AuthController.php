<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterTenantRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TenantInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/auth/login
     *
     * Login API menggunakan email dan password.
     * Akun harus sudah menyelesaikan aktivasi.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        /*
         * Gunakan pesan error yang sama untuk:
         * - Email tidak ditemukan
         * - Password salah
         * - Akun belum aktif
         *
         * Hal ini mengurangi risiko enumerasi akun.
         */
        if (
            ! $user ||
            ! Hash::check(
                $validated['password'],
                $user->password
            ) ||
            ! $user->isActivated()
        ) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah.',
            ]);
        }

        /*
         * Buat token Sanctum hanya setelah
         * semua pemeriksaan berhasil.
         */
        $token = $user->createToken(
            $validated['device_name'] ?? 'api'
        )->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * POST /api/auth/register
     *
     * Hanya Owner yang boleh mendaftarkan
     * akun Penghuni baru.
     *
     * Password tidak ditentukan Owner.
     * Sistem akan membuat undangan aktivasi.
     */
    public function register(
        RegisterTenantRequest $request,
        TenantInvitationService $service
    ): JsonResponse {
        $user = $service->inviteNewTenant(
            $request->user(),
            $request->validated()
        );

        return (new UserResource($user))
            ->additional([
                'message' =>
                    'Akun Penghuni berhasil dibuat. '
                    . 'Undangan aktivasi telah diproses.',
            ])
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    /**
     * POST /api/auth/logout
     *
     * Mencabut token Sanctum yang digunakan
     * pada permintaan saat ini.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * GET /api/auth/me
     *
     * Menampilkan informasi akun
     * yang sedang terautentikasi.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
