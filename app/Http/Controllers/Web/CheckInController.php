<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inspection\StoreCheckInRequest;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\CheckInService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckInController extends Controller
{
    public function create(Request $request, Rental $rental): View|RedirectResponse
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);
        abort_unless((int) $rental->owner_id === (int) $request->user()->id, 403);

        // Formulir Check-in hanya untuk kontrak Terjadwal; kontrak lain diarahkan ke detailnya.
        if ($rental->getRawOriginal('status') !== 'scheduled') {
            return redirect()->route('sewa.show', $rental)
                ->with('info', 'Check-in untuk kontrak ini sudah dilakukan atau kontrak tidak lagi Terjadwal.');
        }

        $tenant = User::findOrFail($rental->tenant_id);
        $room = Room::with(['masterItems' => fn ($q) => $q->orderBy('master_items.name')])
            ->findOrFail($rental->room_id);

        return view('inspeksi.check-in', [
            'rental' => $rental,
            'tenant' => $tenant,
            'room' => $room,
            'items' => $room->masterItems,
        ]);
    }

    public function store(
        StoreCheckInRequest $request,
        Rental $rental,
        CheckInService $service
    ): RedirectResponse {
        $inspection = $service->complete($request->user(), $rental, $request->validated());

        return redirect('/sewa')->with(
            'success',
            'Check-in berhasil disimpan (Inspeksi #' . $inspection->id . '). Status kontrak kini Aktif.'
        );
    }
}
