<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppSettings;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Penghuni menyetujui kebijakan deposit & kerusakan kontraknya. */
final class PolicyController extends Controller
{
    public function accept(Request $request, int $rental, AppSettings $settings): RedirectResponse
    {
        $tenant = $request->user();
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Centang persetujuan kebijakan terlebih dahulu.']);

        $row = DB::table('rentals')->where('id', $rental)->first();
        abort_if($row === null || (int) $row->tenant_id !== (int) $tenant->id, 404);

        if ($row->policy_accepted_at === null) {
            DB::table('rentals')->where('id', $rental)->update([
                // Kontrak lama tanpa salinan kebijakan memakai kebijakan yang berlaku saat disetujui.
                'policy_snapshot' => $row->policy_snapshot ?: $settings->contractPolicy(),
                'policy_accepted_at' => now(),
                'updated_at' => now(),
            ]);
            Notify::user((int) $row->owner_id, "{$tenant->name} menyetujui kebijakan deposit",
                "Kontrak {$row->rental_code} kini memiliki persetujuan kebijakan deposit & kerusakan.",
                route('sewa.show', ['rental' => $rental]), 'gavel', 'success', 'sewa.kebijakan');
        }

        return back()->with('success', 'Kebijakan deposit & kerusakan telah Anda setujui.');
    }
}
