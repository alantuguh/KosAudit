<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantDashboardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->ensureTestDatabase();
    }

    /**
     * Pastikan hanya database testing digunakan.
     */
    private function ensureTestDatabase(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'Pengujian harus menggunakan MySQL.'
        );

        $this->assertSame(
            'kosaudit_test',
            $connection->getDatabaseName(),
            'Pengujian tidak boleh menggunakan database development.'
        );

        $this->assertSame(
            'kosaudit_test',
            DB::selectOne(
                'SELECT DATABASE() AS name'
            )->name
        );
    }

    /**
     * Membuat kontrak terjadwal milik satu Penghuni.
     */
    private function createRental(
        User $owner,
        User $tenant
    ): Rental {
        $room = Room::factory()->create([
            'room_number' => 'T' . Str::upper(
                Str::random(8)
            ),
            'status' => 'kosong',
        ]);

        $id = DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-TEST-' . Str::upper(
                Str::random(20)
            ),
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()
                ->addDays(7)
                ->toDateString(),
            'end_date' => now()
                ->addDays(37)
                ->toDateString(),
            'deposit_amount' => 500000,
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Rental::findOrFail($id);
    }

    /**
     * Membuat dua Penghuni dan dua kontrak
     * yang benar-benar berbeda.
     *
     * @return array{User, User, Rental, Rental}
     */
    private function createFixture(): array
    {
        $owner = User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
        ]);

        $tenantA = User::factory()->create([
            'name' => 'Penghuni Pengujian A',
            'role' => UserRole::Tenant,
            'activated_at' => now(),
        ]);

        $tenantB = User::factory()->create([
            'name' => 'Penghuni Pengujian B',
            'role' => UserRole::Tenant,
            'activated_at' => now(),
        ]);

        $rentalA = $this->createRental(
            $owner,
            $tenantA
        );

        $rentalB = $this->createRental(
            $owner,
            $tenantB
        );

        return [
            $tenantA,
            $tenantB,
            $rentalA,
            $rentalB,
        ];
    }

    /**
     * Test 1:
     * Portal Web hanya menampilkan kontrak
     * milik Penghuni yang sedang login.
     */
    public function test_tenant_only_sees_own_contracts_on_web(): void
    {
        [
            $tenantA,
            $tenantB,
            $rentalA,
            $rentalB,
        ] = $this->createFixture();

        // Penghuni A melihat kontraknya sendiri.
        $this->actingAs($tenantA)
            ->get('/portal-penghuni')
            ->assertOk()
            ->assertSee($rentalA->rental_code)
            ->assertDontSee($rentalB->rental_code);

        // Penghuni B melihat kontraknya sendiri.
        $this->actingAs($tenantB)
            ->get('/portal-penghuni')
            ->assertOk()
            ->assertSee($rentalB->rental_code)
            ->assertDontSee($rentalA->rental_code);
    }

    /**
     * Test 2:
     * API Dashboard tidak boleh membocorkan
     * kontrak milik Penghuni lain.
     */
    public function test_tenant_api_does_not_expose_other_contracts(): void
    {
        [
            $tenantA,
            $tenantB,
            $rentalA,
            $rentalB,
        ] = $this->createFixture();

        // API Penghuni A.
        $this->actingAs($tenantA, 'sanctum')
            ->getJson('/api/tenant/dashboard')
            ->assertOk()
            ->assertJsonFragment([
                'rental_code' => $rentalA->rental_code,
            ])
            ->assertJsonMissing([
                'rental_code' => $rentalB->rental_code,
            ]);

        // API Penghuni B.
        $this->actingAs($tenantB, 'sanctum')
            ->getJson('/api/tenant/dashboard')
            ->assertOk()
            ->assertJsonFragment([
                'rental_code' => $rentalB->rental_code,
            ])
            ->assertJsonMissing([
                'rental_code' => $rentalA->rental_code,
            ]);
    }
}
