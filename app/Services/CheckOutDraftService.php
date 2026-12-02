<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RentalStatus;
use App\Enums\RoomStatus;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Membuat dan memperbarui draft tanpa mengubah status kontrak/kamar. */
final class CheckOutDraftService
{
    public function start(User $owner, Rental $rental): Inspection
    {
        abort_unless($owner->isOwner(), 403);

        return DB::transaction(function () use ($owner, $rental): Inspection {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $this->assertEligible($owner, $lockedRental);

            // Penjagaan tanggal sama dengan proses finalisasi Tahap 9A.
            $this->assertCheckoutDate($lockedRental);

            $room = Room::query()->whereKey($lockedRental->room_id)->lockForUpdate()->firstOrFail();
            if ($room->status !== RoomStatus::Occupied) {
                throw ValidationException::withMessages(['inspection' => 'Kamar harus Terisi.']);
            }

            $existing = Inspection::query()->where('rental_id', $lockedRental->id)
                ->where('type', 'check_out')->first();
            if ($existing !== null) {
                if ($existing->status !== 'draft') {
                    throw ValidationException::withMessages(['inspection' => 'Check-out sudah final.']);
                }
                return $existing;
            }

            $checkIn = Inspection::query()->where('rental_id', $lockedRental->id)
                ->where('type', 'check_in')->where('status', 'completed')->first();
            if ($checkIn === null) {
                throw ValidationException::withMessages(['inspection' => 'Check-in final belum tersedia.']);
            }
            $initial = $checkIn->items()->get();
            if ($initial->isEmpty()) {
                throw ValidationException::withMessages(['inspection' => 'Snapshot item Check-in kosong.']);
            }

            $draft = Inspection::create([
                'rental_id' => $lockedRental->id,
                'inspected_by' => $owner->id,
                'type' => 'check_out',
                'status' => 'draft',
                'completed_at' => null,
            ]);
            foreach ($initial as $item) {
                $draft->items()->create([
                    'master_item_id' => $item->master_item_id,
                    'sort_order' => $item->sort_order,
                    'item_name_snapshot' => $item->item_name_snapshot,
                    'quantity_snapshot' => $item->quantity_snapshot,
                    'condition' => null,
                    'notes' => null,
                ]);
            }

            return $draft->load('items');
        }, 3);
    }

    public function save(User $owner, Rental $rental, array $validated): Inspection
    {
        abort_unless($owner->isOwner(), 403);

        return DB::transaction(function () use ($owner, $rental, $validated): Inspection {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $this->assertEligible($owner, $lockedRental);
            $this->assertCheckoutDate($lockedRental);

            $draft = Inspection::query()->where('rental_id', $lockedRental->id)
                ->where('type', 'check_out')->lockForUpdate()->firstOrFail();
            if ($draft->status !== 'draft') {
                throw ValidationException::withMessages(['inspection' => 'Draft sudah final.']);
            }

            $items = $draft->items()->lockForUpdate()->get();
            $received = collect($validated['items']);
            $expectedIds = $items->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $submittedIds = $received->pluck('inspection_item_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($expectedIds !== $submittedIds || $received->count() !== $items->count()) {
                throw ValidationException::withMessages(['items' => 'Item draft harus sama persis dengan snapshot Check-in.']);
            }

            $byId = $received->keyBy('inspection_item_id');
            foreach ($items as $item) {
                $entry = $byId->get($item->id);
                $item->update([
                    'condition' => $entry['condition'] ?? null,
                    'notes' => $entry['notes'] ?? null,
                ]);
            }
            $draft->update(['notes' => $validated['notes'] ?? null]);

            return $draft->load('items');
        }, 3);
    }

    public function assertEligible(User $owner, Rental $rental): void
    {
        abort_unless($owner->isOwner() && (int) $rental->owner_id === (int) $owner->id, 403);
        if ($rental->getRawOriginal('status') !== RentalStatus::Active->value || $rental->actual_checkin_at === null) {
            throw ValidationException::withMessages(['inspection' => 'Hanya kontrak Aktif dengan Check-in yang dapat diperiksa.']);
        }
    }

    public function assertCheckoutDate(Rental $rental): void
    {
        if ($rental->end_date === null || CarbonImmutable::today('Asia/Jakarta')->toDateString()
            < CarbonImmutable::parse($rental->end_date)->toDateString()) {
            throw ValidationException::withMessages(['inspection' => 'Draft dan finalisasi Check-out tersedia pada atau setelah tanggal akhir sewa.']);
        }
    }
}
