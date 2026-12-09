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
            // Kebijakan deposit & kerusakan yang berlaku disalin ke kontrak agar tidak berubah diam-diam.
            $rental->policy_snapshot = app(\App\Services\AppSettings::class)->contractPolicy();

            $rental->save();

            return $rental;
        }, attempts: 3);
    }

    /**
     * Mengubah kontrak yang masih berstatus Terjadwal.
     *
     * Status kamar sengaja tidak diubah: kamar tetap Kosong
     * sampai Check-in (CheckInService) mengubahnya menjadi Terisi.
     * Urutan lock konsisten dengan service lain: rental, lalu kamar.
     */
    public function updateScheduled(
        User $owner,
        Rental $rental,
        array $data
    ): Rental {
        if (! $owner->isOwner()) {
            throw new AuthorizationException(
                'Hanya Owner yang dapat mengubah kontrak.'
            );
        }

        return DB::transaction(function () use ($owner, $rental, $data): Rental {
            $locked = Rental::query()
                ->whereKey($rental->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $locked->owner_id === (int) $owner->id, 403);

            if ($locked->status !== RentalStatus::Scheduled) {
                throw ValidationException::withMessages([
                    'rental' => 'Hanya kontrak berstatus Terjadwal yang dapat diubah.',
                ]);
            }

            // Check-in yang sudah tercatat mengunci data kontrak.
            $hasInspection = DB::table('inspections')
                ->where('rental_id', $locked->id)
                ->exists();

            if ($hasInspection) {
                throw ValidationException::withMessages([
                    'rental' => 'Kontrak sudah memiliki data inspeksi sehingga tidak dapat diubah.',
                ]);
            }

            $room = Room::query()
                ->lockForUpdate()
                ->findOrFail($data['room_id']);

            // Kamar baru wajib Kosong. Kamar lama tetap boleh dipertahankan.
            if ((int) $room->id !== (int) $locked->room_id
                && $room->status !== RoomStatus::Available) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tidak tersedia.',
                ]);
            }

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

            $this->assertNoScheduleConflict($room->id, $start, $end, $locked->id);

            $locked->fill([
                'room_id' => $room->id,
                'tenant_id' => $data['tenant_id'],
                'start_date' => $start,
                'end_date' => $end,
                'deposit_amount' => $data['deposit_amount'],
                'notes' => $data['notes'] ?? null,
            ]);
            $locked->save();

            return $locked;
        }, attempts: 3);
    }

    /**
     * Membatalkan kontrak Terjadwal.
     *
     * Kontrak Aktif tidak dibatalkan di sini karena
     * kamar baru dikosongkan melalui proses Check-out.
     */
    public function cancel(
        User $owner,
        Rental $rental,
        ?string $reason = null
    ): Rental {
        if (! $owner->isOwner()) {
            throw new AuthorizationException(
                'Hanya Owner yang dapat membatalkan kontrak.'
            );
        }

        return DB::transaction(function () use ($owner, $rental, $reason): Rental {
            $locked = Rental::query()
                ->whereKey($rental->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $locked->owner_id === (int) $owner->id, 403);

            if (! $locked->canTransitionTo(RentalStatus::Cancelled)) {
                throw ValidationException::withMessages([
                    'rental' => 'Hanya kontrak Terjadwal yang dapat dibatalkan. '
                        . 'Kontrak Aktif diselesaikan melalui Check-out.',
                ]);
            }

            $hasInspection = DB::table('inspections')
                ->where('rental_id', $locked->id)
                ->exists();

            if ($hasInspection) {
                throw ValidationException::withMessages([
                    'rental' => 'Kontrak sudah memiliki data inspeksi sehingga tidak dapat dibatalkan.',
                ]);
            }

            $reason = trim((string) $reason);
            if ($reason !== '') {
                $locked->notes = trim(
                    ($locked->notes ? $locked->notes . "\n" : '')
                    . '[Dibatalkan] ' . $reason
                );
            }

            $locked->status = RentalStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->save();

            return $locked;
        }, attempts: 3);
    }

    /**
     * Kontrak Aktif selalu menghalangi kamar.
     * Kontrak Terjadwal menghalangi bila periodenya beririsan.
     */
    private function assertNoScheduleConflict(
        int $roomId,
        string $start,
        ?string $end,
        ?int $ignoreRentalId = null
    ): void {
        $conflict = Rental::query()
            ->where('room_id', $roomId)
            ->when($ignoreRentalId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreRentalId))
            ->where(function (Builder $query) use ($start, $end) {
                $query->where('status', RentalStatus::Active->value);

                $query->orWhere(function (Builder $scheduled) use ($start, $end) {
                    $scheduled->where('status', RentalStatus::Scheduled->value);

                    $scheduled->where(function (Builder $dates) use ($start) {
                        $dates->whereNull('end_date')
                            ->orWhereDate('end_date', '>=', $start);
                    });

                    if ($end !== null) {
                        $scheduled->whereDate('start_date', '<=', $end);
                    }
                });
            })
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'room_id' => 'Kamar sudah memiliki kontrak pada periode tersebut.',
            ]);
        }
    }
}
