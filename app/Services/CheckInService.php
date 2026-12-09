<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RoomStatus;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyelesaikan inspeksi Check-in atomik berdasarkan data inventaris nyata.
 * Foto bukti ditambahkan pada Tahap 8E. Method ini langsung final (tanpa draft).
 */
class CheckInService
{
    public function complete(User $owner, Rental $rental, array $validated): Inspection
    {
        abort_unless($owner->isOwner(), 403);
        abort_unless((int) $rental->owner_id === (int) $owner->id, 403);

        return DB::transaction(function () use ($owner, $rental, $validated): Inspection {
            // Mengunci kontrak untuk mencegah dua request Check-in bersamaan.
            $lockedRental = Rental::query()
                ->whereKey($rental->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRental->getRawOriginal('status') !== 'scheduled') {
                throw ValidationException::withMessages([
                    'inspection' => 'Hanya kontrak berstatus Terjadwal yang dapat Check-in.',
                ]);
            }

            // Tanggal operasional mengikuti WIB; jam Check-in menyusul pada tahap kebijakan operasional.
            $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
            $starts = CarbonImmutable::parse($lockedRental->start_date)->toDateString();
            $ends = $lockedRental->end_date
                ? CarbonImmutable::parse($lockedRental->end_date)->toDateString()
                : null;

            if ($today < $starts || ($ends !== null && $today > $ends)) {
                throw ValidationException::withMessages([
                    'inspection' => 'Check-in hanya dapat dilakukan dalam periode sewa.',
                ]);
            }

            $room = Room::query()
                ->whereKey($lockedRental->room_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($room->status !== RoomStatus::Available) {
                throw ValidationException::withMessages([
                    'inspection' => 'Kamar harus berstatus Kosong sebelum Check-in.',
                ]);
            }

            if (Inspection::query()
                ->where('rental_id', $lockedRental->id)
                ->where('type', 'check_in')
                ->exists()) {
                throw ValidationException::withMessages([
                    'inspection' => 'Check-in kontrak ini sudah tercatat.',
                ]);
            }

            $roomItems = $room->masterItems()
                ->orderBy('master_items.name')
                ->get();

            if ($roomItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'inspection' => 'Inventaris kamar belum tersedia. Atur item kamar terlebih dahulu.',
                ]);
            }

            // Jangan percaya nama, jumlah, atau daftar barang dari browser.
            $received = collect($validated['items'])->keyBy('master_item_id');
            $expectedIds = $roomItems->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $receivedIds = $received->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($expectedIds !== $receivedIds || count($validated['items']) !== $roomItems->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Daftar item berubah atau tidak lengkap. Muat ulang halaman dan isi kembali.',
                ]);
            }

            $at = now();

            $inspection = Inspection::create([
                'rental_id' => $lockedRental->id,
                'inspected_by' => $owner->id,
                'type' => 'check_in',
                'status' => 'completed',
                'notes' => $validated['notes'] ?? null,
                'completed_at' => $at,
            ]);

            foreach ($roomItems as $index => $item) {
                $submitted = $received->get($item->id);

                $inspection->items()->create([
                    'master_item_id' => $item->id,
                    'sort_order' => $index + 1,
                    'item_name_snapshot' => $item->name,
                    'quantity_snapshot' => (int) $item->pivot->quantity,
                    'condition' => $submitted['condition'],
                    'notes' => $submitted['notes'] ?? null,
                ]);
            }

            $lockedRental->status = 'active';
            $lockedRental->actual_checkin_at = $at;
            $lockedRental->save();

            $room->status = RoomStatus::Occupied;
            $room->save();

            return $inspection->load('items');
        }, 3);
    }
}
