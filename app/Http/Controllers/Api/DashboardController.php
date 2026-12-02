<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\MasterItem;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Rental;

class DashboardController extends Controller
{
    /**
     * GET /api/owner/dashboard
     * Ringkasan master data untuk Owner.
     * Modul sewa/inspeksi bisa menambahkan ringkasan miliknya di sini nanti.
     */
    public function owner(Request $request): JsonResponse
    {
        $counts = Room::toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $roomsByStatus = collect(RoomStatus::cases())
            ->mapWithKeys(fn (RoomStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)]);

        return response()->json([
            'user' => new UserResource($request->user()),
            'summary' => [
                'total_rooms' => $roomsByStatus->sum(),
                'rooms_by_status' => $roomsByStatus,
                'total_tenants' => User::tenants()->count(),
                'total_master_items' => MasterItem::count(),
            ],
        ]);
    }

    /**
     * GET /api/tenant/dashboard
     * Info kamar, hasil inspeksi, dan status deposit akan ditambahkan
     * oleh modul sewa/inspeksi (bagian teman).
     */
    public function tenant(Request $request): JsonResponse
{
    $user = $request->user();

    // Ambil kontrak milik akun login saja.
    // Relasi rentals() membatasi berdasarkan tenant_id.
    $rentals = $user->rentals()
        ->with([
            'room:id,room_number,type',
        ])
        ->orderByDesc('start_date')
        ->orderByDesc('id')
        ->get();

    // Format data kontrak untuk respons API.
    $contracts = $rentals->map(
        function (Rental $rental): array {
            return [
                'id' => $rental->id,

                'rental_code' => $rental->rental_code,

                'room' => [
                    'id' => $rental->room?->id,
                    'room_number' => $rental->room?->room_number,
                    'type' => $rental->room?->type,
                ],

                'start_date' =>
                    $rental->start_date?->toDateString(),

                'end_date' =>
                    $rental->end_date?->toDateString(),

                'deposit_amount' =>
                    (int) $rental->deposit_amount,

                'status' => $rental->status->value,

                'status_label' => $rental->status->label(),
            ];
        }
    );

    return response()->json([
        'user' => new UserResource($user),

        'summary' => [
            'total_contracts' => $contracts->count(),
        ],

        'contracts' => $contracts->values()->all(),

        // Kedua modul ini belum terhubung.
        'inspection_available' => false,
        'deposit_settlement_available' => false,
    ]);
  }
}
