<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FinalUiReadModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Hanya GET. POST kamar/penghuni/sewa tetap controller operasional existing. */
final class FinalOwnerUiController extends Controller
{
    public function dashboard(Request $request, FinalUiReadModel $data): View
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);
        return view('final-ui.owner.dashboard', [
            'dash' => $data->ownerDashboard((int) $request->user()->id),
        ]);
    }

    public function tenants(Request $request, FinalUiReadModel $data): View
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);
        $search = trim((string) $request->query('search', ''));
        $tenants = User::tenants()
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->limit(500)
            ->get();
        // Tabel klasik memakai pencarian & paging di sisi browser.
        $contracts = $data->ownerTenantRentals((int) $request->user()->id,
            $tenants->pluck('id'));
        return view('final-ui.owner.tenants', compact('tenants', 'contracts', 'search'));
    }

    public function rentals(Request $request, FinalUiReadModel $data): View
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);
        $search = trim((string) $request->query('search', ''));
        $tab = $request->query('tab') === 'riwayat' ? 'riwayat' : 'aktif';
        $rentals = $data->ownerRentalList((int) $request->user()->id, $search, $tab);
        $tenants = User::tenants()->orderBy('name')->get(['id', 'name']);
        // Hanya kamar Kosong yang dapat dipilih; backend tetap memvalidasi benturan jadwal.
        $rooms = DB::table('rooms')->whereNull('deleted_at')
            ->where('status', 'kosong')->orderBy('room_number')
            ->get(['id', 'room_number', 'status', 'type', 'monthly_price']);
        return view('final-ui.owner.rentals', compact('rentals', 'tenants', 'rooms', 'search', 'tab'));
    }
}
