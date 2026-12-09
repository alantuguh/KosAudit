<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\MasterItem;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** CRUD web Data Kamar (ubah/hapus) dan Barang Inventaris. */
final class RoomAndInventoryCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => UserRole::Owner, 'activated_at' => now()]);
    }

    private function tenant(): User
    {
        return User::factory()->create(['role' => UserRole::Tenant, 'activated_at' => now()]);
    }

    private function room(string $number = 'A01'): Room
    {
        return Room::query()->create([
            'room_number' => $number, 'type' => 'Standar', 'monthly_price' => 900000, 'status' => 'kosong',
        ]);
    }

    private function rental(Room $room, User $owner, string $status): void
    {
        DB::table('rentals')->insert([
            'rental_code' => 'KOS-T-' . $room->id . '-' . $status, 'owner_id' => $owner->id,
            'tenant_id' => $this->tenant()->id, 'room_id' => $room->id,
            'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(60)->toDateString(),
            'deposit_amount' => 500000, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_owner_can_edit_room_and_sync_items(): void
    {
        $owner = $this->owner();
        $room = $this->room();
        $kasur = MasterItem::query()->create(['name' => 'Kasur']);
        $lemari = MasterItem::query()->create(['name' => 'Lemari']);
        $room->masterItems()->sync([$kasur->id => ['quantity' => 1]]);

        $this->actingAs($owner)->get(route('kamar.show', $room->room_number))
            ->assertOk()->assertSee('Ubah Kamar')->assertSee('Hapus Kamar');
        $this->actingAs($owner)->get(route('kamar.edit', $room))
            ->assertOk()->assertSee('Simpan Perubahan')->assertSee('Lemari');

        $this->actingAs($owner)->put(route('kamar.update', $room), [
            'room_number' => 'A02', 'type' => 'AC', 'monthly_price' => 1200000, 'status' => 'butuh_perbaikan',
            'description' => 'Lantai 2', 'items_sync' => 1,
            'items' => [1 => ['master_item_id' => $lemari->id, 'quantity' => 2]],
        ])->assertRedirect(route('kamar.show', 'A02'));

        $room->refresh()->load('masterItems');
        $this->assertSame('A02', $room->room_number);
        $this->assertSame(1200000, (int) $room->monthly_price);
        $this->assertSame([$lemari->id], $room->masterItems->pluck('id')->all());
        $this->assertSame(2, (int) $room->masterItems->first()->pivot->quantity);
        $this->assertDatabaseHas('activity_logs', ['action' => 'kamar.ubah']);

        // Semua barang dikosongkan.
        $this->actingAs($owner)->put(route('kamar.update', $room), [
            'room_number' => 'A02', 'type' => 'AC', 'monthly_price' => 1200000, 'status' => 'kosong', 'items_sync' => 1,
        ])->assertRedirect();
        $this->assertCount(0, $room->refresh()->masterItems);
    }

    public function test_room_with_scheduled_rental_cannot_be_edited_or_deleted(): void
    {
        $owner = $this->owner();
        $room = $this->room();
        $this->rental($room, $owner, 'scheduled');

        $this->actingAs($owner)->get(route('kamar.show', $room->room_number))
            ->assertOk()->assertDontSee('Ubah Kamar')->assertDontSee('Hapus Kamar');
        $this->actingAs($owner)->get(route('kamar.edit', $room))->assertOk()->assertSee('kontrak');

        $this->actingAs($owner)->from(route('kamar.edit', $room))->put(route('kamar.update', $room), [
            'room_number' => 'Z99', 'type' => 'AC', 'monthly_price' => 1, 'items_sync' => 1,
        ])->assertSessionHasErrors('room');
        $this->assertSame('A01', $room->refresh()->room_number);

        $this->actingAs($owner)->delete(route('kamar.destroy', $room))->assertSessionHasErrors('room');
        $this->assertNotSoftDeleted('rooms', ['id' => $room->id]);
    }

    public function test_room_with_finished_rental_history_cannot_be_deleted(): void
    {
        $owner = $this->owner();
        $room = $this->room();
        $this->rental($room, $owner, 'completed');

        $this->actingAs($owner)->delete(route('kamar.destroy', $room))->assertSessionHasErrors('room');
        $this->assertNotSoftDeleted('rooms', ['id' => $room->id]);
    }

    public function test_owner_can_delete_unused_room(): void
    {
        $owner = $this->owner();
        $room = $this->room();

        $this->actingAs($owner)->delete(route('kamar.destroy', $room))
            ->assertRedirect(route('kamar.index'))->assertSessionHas('success');
        $this->assertSoftDeleted('rooms', ['id' => $room->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'kamar.hapus']);
    }

    public function test_owner_manages_inventory_items(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('barang.index'))->assertOk()->assertSee('Belum ada barang inventaris');

        $this->actingAs($owner)->post(route('barang.store'), ['name' => 'Kipas Angin', 'description' => 'Dinding'])
            ->assertRedirect(route('barang.index'));
        $item = MasterItem::query()->where('name', 'Kipas Angin')->firstOrFail();

        $this->actingAs($owner)->from(route('barang.index'))
            ->post(route('barang.store'), ['name' => 'Kipas Angin', '_form' => 'tambah'])
            ->assertSessionHasErrors('name');

        $this->actingAs($owner)->put(route('barang.update', $item), ['name' => 'Kipas Dinding'])
            ->assertRedirect(route('barang.index'));
        $this->assertSame('Kipas Dinding', $item->refresh()->name);

        $this->actingAs($owner)->get(route('barang.index'))->assertOk()->assertSee('Kipas Dinding');

        $this->actingAs($owner)->delete(route('barang.destroy', $item))->assertRedirect(route('barang.index'));
        $this->assertSoftDeleted('master_items', ['id' => $item->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'barang.arsip']);
    }

    public function test_tenant_cannot_access_room_and_inventory_management(): void
    {
        $tenant = $this->tenant();
        $room = $this->room();
        $item = MasterItem::query()->create(['name' => 'Meja']);

        $this->actingAs($tenant)->get(route('kamar.edit', $room))->assertForbidden();
        $this->actingAs($tenant)->put(route('kamar.update', $room), ['room_number' => 'X'])->assertForbidden();
        $this->actingAs($tenant)->delete(route('kamar.destroy', $room))->assertForbidden();
        $this->actingAs($tenant)->get(route('barang.index'))->assertForbidden();
        $this->actingAs($tenant)->post(route('barang.store'), ['name' => 'Y'])->assertForbidden();
        $this->actingAs($tenant)->delete(route('barang.destroy', $item))->assertForbidden();
        $this->assertNotSoftDeleted('rooms', ['id' => $room->id]);
    }

    public function test_checkin_form_only_for_own_scheduled_rental(): void
    {
        $owner = $this->owner();
        $other = $this->owner();
        $room = $this->room();
        $this->rental($room, $owner, 'completed');
        $rentalId = (int) DB::table('rentals')->value('id');

        $this->actingAs($other)->get(route('inspeksi.checkin.create', $rentalId))->assertForbidden();
        $this->actingAs($owner)->get(route('inspeksi.checkin.create', $rentalId))
            ->assertRedirect(route('sewa.show', $rentalId))->assertSessionHas('info');
    }

    public function test_rate_limits_do_not_share_one_bucket_per_user(): void
    {
        $tenant = $this->tenant();
        // Enam pesan diskusi (batas 20/menit) tidak boleh menghabiskan jatah keberatan (batas 5/menit).
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($tenant)->post(route('deposit.comment.store', ['case' => 999999]), ['body' => 'Tes pesan']);
        }
        $response = $this->actingAs($tenant)->post(route('deposit.tenant.dispute', ['case' => 999999]), ['reason' => 'Tes keberatan']);
        $this->assertNotSame(429, $response->getStatusCode());
    }

    public function test_web_pages_send_basic_security_headers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
