<?php

namespace App\Services;

use App\Enums\RentalStatus;
use App\Enums\RoomStatus;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function createScheduled(
        User $owner,
        array $data
    ): Rental {
        if (! $owner->isOwner()) {
            throw new AuthorizationException(
                'Hanya Owner yang dapat membuat kontrak.'
            );
        }

        return DB::transaction(function () use ($owner, $data) {

            // Mengunci kamar selama transaksi berlangsung.
            $room = Room::query()
                ->lockForUpdate()
                ->findOrFail($data['room_id']);

            // Kamar harus tersedia secara operasional.
            if ($room->status !== RoomStatus::Available) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tidak tersedia.',
                ]);
            }

            // Validasi kembali identitas penghuni.
            $tenantExists = User::tenants()
                ->whereKey($data['tenant_id'])
                ->exists();

            if (! $tenantExists) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Penghuni tidak valid.',
                ]);
            }

            $start = $data['start_date'];
            $end = $data['end_date'] ?? null;

            // Periksa konflik dengan kontrak aktif
            // dan kontrak yang sudah dijadwalkan.
            $conflict = Rental::query()
                ->where('room_id', $room->id)
                ->where(function (Builder $query) use ($start, $end) {

                    // Kontrak aktif menghalangi pemakaian baru
                    // sampai proses Check-out selesai.
                    $query->where(
                        'status',
                        RentalStatus::Active->value
                    );

                    $query->orWhere(function (Builder $scheduled) use ($start, $end) {
                        $scheduled->where(
                            'status',
                            RentalStatus::Scheduled->value
                        );

                        $scheduled->where(function (Builder $dates) use ($start) {
                            $dates->whereNull('end_date')
                                ->orWhereDate('end_date', '>=', $start);
                        });

                        if ($end !== null) {
                            $scheduled->whereDate(
                                'start_date',
                                '<=',
                                $end
                            );
                        }
                    });
                })
                ->exists();

            if ($conflict) {
                throw ValidationException::withMessages([
                    'room_id' =>
                        'Kamar sudah memiliki kontrak pada periode tersebut.',
                ]);
            }

            $rental = new Rental();

            $rental->fill([
                'room_id' => $room->id,
                'tenant_id' => $data['tenant_id'],
                'start_date' => $start,
                'end_date' => $end,
                'deposit_amount' => $data['deposit_amount'],
                'notes' => $data['notes'] ?? null,
            ]);

            // Field sensitif diisi dari server.
            $rental->owner_id = $owner->id;
            $rental->rental_code = 'KOS-' . Str::ulid();
            $rental->status = RentalStatus::Scheduled;

            $rental->save();

            return $rental;
        }, attempts: 3);
    }
}
