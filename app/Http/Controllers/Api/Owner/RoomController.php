<?php

namespace App\Http\Controllers\Api\Owner;
use App\Enums\RentalStatus;
use Illuminate\Validation\ValidationException;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Requests\Room\UpdateRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class RoomController extends Controller
{
    use ResolvesPerPage;

    /**
     * GET /api/owner/rooms
     * Query: ?status=kosong &type=AC &search=10 &per_page=15
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->withCount('masterItems')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('search'), fn ($q) => $q->where('room_number', 'like', '%'.$request->input('search').'%'))
            ->orderBy('room_number')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return RoomResource::collection($rooms);
    }

    /**
     * POST /api/owner/rooms
     */
    public function store(StoreRoomRequest $request): JsonResponse
    {
        $room = DB::transaction(function () use ($request) {
            $room = Room::create($request->safe()->except('items'));

            if ($request->has('items')) {
                $room->masterItems()->sync($this->pivotData($request->validated('items')));
            }

            return $room;
        });

        return (new RoomResource($room->load('masterItems')))
            ->additional(['message' => 'Kamar berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    /**
     * GET /api/owner/rooms/{room}
     */
    public function show(Room $room): RoomResource
    {
        return new RoomResource($room->load('masterItems'));
    }

    /**
     * PUT/PATCH /api/owner/rooms/{room}
     * Jika "items" dikirim, daftar item kamar diganti seluruhnya (sync).
     */

    public function update(
    UpdateRoomRequest $request,
    Room $room
): RoomResource {
    $room = DB::transaction(function () use ($request, $room) {

        // Kunci baris kamar agar tidak diubah bersamaan
        // dengan proses pembuatan kontrak.
        $lockedRoom = Room::query()
            ->lockForUpdate()
            ->findOrFail($room->getKey());

        // Periksa kontrak terjadwal atau aktif.
        $hasProtectedRental = $lockedRoom->rentals()
            ->whereIn('status', [
                RentalStatus::Scheduled->value,
                RentalStatus::Active->value,
            ])
            ->exists();

        if (
            $lockedRoom->status === RoomStatus::Occupied ||
            $hasProtectedRental
        ) {
            throw ValidationException::withMessages([
                'room' =>
                    'Kamar memiliki kontrak terjadwal atau aktif. '
                    . 'Data kamar tidak dapat diubah saat ini.',
            ]);
        }

        $lockedRoom->update(
            $request->safe()->except('items')
        );

        if ($request->has('items')) {
            $lockedRoom->masterItems()->sync(
                $this->pivotData(
                    $request->validated('items')
                )
            );
        }

        return $lockedRoom;
    }, attempts: 3);

    return (new RoomResource(
        $room->refresh()->load('masterItems')
    ))->additional([
        'message' => 'Kamar berhasil diperbarui.',
    ]);
}



public function destroy(Room $room): JsonResponse
{
    DB::transaction(function () use ($room): void {

        // Kunci kamar agar proses pengarsipan tidak
        // berjalan bersamaan dengan perubahan data.
        $lockedRoom = Room::query()
            ->lockForUpdate()
            ->findOrFail($room->getKey());

        // Periksa seluruh riwayat kontrak, termasuk
        // kontrak yang sudah selesai.
        $hasRentalHistory = DB::table('rentals')
            ->where('room_id', $lockedRoom->id)
            ->exists();

        if ($hasRentalHistory) {
            throw ValidationException::withMessages([
                'room' =>
                    'Kamar memiliki riwayat kontrak sewa. '
                    . 'Kamar tidak dapat dihapus karena '
                    . 'data inspeksi dan deposit harus '
                    . 'tetap dapat ditelusuri.',
            ]);
        }

        // Tambahan pengaman terhadap kamar berstatus terisi.
        if ($lockedRoom->status === RoomStatus::Occupied) {
            throw ValidationException::withMessages([
                'room' =>
                    'Kamar berstatus terisi dan '
                    . 'tidak dapat diarsipkan.',
            ]);
        }

        // Model Room menggunakan SoftDeletes.
        // Data hanya ditandai deleted_at.
        $lockedRoom->delete();

    }, attempts: 3);

    return response()->json([
        'message' => 'Kamar berhasil diarsipkan.',
    ]);
}


    private function pivotData(array $items): array
    {
        return collect($items)
            ->mapWithKeys(fn (array $item) => [
                (int) $item['master_item_id'] => ['quantity' => (int) ($item['quantity'] ?? 1)],
            ])
            ->all();
    }
}
