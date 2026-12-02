<?php

namespace App\Http\Controllers\Web;

use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Models\Rental;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantDashboardController extends Controller
{
    /**
     * GET /portal-penghuni
     *
     * Hanya menampilkan kontrak milik
     * penghuni yang sedang login.
     */
    public function index(Request $request): View
    {
        $tenant = $request->user();

        // Relasi rentals() otomatis membatasi
        // query berdasarkan tenant_id pengguna.
        $rentals = $tenant->rentals()
            ->with([
                'room:id,room_number,type',
            ])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        // Prioritaskan kontrak aktif.
        $highlightRental = $rentals->first(
            fn (Rental $rental) =>
                $rental->status === RentalStatus::Active
        );

        // Jika tidak ada kontrak aktif,
        // pilih kontrak terjadwal paling awal.
        if (! $highlightRental) {
            $highlightRental = $rentals
                ->filter(
                    fn (Rental $rental) =>
                        $rental->status === RentalStatus::Scheduled
                )
                ->sortBy('start_date')
                ->first();
        }

        // Jika tidak ada kontrak aktif/terjadwal,
        // tampilkan kontrak terbaru dari riwayat.
        $highlightRental ??= $rentals->first();

        return view('portal-penghuni.dashboard', [
            'rentals' => $rentals,
            'highlightRental' => $highlightRental,
        ]);
    }
}
