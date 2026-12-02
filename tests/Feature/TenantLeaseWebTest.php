<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Modul Penghuni & Sewa (web): detail, ubah, arsip, batal, dan filter riwayat.
 * Memakai fixture sementara dengan rollback di MySQL kosaudit_test.
 * TIDAK melakukan migrate:fresh.
 */
final class TenantLeaseWebTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $conn = DB::connection();
        if ($conn->getDriverName() !== 'mysql'
            || $conn->getDatabaseName() !== 'kosaudit_test'
            || (DB::selectOne('SELECT DATABASE() AS name')->name ?? '') !== 'kosaudit_test') {
            throw new RuntimeException('STOP: TenantLeaseWebTest hanya boleh memakai kosaudit_test.');
        }
    }

    private function person(UserRole $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'activated_at' => now(),
            'phone' => '081234567890',
        ], $attributes));
    }

    private function room(User $owner, string $status = 'kosong'): int
    {
        $now = now();
        $room = [
            'room_number' => 'TL'.Str::upper(Str::random(8)),
            'type' => 'AC',
            'monthly_price' => 1500000,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $room['owner_id'] = $owner->id;
        }

        return (int) DB::table('rooms')->insertGetId($room);
    }

    private function rental(User $owner, User $tenant, int $roomId, string $status = 'scheduled', array $attributes = []): int
    {
        $now = now();

        return (int) DB::table('rentals')->insertGetId(array_merge([
            'rental_code' => 'KOS-TL-'.Str::upper(Str::random(16)),
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => $now->copy()->addDays(3)->toDateString(),
            'end_date' => $now->copy()->addMonths(6)->toDateString(),
            'deposit_amount' => 500000,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes));
    }

    private function updatePayload(int $rentalId, array $overrides = []): array
    {
        $rental = DB::table('rentals')->where('id', $rentalId)->first();

        return array_merge([
            'tenant_id' => $rental->tenant_id,
            'room_id' => $rental->room_id,
            'start_date' => $rental->start_date,
            'end_date' => $rental->end_date,
            'deposit_amount' => $rental->deposit_amount,
            'notes' => $rental->notes,
        ], $overrides);
    }

    /* ---------------------------------------------------------------
     | Penghuni
     * --------------------------------------------------------------- */

    public function test_owner_dapat_melihat_detail_penghuni_dan_kontraknya(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant, ['phone' => '081299998888']);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));
        $code = DB::table('rentals')->where('id', $rentalId)->value('rental_code');

        $this->actingAs($owner)->get(route('penghuni.show', $tenant))
            ->assertOk()
            ->assertSee($tenant->email)
            ->assertSee('081299998888')
            ->assertSee($code)
            ->assertSee('Terjadwal');
    }

    public function test_id_owner_tidak_dapat_dibuka_sebagai_penghuni(): void
    {
        $owner = $this->person(UserRole::Owner);
        $otherOwner = $this->person(UserRole::Owner);

        $this->actingAs($owner)->get(route('penghuni.show', ['tenant' => $otherOwner->id]))
            ->assertNotFound();
        $this->actingAs($owner)->get(route('penghuni.edit', ['tenant' => $otherOwner->id]))
            ->assertNotFound();
    }

    public function test_penghuni_tidak_dapat_membuka_modul_owner(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));

        $this->actingAs($tenant)->get(route('penghuni.show', $tenant))->assertForbidden();
        $this->actingAs($tenant)->put(route('penghuni.update', $tenant), [
            'name' => 'Ubah Sendiri', 'email' => $tenant->email, 'phone' => '081234567890',
        ])->assertForbidden();
        $this->actingAs($tenant)->get(route('sewa.show', ['rental' => $rentalId]))->assertForbidden();
        $this->actingAs($tenant)->post(route('sewa.cancel', ['rental' => $rentalId]))->assertForbidden();
    }

    public function test_owner_dapat_mengubah_data_penghuni_tanpa_mengubah_password(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $oldHash = $tenant->getAuthPassword();

        $this->actingAs($owner)->get(route('penghuni.edit', $tenant))
            ->assertOk()->assertSee($tenant->email)->assertDontSee('name="password"', false);

        $this->actingAs($owner)->put(route('penghuni.update', $tenant), [
            'name' => 'Nama Baru Penghuni',
            'email' => 'baru.'.Str::lower(Str::random(6)).'@kosaudit.test',
            'phone' => '081311112222',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertRedirect(route('penghuni.show', $tenant))
            ->assertSessionHasNoErrors();

        $fresh = $tenant->fresh();
        $this->assertSame('Nama Baru Penghuni', $fresh->name);
        $this->assertSame('081311112222', $fresh->phone);
        $this->assertSame($oldHash, $fresh->getAuthPassword(), 'Password tidak boleh berubah dari form web.');
    }

    public function test_validasi_ubah_penghuni_memberi_pesan_per_field(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $other = $this->person(UserRole::Tenant);

        $this->actingAs($owner)
            ->from(route('penghuni.edit', $tenant))
            ->put(route('penghuni.update', $tenant), [
                'name' => '',
                'email' => $other->email,
                'phone' => 'bukan-nomor',
            ])->assertRedirect(route('penghuni.edit', $tenant))
            ->assertSessionHasErrors(['name', 'email', 'phone']);

        $this->assertSame($tenant->name, $tenant->fresh()->name);
    }

    public function test_penghuni_tanpa_kontrak_dapat_diarsipkan_dan_undangan_dicabut(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant, ['activated_at' => null]);
        DB::table('tenant_invitations')->insert([
            'tenant_id' => $tenant->id,
            'created_by' => $owner->id,
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->delete(route('penghuni.destroy', $tenant))
            ->assertRedirect(route('penghuni.index'));

        $this->assertSoftDeleted('users', ['id' => $tenant->id]);
        $this->assertSame(0, DB::table('tenant_invitations')
            ->where('tenant_id', $tenant->id)->whereNull('revoked_at')->count());
    }

    public function test_penghuni_dengan_riwayat_kontrak_tidak_dapat_diarsipkan(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $this->rental($owner, $tenant, $this->room($owner), 'cancelled');

        $this->actingAs($owner)
            ->from(route('penghuni.show', $tenant))
            ->delete(route('penghuni.destroy', $tenant))
            ->assertRedirect(route('penghuni.show', $tenant))
            ->assertSessionHasErrors('tenant');

        $this->assertNotSoftDeleted('users', ['id' => $tenant->id]);
    }

    /* ---------------------------------------------------------------
     | Sewa
     * --------------------------------------------------------------- */

    public function test_owner_dapat_melihat_detail_kontrak_miliknya(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));
        $code = DB::table('rentals')->where('id', $rentalId)->value('rental_code');

        $this->actingAs($owner)->get(route('sewa.show', ['rental' => $rentalId]))
            ->assertOk()
            ->assertSee($code)
            ->assertSee($tenant->name)
            ->assertSee('Ubah Kontrak')
            ->assertSee('Batalkan Kontrak');
    }

    public function test_owner_lain_tidak_dapat_membuka_atau_mengubah_kontrak(): void
    {
        $owner = $this->person(UserRole::Owner);
        $intruder = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));

        $this->actingAs($intruder)->get(route('sewa.show', ['rental' => $rentalId]))->assertForbidden();
        $this->actingAs($intruder)->get(route('sewa.edit', ['rental' => $rentalId]))->assertForbidden();
        $this->actingAs($intruder)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, ['deposit_amount' => 1]))
            ->assertForbidden();
        $this->actingAs($intruder)->post(route('sewa.cancel', ['rental' => $rentalId]))->assertForbidden();

        $this->assertSame(500000, (int) DB::table('rentals')->where('id', $rentalId)->value('deposit_amount'));
        $this->assertSame('scheduled', DB::table('rentals')->where('id', $rentalId)->value('status'));
    }

    public function test_kontrak_terjadwal_dapat_diubah_tanpa_mengubah_status_kamar(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $oldRoom = $this->room($owner);
        $newRoom = $this->room($owner);
        $rentalId = $this->rental($owner, $tenant, $oldRoom);
        $newRoomNumber = DB::table('rooms')->where('id', $newRoom)->value('room_number');
        $this->actingAs($owner)->get(route('sewa.edit', ['rental' => $rentalId]))
            ->assertOk()->assertSee('kamar saat ini')->assertSee($newRoomNumber);

        $start = now()->addDays(5)->toDateString();
        $end = now()->addMonths(3)->toDateString();

        $this->actingAs($owner)->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, [
            'room_id' => $newRoom,
            'start_date' => $start,
            'end_date' => $end,
            'deposit_amount' => 750000,
            'notes' => 'Pindah kamar sebelum check-in',
        ]))->assertRedirect(route('sewa.show', ['rental' => $rentalId]))
            ->assertSessionHasNoErrors();

        $rental = DB::table('rentals')->where('id', $rentalId)->first();
        $this->assertSame($newRoom, (int) $rental->room_id);
        $this->assertSame($start, (string) $rental->start_date);
        $this->assertSame($end, (string) $rental->end_date);
        $this->assertSame(750000, (int) $rental->deposit_amount);
        $this->assertSame('scheduled', $rental->status);
        $this->assertSame('kosong', DB::table('rooms')->where('id', $oldRoom)->value('status'));
        $this->assertSame('kosong', DB::table('rooms')->where('id', $newRoom)->value('status'));
    }

    public function test_validasi_ubah_kontrak_memberi_pesan_per_field(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));
        $editUrl = route('sewa.edit', ['rental' => $rentalId]);

        $this->actingAs($owner)->from($editUrl)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, [
                'start_date' => now()->addDays(10)->toDateString(),
                'end_date' => now()->addDays(2)->toDateString(),
                'deposit_amount' => 'lima ratus ribu',
            ]))->assertRedirect($editUrl)
            ->assertSessionHasErrors(['end_date', 'deposit_amount']);

        $this->actingAs($owner)->from($editUrl)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, [
                'start_date' => now()->subDays(3)->toDateString(),
            ]))->assertRedirect($editUrl)
            ->assertSessionHasErrors('start_date');
    }

    public function test_tanggal_mulai_lama_yang_sudah_lewat_boleh_dipertahankan(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner), 'scheduled', [
            'start_date' => now()->subDays(2)->toDateString(),
        ]);

        $this->actingAs($owner)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, ['deposit_amount' => 600000]))
            ->assertSessionHasNoErrors();

        $this->assertSame(600000, (int) DB::table('rentals')->where('id', $rentalId)->value('deposit_amount'));
    }

    public function test_pindah_ke_kamar_terisi_atau_bentrok_ditolak(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $other = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));
        $occupied = $this->room($owner, 'terisi');
        $booked = $this->room($owner);
        $this->rental($owner, $other, $booked);

        $this->actingAs($owner)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, ['room_id' => $occupied]))
            ->assertSessionHasErrors('room_id');

        $this->actingAs($owner)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, ['room_id' => $booked]))
            ->assertSessionHasErrors('room_id');
    }

    public function test_kontrak_aktif_tidak_dapat_diubah_atau_dibatalkan(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $roomId = $this->room($owner, 'terisi');
        $rentalId = $this->rental($owner, $tenant, $roomId, 'active');

        $this->actingAs($owner)->get(route('sewa.edit', ['rental' => $rentalId]))
            ->assertRedirect(route('sewa.show', ['rental' => $rentalId]));

        $this->actingAs($owner)
            ->put(route('sewa.update', ['rental' => $rentalId]), $this->updatePayload($rentalId, ['deposit_amount' => 1]))
            ->assertSessionHasErrors('rental');

        $this->actingAs($owner)->post(route('sewa.cancel', ['rental' => $rentalId]))
            ->assertSessionHasErrors('rental');

        $this->assertSame('active', DB::table('rentals')->where('id', $rentalId)->value('status'));
        $this->assertSame('terisi', DB::table('rooms')->where('id', $roomId)->value('status'));
    }

    public function test_kontrak_terjadwal_dapat_dibatalkan(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $roomId = $this->room($owner);
        $rentalId = $this->rental($owner, $tenant, $roomId);

        $this->actingAs($owner)
            ->post(route('sewa.cancel', ['rental' => $rentalId]), ['reason' => 'Penghuni batal pindah'])
            ->assertRedirect(route('sewa.show', ['rental' => $rentalId]))
            ->assertSessionHasNoErrors();

        $rental = DB::table('rentals')->where('id', $rentalId)->first();
        $this->assertSame('cancelled', $rental->status);
        $this->assertNotNull($rental->cancelled_at);
        $this->assertStringContainsString('[Dibatalkan] Penghuni batal pindah', (string) $rental->notes);
        $this->assertSame('kosong', DB::table('rooms')->where('id', $roomId)->value('status'));

        // Pembatalan kedua ditolak.
        $this->actingAs($owner)->post(route('sewa.cancel', ['rental' => $rentalId]))
            ->assertSessionHasErrors('rental');
    }

    public function test_kontrak_dengan_data_inspeksi_tidak_dapat_dibatalkan(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $rentalId = $this->rental($owner, $tenant, $this->room($owner));
        DB::table('inspections')->insert([
            'rental_id' => $rentalId, 'inspected_by' => $owner->id,
            'type' => 'check_in', 'status' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('sewa.cancel', ['rental' => $rentalId]))
            ->assertSessionHasErrors('rental');
        $this->assertSame('scheduled', DB::table('rentals')->where('id', $rentalId)->value('status'));
    }

    public function test_daftar_sewa_memisahkan_aktif_dan_riwayat(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $activeId = $this->rental($owner, $tenant, $this->room($owner));
        $cancelledId = $this->rental($owner, $tenant, $this->room($owner), 'cancelled');
        $activeCode = DB::table('rentals')->where('id', $activeId)->value('rental_code');
        $cancelledCode = DB::table('rentals')->where('id', $cancelledId)->value('rental_code');

        $this->actingAs($owner)->get(route('sewa.index'))
            ->assertOk()->assertSee($activeCode)->assertDontSee($cancelledCode);

        $this->actingAs($owner)->get(route('sewa.index', ['tab' => 'riwayat']))
            ->assertOk()->assertSee($cancelledCode)->assertDontSee($activeCode)
            ->assertSee('Dibatalkan');
    }

    public function test_dropdown_kamar_hanya_menampilkan_kamar_kosong(): void
    {
        $owner = $this->person(UserRole::Owner);
        $empty = $this->room($owner);
        $occupied = $this->room($owner, 'terisi');
        $repair = $this->room($owner, 'butuh_perbaikan');
        $numbers = DB::table('rooms')->whereIn('id', [$empty, $occupied, $repair])->pluck('room_number', 'id');

        $this->actingAs($owner)->get(route('sewa.index'))
            ->assertOk()
            ->assertSee($numbers[$empty])
            ->assertDontSee($numbers[$occupied])
            ->assertDontSee($numbers[$repair]);
    }
}
