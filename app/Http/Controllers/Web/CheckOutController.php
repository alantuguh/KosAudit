<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inspection\SaveCheckOutDraftRequest;
use App\Http\Requests\Inspection\StoreCheckOutRequest;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\CheckOutDraftService;
use App\Services\CheckOutService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CheckOutController extends Controller
{
    public function create(Request $request, Rental $rental): View
    {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);
        abort_unless((int) $rental->owner_id === (int) $owner->id, 403);
        abort_unless($rental->getRawOriginal('status') === RentalStatus::Active->value, 404);

        $checkIn = Inspection::query()->where('rental_id', $rental->id)
            ->where('type', 'check_in')->where('status', 'completed')
            ->with('items')->firstOrFail();

        $draft = Inspection::query()->where('rental_id', $rental->id)
            ->where('type', 'check_out')->with('items.photos')->first();
        abort_if($draft !== null && $draft->status !== 'draft', 404);

        $eligibleDate = $rental->end_date !== null
            && CarbonImmutable::today('Asia/Jakarta')->toDateString()
                >= CarbonImmutable::parse($rental->end_date)->toDateString();

        return view('inspeksi.check-out', [
            'rental' => $rental,
            'room' => Room::findOrFail($rental->room_id),
            'tenant' => User::findOrFail($rental->tenant_id),
            'checkIn' => $checkIn,
            'initialItems' => $checkIn->items,
            'draft' => $draft,
            'items' => $draft?->items ?? collect(),
            'eligibleDate' => $eligibleDate,
        ]);
    }

    public function start(Request $request, Rental $rental, CheckOutDraftService $service): RedirectResponse
    {
        $service->start($request->user(), $rental);

        return redirect()->route('inspeksi.checkout.create', ['rental' => $rental->id])
            ->with('success', 'Draft Check-out dibuat. Lengkapi kondisi dan foto sebelum finalisasi.');
    }

    public function saveDraft(
        SaveCheckOutDraftRequest $request,
        Rental $rental,
        CheckOutDraftService $service
    ): RedirectResponse {
        $service->save($request->user(), $rental, $request->validated());

        return redirect()->route('inspeksi.checkout.create', ['rental' => $rental->id])
            ->with('success', 'Draft pemeriksaan berhasil disimpan, kontrak belum berubah.');
    }

    public function store(
        StoreCheckOutRequest $request,
        Rental $rental,
        CheckOutService $service
    ): RedirectResponse {
        $inspection = $service->complete($request->user(), $rental);

        return redirect()->route('inspeksi.index')
            ->with('success', 'Check-out final #' . $inspection->id . ' tersimpan. Status deposit belum diputuskan.');
    }
}
