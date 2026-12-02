<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TenantInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantInvitationController extends Controller
{
    public function resend(
        Request $request,
        User $tenant,
        TenantInvitationService $service
    ): RedirectResponse {
        $service->resend($request->user(), $tenant);

        return redirect()
            ->route('penghuni.index')
            ->with('invitation_success', 'Undangan aktivasi pengganti berhasil diproses. Tautan sebelumnya telah dicabut.');
    }
}
