<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\InspectionComparisonService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class InspectionComparisonTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'kosaudit_test'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'kosaudit_test') {
            throw new RuntimeException('DIBATALKAN: test hanya boleh memakai MySQL kosaudit_test.');
        }
        Storage::fake('local');
        $connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            $connection = DB::connection();
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{owner:User, tenant:User, rental_id:int, checkin_id:int, checkout_id:int|null, initial_ids:array<int,int>, final_ids:array<int,int>} */
    private function fixture(string $checkoutStatus = 'completed'): array
    {
        $now = now();
        $code = Str::upper(Str::random(14));
        $owner = User::factory()->create(['role' => UserRole::Owner, 'activated_at' => $now]);
        $tenant = User::factory()->create(['role' => UserRole::Tenant, 'activated_at' => $now]);
        $room = Room::factory()->create([
            'room_number' => 'CMP' . Str::upper(Str::random(6)),
            'status' => $checkoutStatus === 'completed' ? 'kosong' : 'terisi',
        ]);

        $rentalId = DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-CMP-' . $code,
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => $now->copy()->subDays(20)->toDateString(),
            'end_date' => $now->copy()->subDays(1)->toDateString(),
            'deposit_amount' => 500000,
            'status' => $checkoutStatus === 'completed' ? 'checkout_done' : 'active',
            'actual_checkin_at' => $now->copy()->subDays(19),
            'actual_checkout_at' => $checkoutStatus === 'completed' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ciId = DB::table('inspections')->insertGetId([
            'rental_id' => $rentalId,
            'inspected_by' => $owner->id,
            'type' => 'check_in',
            'status' => 'completed',
            'notes' => 'Foto dan kondisi awal.',
            'completed_at' => $now->copy()->subDays(19),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $coId = null;
        if ($checkoutStatus !== 'none') {
            $coId = DB::table('inspections')->insertGetId([
                'rental_id' => $rentalId,
                'inspected_by' => $owner->id,
                'type' => 'check_out',
                'status' => $checkoutStatus,
                'notes' => 'Foto dan kondisi akhir.',
                'completed_at' => $checkoutStatus === 'completed' ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $names = [
            'AC', 'Bantal', 'Dinding', 'Jendela', 'Kasur', 'Kunci Pintu',
            'Kursi', 'Lampu', 'Lantai', 'Lemari', 'Meja', 'Pintu', 'Stop Kontak',
        ];
        $initialIds = [];
        $finalIds = [];
        foreach ($names as $index => $name) {
            $data = [
                'master_item_id' => null,
                'sort_order' => $index + 1,
                'item_name_snapshot' => $name,
                'quantity_snapshot' => $name === 'Stop Kontak' ? 2 : 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $initialIds[] = DB::table('inspection_items')->insertGetId([
                ...$data,
                'inspection_id' => $ciId,
                'condition' => $name === 'Dinding' ? 'lecet' : 'baik',
                'notes' => $name === 'Dinding' ? 'Bekas goresan lama.' : null,
            ]);
            if ($coId !== null) {
                $finalIds[] = DB::table('inspection_items')->insertGetId([
                    ...$data,
                    'inspection_id' => $coId,
                    'condition' => match ($name) {
                        'AC' => 'lecet',
                        'Kasur' => 'rusak',
                        default => 'baik',
                    },
                    'notes' => $name === 'Kasur' ? 'Perlu pemeriksaan kasur.' : null,
                ]);
            }
        }

        return [
            'owner' => $owner, 'tenant' => $tenant, 'rental_id' => $rentalId,
            'checkin_id' => $ciId, 'checkout_id' => $coId,
            'initial_ids' => $initialIds, 'final_ids' => $finalIds,
        ];
    }

    private function comparisonUrl(int $rentalId): string
    {
        return route('inspeksi.komparasi.show', ['rental' => $rentalId]);
    }

    public function test_owner_dapat_melihat_daftar_dengan_status_kesiapan(): void
    {
        $ready = $this->fixture();
        $draft = $this->fixture('draft');
        $other = $this->fixture();
        // Hanya cek kontrak Owner pertama.
        $this->actingAs($ready['owner'])
            ->get(route('inspeksi.komparasi'))
            ->assertOk()
            ->assertSee(Rental::findOrFail($ready['rental_id'])->rental_code)
            ->assertDontSee(Rental::findOrFail($draft['rental_id'])->rental_code)
            ->assertDontSee(Rental::findOrFail($other['rental_id'])->rental_code)
            ->assertSee('Lihat Komparasi');
        $this->actingAs($draft['owner'])
            ->get(route('inspeksi.komparasi'))
            ->assertOk()
            ->assertSee('Check-out masih draft');
    }

    public function test_komparasi_13_item_menghitung_tetap_membaik_dan_memburuk(): void
    {
        $f = $this->fixture();
        $data = app(InspectionComparisonService::class)->compare(Rental::findOrFail($f['rental_id']));
        $this->assertSame([
            'total' => 13,
            'tetap' => 10,
            'membaik' => 1,
            'memburuk' => 2,
            'perlu_verifikasi' => 0,
        ], $data['totals']);
        $this->assertSame('membaik', $data['rows']->firstWhere('item_name', 'Dinding')['result']);
        $this->assertSame('memburuk', $data['rows']->firstWhere('item_name', 'Kasur')['result']);
        $this->actingAs($f['owner'])->get($this->comparisonUrl($f['rental_id']))
            ->assertOk()->assertSee('Hasil Komparasi')->assertSee('Perlu pemeriksaan kasur.');
    }

    public function test_draft_atau_check_out_belum_ada_tidak_dapat_dikomparasikan(): void
    {
        $draft = $this->fixture('draft');
        $missing = $this->fixture('none');
        $this->actingAs($draft['owner'])->get($this->comparisonUrl($draft['rental_id']))->assertNotFound();
        $this->actingAs($missing['owner'])->get($this->comparisonUrl($missing['rental_id']))->assertNotFound();
    }

    public function test_penghuni_tidak_dapat_membuka_komparasi_owner(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['tenant'])->get(route('inspeksi.komparasi'))->assertForbidden();
        $this->actingAs($f['tenant'])->get($this->comparisonUrl($f['rental_id']))->assertForbidden();
    }

    public function test_owner_lain_tidak_dapat_membaca_detail_kontrak(): void
    {
        $f = $this->fixture();
        $otherOwner = User::factory()->create(['role' => UserRole::Owner, 'activated_at' => now()]);
        $this->actingAs($otherOwner)->get($this->comparisonUrl($f['rental_id']))->assertForbidden();
    }

    public function test_snapshot_tidak_cocok_ditandai_perlu_verifikasi(): void
    {
        $f = $this->fixture();
        DB::table('inspection_items')->where('id', $f['final_ids'][4])->update(['quantity_snapshot' => 3]);
        $data = app(InspectionComparisonService::class)->compare(Rental::findOrFail($f['rental_id']));
        $this->assertSame(1, $data['totals']['perlu_verifikasi']);
        $this->assertSame(1, $data['totals']['memburuk']);
        $this->assertSame('perlu_verifikasi', $data['rows']->firstWhere('item_name', 'Kasur')['result']);
    }

    public function test_foto_diakses_dari_route_privat_tanpa_membocorkan_path(): void
    {
        $f = $this->fixture();
        $initialPath = "inspection-evidence/{$f['checkin_id']}/{$f['initial_ids'][0]}/awal.png";
        $finalPath = "checkout-evidence/{$f['checkout_id']}/{$f['final_ids'][0]}/akhir.png";
        $initialPhoto = DB::table('inspection_photos')->insertGetId([
            'inspection_item_id' => $f['initial_ids'][0], 'uploaded_by' => $f['owner']->id,
            'disk' => 'local', 'path' => $initialPath, 'mime_type' => 'image/png',
            'file_size' => 32, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $finalPhoto = DB::table('inspection_photos')->insertGetId([
            'inspection_item_id' => $f['final_ids'][0], 'uploaded_by' => $f['owner']->id,
            'disk' => 'local', 'path' => $finalPath, 'mime_type' => 'image/png',
            'file_size' => 32, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($f['owner'])
            ->get($this->comparisonUrl($f['rental_id']))
            ->assertOk()
            ->assertSee(route('inspeksi.evidence.image', ['inspection' => $f['checkin_id'], 'photo' => $initialPhoto]), false)
            ->assertSee(route('inspeksi.checkout.photo.image', ['rental' => $f['rental_id'], 'photo' => $finalPhoto]), false)
            ->assertDontSee($initialPath)
            ->assertDontSee($finalPath);
    }

    public function test_get_komparasi_tidak_mengubah_inspeksi_kontrak_atau_kamar(): void
    {
        $f = $this->fixture();
        $beforeRental = DB::table('rentals')->where('id', $f['rental_id'])->first();
        $beforeInspection = DB::table('inspections')->where('id', $f['checkin_id'])->first();
        $beforeTotal = DB::table('inspection_items')->whereIn('inspection_id', [$f['checkin_id'], $f['checkout_id']])->count();
        $this->actingAs($f['owner'])->get($this->comparisonUrl($f['rental_id']))->assertOk();
        $this->assertEquals($beforeRental, DB::table('rentals')->where('id', $f['rental_id'])->first());
        $this->assertEquals($beforeInspection, DB::table('inspections')->where('id', $f['checkin_id'])->first());
        $this->assertSame($beforeTotal, DB::table('inspection_items')->whereIn('inspection_id', [$f['checkin_id'], $f['checkout_id']])->count());
    }
}
