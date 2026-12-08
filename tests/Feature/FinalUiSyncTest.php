<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Paket UI Tahap 12F, memakai fixture sementara dan rollback MySQL.
 * TIDAK perlu dan TIDAK boleh melakukan migrate:fresh pada kosaudit_dev.
 */
final class FinalUiSyncTest extends TestCase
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
            throw new RuntimeException('STOP: FinalUiSyncTest hanya boleh memakai kosaudit_test.');
        }
    }

    private function person(UserRole $role): User
    {
        return User::factory()->create(['role' => $role, 'activated_at' => now()]);
    }

    /** @return array{room:int,rental:int} */
    private function contract(User $owner, User $tenant, string $status = 'active'): array
    {
        $now = now();
        $room = [
            'room_number' => 'UAT' . Str::upper(Str::random(7)),
            'type' => 'AC',
            'monthly_price' => 1500000,
            'status' => $status === 'active' ? 'terisi' : 'kosong',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $room['owner_id'] = $owner->id;
        }
        $roomId = (int) DB::table('rooms')->insertGetId($room);
        $rentalId = (int) DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-F12-' . Str::upper(Str::random(16)),
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => $now->copy()->subDays(10)->toDateString(),
            'end_date' => $now->copy()->subDay()->toDateString(),
            'deposit_amount' => 500000,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return ['room' => $roomId, 'rental' => $rentalId];
    }

    public function test_12f_route_role_tetap_terlindungi(): void
    {
        foreach (['dashboard', 'penghuni.index', 'sewa.index', 'inspeksi.index'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:owner', $route->gatherMiddleware());
        }
        foreach (['portal.dashboard', 'mobile.beranda', 'mobile.kondisi',
            'mobile.deposit', 'portal.inspection.photo'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:tenant', $route->gatherMiddleware());
        }
    }

    public function test_12f_dashboard_owner_menggunakan_data_operasional(): void
    {
        $owner = $this->person(UserRole::Owner);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            // Tampilan klasik: tabel "Aktivitas Terbaru" + kartu "Keberatan Penghuni".
            ->assertSee('Aktivitas Terbaru')
            ->assertSee('Keberatan Penghuni')
            ->assertDontSee('Dinda Kirana')
            ->assertDontSee('Melisa Putri');
    }

    public function test_12f_penghuni_memiliki_ringkasan_kontrak_owner(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $r = $this->contract($owner, $tenant);
        $roomNo = DB::table('rooms')->where('id', $r['room'])->value('room_number');
        $this->actingAs($owner)->get(route('penghuni.index'))
            ->assertOk()->assertSee($tenant->email)->assertSee($roomNo);
    }

    public function test_12f_owner_kontrak_menampilkan_aksi_checkout_yang_layak(): void
    {
        $owner = $this->person(UserRole::Owner);
        $tenant = $this->person(UserRole::Tenant);
        $r = $this->contract($owner, $tenant);
        DB::table('inspections')->insert([
            'rental_id' => $r['rental'], 'inspected_by' => $owner->id,
            'type' => 'check_in', 'status' => 'completed',
            'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->get(route('sewa.index'))
            ->assertOk()->assertSee('Mulai Check-out');
    }

    public function test_12f_portal_penghuni_tidak_bocor_kontrak_orang_lain(): void
    {
        $owner = $this->person(UserRole::Owner);
        $a = $this->person(UserRole::Tenant);
        $b = $this->person(UserRole::Tenant);
        $ra = $this->contract($owner, $a);
        $rb = $this->contract($owner, $b);
        $ownCode = DB::table('rentals')->where('id', $ra['rental'])->value('rental_code');
        $otherCode = DB::table('rentals')->where('id', $rb['rental'])->value('rental_code');
        foreach (['portal.dashboard', 'mobile.beranda', 'mobile.kondisi', 'mobile.deposit'] as $route) {
            $this->actingAs($a)->get(route($route))->assertOk()
                ->assertSee($ownCode)->assertDontSee($otherCode);
        }
    }

    public function test_12f_mobile_tidak_menampilkan_hitung_mundur_palsu(): void
    {
        $tenant = $this->person(UserRole::Tenant);
        foreach (['mobile.beranda', 'mobile.kondisi', 'mobile.deposit'] as $route) {
            $this->actingAs($tenant)->get(route($route))->assertOk()
                ->assertDontSee('23 jam 45 menit')
                ->assertDontSee('Kamar 104');
        }
    }

    public function test_12f_foto_final_hanya_dapat_dilihat_penghuni_pemilik(): void
    {
        Storage::fake('local');
        $owner = $this->person(UserRole::Owner);
        $a = $this->person(UserRole::Tenant);
        $b = $this->person(UserRole::Tenant);
        $r = $this->contract($owner, $a);
        $inspection = (int) DB::table('inspections')->insertGetId([
            'rental_id' => $r['rental'], 'inspected_by' => $owner->id,
            'type' => 'check_in', 'status' => 'completed',
            'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $item = (int) DB::table('inspection_items')->insertGetId([
            'inspection_id' => $inspection, 'sort_order' => 1,
            'item_name_snapshot' => 'Kasur', 'quantity_snapshot' => 1,
            'condition' => 'baik', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $path = 'qa/private-' . Str::random(12) . '.png';
        Storage::disk('local')->put($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+bGZsAAAAASUVORK5CYII='
        ));
        $photo = (int) DB::table('inspection_photos')->insertGetId([
            'inspection_item_id' => $item, 'uploaded_by' => $owner->id,
            'disk' => 'local', 'path' => $path,
            'mime_type' => 'image/png', 'file_size' => 68,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $url = route('portal.inspection.photo', ['photo'=>$photo]);
        $this->actingAs($b)->get($url)->assertNotFound();

$response = $this->actingAs($a)
    ->get($url)
    ->assertOk();

// Periksa isi direktif cache, bukan urutannya.
$headers = $response->headers;

$this->assertTrue(
    $headers->hasCacheControlDirective('private')
);

$this->assertTrue(
    $headers->hasCacheControlDirective('no-store')
);

$this->assertSame(
    '0',
    (string) $headers->getCacheControlDirective('max-age')
);

$this->assertFalse(
    $headers->hasCacheControlDirective('public')
);

    }

    public function test_12f_legacy_form_tidak_menampilkan_form_palsu(): void
    {
        $owner = $this->person(UserRole::Owner);
        $this->actingAs($owner)->get(route('inspeksi.create'))->assertOk()
            ->assertSee('Buka Daftar Inspeksi')
            ->assertDontSee('Backend belum menyediakan penyimpanan inspeksi');
    }
}
