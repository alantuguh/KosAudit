<?php

namespace App\Http\Controllers\Web;

use App\Enums\RoomStatus;
use App\Http\Controllers\Api\Owner\RoomController as ApiRoomController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Models\MasterItem;
use App\Models\Room;
use App\Models\User;
use App\Services\TenantInvitationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
        ], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        // Akun yang belum diaktivasi tidak boleh login.
        if (! Auth::user()->isActivated()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        $request->session()->regenerate();

        // Role berasal dari database, bukan input pengguna.
        $role = Auth::user()->role;
        $role = $role instanceof \BackedEnum ? $role->value : $role;

        return redirect()->route($role === 'tenant' ? 'portal.dashboard' : 'dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function dashboard(): View
    {
        $roomCounts = Room::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('dashboard.index', [
            'roomSummary' => [
                'total' => (int) $roomCounts->sum(),
                'occupied' => (int) ($roomCounts[RoomStatus::Occupied->value] ?? 0),
                'available' => (int) ($roomCounts[RoomStatus::Available->value] ?? 0),
                'repair' => (int) ($roomCounts[RoomStatus::NeedsRepair->value] ?? 0),
                'tenants' => User::tenants()->count(),
            ],
        ]);
    }

    public function rooms(): View
    {
        // Penghuni kamar saat ini: kontrak Aktif, bila tidak ada kontrak Terjadwal terdekat.
        $occupants = \Illuminate\Support\Facades\DB::table('rentals as r')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->whereIn('r.status', ['active', 'scheduled'])
            ->orderByRaw("CASE r.status WHEN 'active' THEN 0 ELSE 1 END")
            ->orderBy('r.start_date')
            ->get(['r.room_id', 'r.status', 'r.rental_code', 'r.start_date', 'u.name'])
            ->unique('room_id')
            ->keyBy('room_id');

        $rooms = Room::query()
            ->with('masterItems')
            ->orderBy('room_number')
            ->get()
            ->map(fn (Room $room) => [
                $room->room_number,
                (int) substr($room->room_number, 0, 1),
                $room->description ?: 'Kamar Kos',
                $this->roomTypeLabel($room->type),
                'Kapasitas standar',
                'Rp ' . number_format($room->monthly_price, 0, ',', '.'),
                $room->masterItems->pluck('name')->implode(', ') ?: 'Belum ada item terdaftar',
                ($o = $occupants->get($room->id)) ? $o->name : '- (Belum Ada)',
                $o
                    ? ($o->status === 'active'
                        ? 'Aktif • ' . $o->rental_code
                        : 'Mulai ' . \Carbon\Carbon::parse($o->start_date)->locale('id')->translatedFormat('d M Y'))
                    : 'Belum ada kontrak sewa',
                match ($room->status) {
                    RoomStatus::Available => 'Kosong (Siap Huni)',
                    RoomStatus::Occupied => 'Terisi',
                    RoomStatus::NeedsRepair => 'Perbaikan',
                },
            ]);

        $masterItems = MasterItem::query()->orderBy('name')->get();
        $roomSummary = [
            'total' => Room::count(),
            'occupied' => Room::status(RoomStatus::Occupied)->count(),
            'available' => Room::status(RoomStatus::Available)->count(),
            'repair' => Room::status(RoomStatus::NeedsRepair)->count(),
        ];

        return view('kamar.index', compact('rooms', 'masterItems', 'roomSummary'));
    }

    public function storeRoom(StoreRoomRequest $request): RedirectResponse
    {
        app(ApiRoomController::class)->store($request);

        return redirect()->route('kamar.index')
            ->with('success', 'Data kamar ' . $request->validated('room_number') . ' berhasil ditambahkan.');
    }

    public function room(string $number): View
    {
        $room = Room::query()
            ->with('masterItems')
            ->where('room_number', $number)
            ->firstOrFail();

        // Ambil SEMUA inspeksi final, termasuk kontrak yang sudah selesai.
        // Riwayat dibatasi pada rental milik Owner yang login.
        $riwayatInspeksi = DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->leftJoin('users as tenant', 'tenant.id', '=', 'r.tenant_id')
            ->where('r.room_id', $room->id)
            ->where('r.owner_id', Auth::id())
            ->where('i.status', 'completed')
            ->select(
                'i.id',
                'i.rental_id',
                'i.type',
                'i.completed_at',
                'r.rental_code',
                'tenant.name as tenant_name'
            )
            ->selectSub(
                DB::table('inspection_items as ii')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('ii.inspection_id', 'i.id'),
                'item_count'
            )
            ->orderByDesc('i.completed_at')
            ->orderByDesc('i.id')
            ->get()
            ->map(static function ($inspection): array {
                $jenis = match ($inspection->type) {
                    'check_in' => 'Check-in',
                    'check_out' => 'Check-out',
                    default => ucfirst(str_replace('_', ' ', (string) $inspection->type)),
                };

                return [
                    'id' => (int) $inspection->id,
                    'rental_id' => (int) $inspection->rental_id,
                    'kode' => 'Inspeksi #' . $inspection->id,
                    'kode_kontrak' => (string) $inspection->rental_code,
                    'penghuni' => ($inspection->tenant_name ?? 'Penghuni')
                        . ' · ' . $inspection->rental_code,
                    'tanggal' => $inspection->completed_at
                        ? Carbon::parse($inspection->completed_at)
                            ->locale('id')->translatedFormat('d M Y H:i')
                        : 'Tanggal belum tersedia',
                    'jenis' => $jenis,
                    'status' => 'Final',
                    'ringkasan' => (int) $inspection->item_count . ' item diperiksa · Final',
                ];
            })
            ->all();

        // Kamar yang kontraknya sudah selesai tidak memiliki penghuni aktif.
        $activeRental = DB::table('rentals as r')
            ->join('users as tenant', 'tenant.id', '=', 'r.tenant_id')
            ->where('r.room_id', $room->id)
            ->where('r.owner_id', Auth::id())
            ->where('r.status', 'active')
            ->select(
                'r.start_date',
                'r.end_date',
                'r.deposit_amount',
                'tenant.name as tenant_name'
            )
            ->orderByDesc('r.id')
            ->first();

        $periode = 'Tidak ada kontrak aktif';
        if ($activeRental) {
            $mulai = Carbon::parse($activeRental->start_date)
                ->locale('id')->translatedFormat('d M Y');
            $selesai = $activeRental->end_date
                ? Carbon::parse($activeRental->end_date)
                    ->locale('id')->translatedFormat('d M Y')
                : 'Belum ditentukan';
            $periode = $mulai . ' – ' . $selesai;
        }

        $kamar = [
            'nomor' => $room->room_number,
            'lantai' => substr($room->room_number, 0, 1),
            'tipe' => $this->roomTypeLabel($room->type),
            'ukuran' => 'Ukuran belum dicatat',
            'harga' => 'Rp ' . number_format($room->monthly_price, 0, ',', '.'),
            'status' => match ($room->status) {
                RoomStatus::Available => 'Kosong (Siap Huni)',
                RoomStatus::Occupied => 'Terisi',
                RoomStatus::NeedsRepair => 'Butuh Perbaikan',
            },
            'penghuni' => $activeRental
                ? $activeRental->tenant_name
                : 'Tidak ada penghuni aktif',
            'periode' => $periode,
            'deposit' => $activeRental
                ? 'Rp ' . number_format((int) $activeRental->deposit_amount, 0, ',', '.')
                : 'Tidak ada deposit kontrak aktif',
            'fasilitas' => $room->masterItems->pluck('name')->all(),
        ];

        // Ubah & hapus kamar (aturan sama dengan backend).
        $roomModel = $room;
        [$canEdit, $editLock] = RoomManageController::editState($room);
        [$canDelete, $deleteLock] = RoomManageController::deleteState($room);

        return view('kamar.show', compact('kamar', 'riwayatInspeksi', 'roomModel', 'canEdit', 'editLock', 'canDelete', 'deleteLock'));
    }

    public function tenants(): View
    {
        $penghuniList = User::tenants()
            ->orderBy('name')
            ->get()
            ->map(fn (User $tenant) => [
                'id' => $tenant->id,
                'nama' => $tenant->name,
                'email' => $tenant->email,
                'kamar' => null,
                'telepon' => $tenant->phone ?: 'Belum dicatat',
                'rekening' => 'Belum dicatat',
                'status' => 'Belum ada kontrak sewa',
                'activated' => $tenant->isActivated(),
            ]);

        return view('penghuni.index', compact('penghuniList'));
    }

    public function storeTenant(
        RegisterTenantRequest $request,
        TenantInvitationService $service
    ): RedirectResponse {
        $tenant = $service->inviteNewTenant($request->user(), $request->validated());

        return redirect()->route('penghuni.index')
            ->with('success', 'Akun ' . $tenant->name
                . ' berhasil dibuat. Undangan aktivasi telah diproses.');
    }

    /** Mengubah nilai tipe kamar menjadi label tampilan. */
    private function roomTypeLabel(string|\BackedEnum|null $type): string
    {
        return \App\Support\StatusLabel::roomType($type);
    }
}
