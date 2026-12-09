<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Enums\RentalStatus;
use App\Http\Requests\Rental\CancelRentalRequest;
use App\Http\Requests\Rental\StoreRentalRequest;
use App\Http\Requests\Rental\UpdateRentalRequest;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    /**
     * GET /sewa/{rental}
     *
     * Detail kontrak, ringkasan inspeksi, dan status deposit.
     */
    public function show(Request $request, Rental $rental): View
    {
        $this->ensureOwner($request, $rental);

        $rental->load([
            'tenant' => fn ($query) => $query->withTrashed(),
            'room' => fn ($query) => $query->withTrashed(),
        ]);

        // Hanya ringkasan; detail inspeksi tetap di modul inspeksi.
        $inspections = DB::table('inspections')
            ->where('rental_id', $rental->id)
            ->get(['id', 'type', 'status', 'completed_at'])
            ->keyBy('type');

        $depositCase = DB::table('deposit_cases')
            ->where('rental_id', $rental->id)
            ->first(['id', 'status', 'deduction_total', 'refund_amount', 'approval_source', 'tenant_received_at']);

        $editable = $rental->status === RentalStatus::Scheduled
            && $inspections->isEmpty();

        return view('final-ui.owner.sewa.show', compact(
            'rental',
            'inspections',
            'depositCase',
            'editable'
        ));
    }

    /**
     * GET /sewa/{rental}/edit
     *
     * Hanya kontrak Terjadwal yang dapat diubah.
     */
    public function edit(Request $request, Rental $rental): View|RedirectResponse
    {
        $this->ensureOwner($request, $rental);

        if ($rental->status !== RentalStatus::Scheduled) {
            return redirect()
                ->route('sewa.show', $rental)
                ->withErrors([
                    'rental' => 'Hanya kontrak berstatus Terjadwal yang dapat diubah.',
                ]);
        }

        $tenants = User::tenants()
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Kamar Kosong ditambah kamar yang sedang dipakai kontrak ini.
        $rooms = Room::query()
            ->where(fn ($query) => $query
                ->available()
                ->orWhere('id', $rental->room_id))
            ->orderBy('room_number')
            ->get(['id', 'room_number', 'status']);

        return view('final-ui.owner.sewa.edit', compact(
            'rental',
            'tenants',
            'rooms'
        ));
    }

    /**
     * PUT /sewa/{rental}
     */
    public function update(
        UpdateRentalRequest $request,
        Rental $rental,
        RentalService $service
    ): RedirectResponse {
        $this->ensureOwner($request, $rental);

        $service->updateScheduled(
            $request->user(),
            $rental,
            $request->validated()
        );

        return redirect()
            ->route('sewa.show', $rental)
            ->with('success', 'Kontrak ' . $rental->rental_code . ' berhasil diperbarui.');
    }

    /**
     * POST /sewa/{rental}/batal
     *
     * Kontrak Terjadwal menjadi Dibatalkan.
     */
    public function cancel(
        CancelRentalRequest $request,
        Rental $rental,
        RentalService $service
    ): RedirectResponse {
        $this->ensureOwner($request, $rental);

        $service->cancel(
            $request->user(),
            $rental,
            $request->validated('reason')
        );

        return redirect()
            ->route('sewa.show', $rental)
            ->with('success', 'Kontrak ' . $rental->rental_code . ' berhasil dibatalkan.');
    }

    /**
     * Owner hanya boleh membuka kontrak miliknya sendiri.
     */
    private function ensureOwner(Request $request, Rental $rental): void
    {
        abort_unless(
            (int) $rental->owner_id === (int) $request->user()?->id,
            403
        );
    }
}
