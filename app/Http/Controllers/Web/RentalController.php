<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Rental\StoreRentalRequest;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RentalController extends Controller
{
    /**
     * GET /sewa
     *
     * Menampilkan daftar kontrak milik Owner
     * yang sedang login.
     */
    public function index(Request $request): View
    {
        $rentals = Rental::query()
            ->with([
                'tenant:id,name',
                'room:id,room_number',
            ])
            ->where('owner_id', $request->user()->id)
            ->orderByDesc('id')
            ->get();

        // Ubah data database menjadi format
        // yang digunakan oleh sewa/index.blade.php.
        $sewaList = $rentals->map(function (Rental $rental): array {

            $periode = $rental->start_date->format('d/m/Y')
                . ' – '
                . (
                    $rental->end_date?->format('d/m/Y')
                    ?? 'Belum ditentukan'
                );

            return [
                'kode' => $rental->rental_code,

                'penghuni' => $rental->tenant->name,

                'kamar' => $rental->room->room_number,

                'periode' => $periode,

                'deposit' => 'Rp ' . number_format(
                    $rental->deposit_amount,
                    0,
                    ',',
                    '.'
                ),

                'status' => $rental->status->value,

                'status_label' => $rental->status->label(),
            ];
        })->all();

        // Daftar akun Penghuni untuk dropdown.
        $tenants = User::tenants()
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Hanya kamar kosong yang ditampilkan.
        $rooms = Room::available()
            ->orderBy('room_number')
            ->get(['id', 'room_number']);

        return view('sewa.index', compact(
            'sewaList',
            'tenants',
            'rooms'
        ));
    }

    /**
     * POST /sewa
     *
     * Memvalidasi dan menyimpan kontrak
     * melalui RentalService.
     */
    public function store(
        StoreRentalRequest $request,
        RentalService $service
    ): RedirectResponse {

        // Seluruh data berasal dari Form Request
        // yang sudah melewati validasi.
        $validated = $request->validated();

        // Proses pembuatan kontrak dilakukan
        // oleh RentalService.
        $rental = $service->createScheduled(
            $request->user(),
            $validated
        );

        // Kembali ke daftar kontrak.
        return redirect()
            ->route('sewa.index')
            ->with(
                'success',
                'Kontrak ' . $rental->rental_code
                . ' berhasil dibuat dengan status Terjadwal.'
            );
    }
}
