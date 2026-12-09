<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\RentalStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Api\Owner\RoomController as ApiRoomController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Room\UpdateRoomRequest;
use App\Models\MasterItem;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ubah & hapus (arsip) data kamar dari web.
 * Aturan bisnis memakai controller API kamar yang sudah ada, sehingga
 * web dan API selalu konsisten.
 */
final class RoomManageController extends Controller
{
    /** @return array{0: bool, 1: string} [boleh diubah, alasan bila tidak] */
    public static function editState(Room $room): array
    {
        $protected = $room->status === RoomStatus::Occupied || $room->rentals()
            ->whereIn('status', [RentalStatus::Scheduled->value, RentalStatus::Active->value])
            ->exists();

        return $protected
            ? [false, 'Kamar memiliki kontrak terjadwal atau aktif, sehingga datanya belum dapat diubah. Ubah kamar setelah kontrak selesai atau dibatalkan.']
            : [true, ''];
    }

    /** @return array{0: bool, 1: string} [boleh dihapus, alasan bila tidak] */
    public static function deleteState(Room $room): array
    {
        if (DB::table('rentals')->where('room_id', $room->id)->exists()) {
            return [false, 'Kamar memiliki riwayat kontrak sewa, sehingga tidak dapat dihapus agar data inspeksi dan deposit tetap dapat ditelusuri.'];
        }
        if ($room->status === RoomStatus::Occupied) {
            return [false, 'Kamar berstatus terisi dan tidak dapat dihapus.'];
        }

        return [true, ''];
    }

    public function edit(Room $room): View
    {
        $room->load('masterItems');
        $masterItems = MasterItem::query()->orderBy('name')->get();
        [$editable, $lockMessage] = self::editState($room);

        return view('kamar.edit', compact('room', 'masterItems', 'editable', 'lockMessage'));
    }

    public function update(UpdateRoomRequest $request, Room $room, ApiRoomController $api): RedirectResponse
    {
        $api->update($request, $room);

        // Semua item tidak dicentang: kosongkan daftar item kamar.
        if ($request->boolean('items_sync') && ! $request->has('items')) {
            $room->masterItems()->sync([]);
        }

        $room->refresh();

        return redirect()->route('kamar.show', $room->room_number)
            ->with('success', 'Data kamar ' . $room->room_number . ' berhasil diperbarui.');
    }

    public function destroy(Room $room, ApiRoomController $api): RedirectResponse
    {
        $number = $room->room_number;
        $api->destroy($room);

        return redirect()->route('kamar.index')
            ->with('success', 'Kamar ' . $number . ' berhasil dihapus (diarsipkan).');
    }
}
