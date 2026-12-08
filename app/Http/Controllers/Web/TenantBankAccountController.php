<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\BankAccountRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Rekening tujuan pengembalian deposit.
 * Owner dapat mencatat untuk penghuni; penghuni dapat memperbarui miliknya sendiri.
 */
final class TenantBankAccountController extends Controller
{
    /** Owner mencatat / mengubah rekening penghuni. */
    public function updateForTenant(Request $request, User $tenant): RedirectResponse
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);
        abort_unless($tenant->isTenant(), 404);

        $tenant->forceFill(BankAccountRules::normalize($request->validate(BankAccountRules::rules(), BankAccountRules::messages())))->save();

        return back()->with('success', 'Rekening pengembalian deposit ' . $tenant->name . ' berhasil disimpan.');
    }

    /** Penghuni memperbarui rekening miliknya sendiri. */
    public function updateOwn(Request $request): RedirectResponse
    {
        $tenant = $request->user();
        abort_unless($tenant?->isTenant() ?? false, 403);

        $tenant->forceFill(BankAccountRules::normalize($request->validate(BankAccountRules::rules(), BankAccountRules::messages())))->save();

        return back()->with('success', 'Rekening pengembalian deposit berhasil disimpan.');
    }
}
