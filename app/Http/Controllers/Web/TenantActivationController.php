<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\TenantInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class TenantActivationController extends Controller
{
    /**
     * GET /aktivasi-penghuni/{token}
     */
    public function show(
        string $token,
        TenantInvitationService $service
    ): View {
        abort_unless($service->isValid($token), 404);

        return view('auth.activate-tenant', [
            'token' => $token,
        ]);
    }

    /**
     * POST /aktivasi-penghuni/{token}
     */
    public function store(
        Request $request,
        string $token,
        TenantInvitationService $service
    ): RedirectResponse {
        $validated = $request->validate([
            'password' => [
                'required',
                'confirmed',
                Password::min(8),
            ],
        ]);

        $service->activate(
            $token,
            $validated['password']
        );

        return redirect()
            ->route('login')
            ->with(
                'success',
                'Akun berhasil diaktifkan. Silakan login.'
            );
    }
}
