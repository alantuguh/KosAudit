<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoomProtectionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Memastikan test tidak menyentuh database development.
     */
    private function ensureTestDatabase(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'Pengujian dibatalkan: harus menggunakan MySQL.'
        );

        $this->assertSame(
            'kosaudit_test',
            $connection->getDatabaseName(),
            'Pengujian dibatalkan: bukan kosaudit_test.'
        );

        $actualDatabase = DB::selectOne(
            'SELECT DATABASE() AS name'
        )->name;

        $this->assertSame(
            'kosaudit_test',
            $actualDatabase,
            'Database MySQL aktif tidak sesuai.'
        );
    }

    /**
     * Membuat data khusus untuk setiap pengujian.
     *
     * Tidak bergantung pada seeder, akun lama,
     * atau kamar 101.
     */
    private function createScheduledRoomFixture(): array
    {
        // Buat akun Owner aktif.
        $owner = User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
        ]);

        // Buat akun Penghuni aktif.
        $tenant = User::factory()->create([
            'role' => UserRole::Tenant,
            'activated_at' => now(),
        ]);

        // Buat kamar pengujian tersendiri.
        $room = Room::factory()->create([
            'room_number' => 'T' . Str::upper(
                Str::random(7)
            ),
            'status' => 'kosong',
        ]);

        // Membuat kontrak terjadwal.
        DB::table('rentals')->insert([
            'rental_code' => 'KOS-T-' . Str::upper(
                Str::random(16)
            ),
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()
                ->addDays(5)
                ->toDateString(),
            'end_date' => now()
                ->addDays(35)
                ->toDateString(),
            'deposit_amount' => 500000,
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $room];
    }

    /**
     * Kamar dengan kontrak terjadwal
     * tidak boleh diperbarui.
     */
    public function test_scheduled_room_cannot_be_updated(): void
    {
        $this->ensureTestDatabase();

        [$owner, $room] =
            $this->createScheduledRoomFixture();

        $originalDescription = $room->description;

        $response = $this
            ->actingAs($owner, 'sanctum')
            ->patchJson(
                "/api/owner/rooms/{$room->id}",
                [
                    'description' =>
                        'Perubahan pengujian',
                ]
            );

        // Aplikasi harus menolak perubahan.
        $response->assertStatus(422);

        $response->assertJsonValidationErrors(
            'room'
        );

        // Data kamar harus tetap sama.
        $this->assertSame(
            $originalDescription,
            $room->fresh()->description
        );
    }

    /**
     * Kamar dengan kontrak terjadwal
     * tidak boleh dihapus.
     */
    public function test_scheduled_room_cannot_be_deleted(): void
    {
        $this->ensureTestDatabase();

        [$owner, $room] =
            $this->createScheduledRoomFixture();

        $response = $this
            ->actingAs($owner, 'sanctum')
            ->deleteJson(
                "/api/owner/rooms/{$room->id}"
            );

        // Penghapusan harus ditolak.
        $response->assertStatus(422);

        $response->assertJsonValidationErrors(
            'room'
        );

        // Kamar tidak boleh terhapus.
        $this->assertNotNull(
            $room->fresh()
        );

        $this->assertNull(
            $room->fresh()->deleted_at
        );
    }
}
