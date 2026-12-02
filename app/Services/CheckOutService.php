<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RoomStatus;
use App\Enums\RentalStatus;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Finalisasi dari draft yang seluruh item dan bukti fotonya sudah diverifikasi. */
final class CheckOutService
{
    public function complete(User $owner, Rental $rental): Inspection
    {
        abort_unless($owner->isOwner(), 403);

        return DB::transaction(function () use ($owner, $rental): Inspection {
            // Urutan lock konsisten: rental -> room -> inspection -> item.
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            app(CheckOutDraftService::class)->assertEligible($owner, $lockedRental);
            app(CheckOutDraftService::class)->assertCheckoutDate($lockedRental);
            $room = Room::query()->whereKey($lockedRental->room_id)->lockForUpdate()->firstOrFail();
            if ($room->status !== RoomStatus::Occupied) {
                throw ValidationException::withMessages(['inspection' => 'Kamar harus Terisi untuk finalisasi.']);
            }

            $checkIn = Inspection::query()->where('rental_id', $lockedRental->id)
                ->where('type', 'check_in')->where('status', 'completed')->first();
            if ($checkIn === null) {
                throw ValidationException::withMessages(['inspection' => 'Check-in final tidak ditemukan.']);
            }
            $initial = $checkIn->items()->get();

            $draft = Inspection::query()->where('rental_id', $lockedRental->id)
                ->where('type', 'check_out')->lockForUpdate()->first();
            if ($draft === null || $draft->status !== 'draft') {
                throw ValidationException::withMessages(['inspection' => 'Draft Check-out aktif tidak ditemukan.']);
            }

            $items = $draft->items()->lockForUpdate()->get();
            if ($initial->isEmpty() || $initial->count() !== $items->count()
                || $initial->pluck('sort_order')->sort()->values()->all() !== $items->pluck('sort_order')->sort()->values()->all()) {
                throw ValidationException::withMessages(['inspection' => 'Snapshot draft tidak sesuai Check-in.']);
            }
            $initialByOrder = $initial->keyBy('sort_order');
            $needsRepair = false;
            foreach ($items as $item) {
                $source = $initialByOrder->get($item->sort_order);
                if ($source === null || $source->item_name_snapshot !== $item->item_name_snapshot
                    || (int) $source->quantity_snapshot !== (int) $item->quantity_snapshot
                    || $source->master_item_id !== $item->master_item_id) {
                    throw ValidationException::withMessages(['inspection' => 'Snapshot item tidak cocok dengan Check-in.']);
                }
                if (! in_array($item->condition, ['baik', 'lecet', 'rusak', 'tidak_ada'], true)) {
                    throw ValidationException::withMessages(['items' => 'Semua kondisi barang wajib diisi sebelum finalisasi.']);
                }
                if (in_array($item->condition, ['rusak', 'tidak_ada'], true)) {
                    $needsRepair = true;
                    if (! is_string($item->notes) || trim($item->notes) === '') {
                        throw ValidationException::withMessages(['items' => 'Barang Rusak / Tidak Ada wajib diberi catatan.']);
                    }
                }
                // Foto untuk semua temuan tidak-baik wajib tersedia sebelum final.
                if ($item->condition !== 'baik' && $item->photos()->count() < 1) {
                    throw ValidationException::withMessages(['items' => 'Barang Lecet, Rusak atau Tidak Ada wajib memiliki minimal satu foto sebelum finalisasi.']);
                }
            }

            $at = now();
            $draft->update(['status' => 'completed', 'completed_at' => $at]);
            $lockedRental->status = RentalStatus::CheckoutDone->value;
            $lockedRental->actual_checkout_at = $at;
            $lockedRental->save();
            $room->status = $needsRepair ? RoomStatus::NeedsRepair : RoomStatus::Available;
            $room->save();

            return $draft->load('items');
        }, 3);
    }
}
