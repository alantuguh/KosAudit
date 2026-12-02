<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** 9B replaces legacy 9A test: finalisasi wajib melalui draft/foto. */
final class CheckOutFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $conn = DB::connection();
        if ($conn->getDriverName() !== 'mysql' || $conn->getDatabaseName() !== 'kosaudit_test') {
            throw new RuntimeException('DIBATALKAN: wajib MySQL/kosaudit_test.');
        }
        Storage::fake('local');
        $conn->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            $conn = DB::connection();
            if ($conn->transactionLevel() > 0) {
                $conn->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{owner:User, rental_id:int, room_id:int, checkin_id:int, item_ids:array<int,int>} */
    private function fixture(int $endDateOffset = 0): array
    {
        $now = now('Asia/Jakarta');
        $code = Str::upper(Str::random(12));

        $ownerId = DB::table('users')->insertGetId([
            'name' => 'Owner Uji Checkout',
            'email' => "owner-checkout-{$code}@example.test",
            'phone' => '08' . random_int(100000000, 999999999),
            'role' => 'owner',
            'password' => Hash::make(Str::random(32)),
            'activated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $tenantId = DB::table('users')->insertGetId([
            'name' => 'Penghuni Uji Checkout',
            'email' => "tenant-checkout-{$code}@example.test",
            'phone' => '08' . random_int(100000000, 999999999),
            'role' => 'tenant',
            'password' => Hash::make(Str::random(32)),
            'activated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $room = [
            'room_number' => 'CO' . Str::upper(Str::random(6)),
            'type' => 'Standar',
            'monthly_price' => 1000000,
            'status' => 'terisi',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $room['owner_id'] = $ownerId;
        }
        $roomId = DB::table('rooms')->insertGetId($room);

        $rentalId = DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-CO-' . $code,
            'owner_id' => $ownerId,
            'tenant_id' => $tenantId,
            'room_id' => $roomId,
            'start_date' => $now->copy()->subDays(12)->toDateString(),
            'end_date' => $now->copy()->addDays($endDateOffset)->toDateString(),
            'deposit_amount' => 500000,
            'status' => 'active',
            'actual_checkin_at' => $now->copy()->subDays(10),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $checkinId = DB::table('inspections')->insertGetId([
            'rental_id' => $rentalId,
            'inspected_by' => $ownerId,
            'type' => 'check_in',
            'status' => 'completed',
            'notes' => 'Check-in final fixture.',
            'completed_at' => $now->copy()->subDays(10),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $names = [
            'AC', 'Bantal', 'Dinding', 'Jendela', 'Kasur', 'Kunci Pintu',
            'Kursi', 'Lampu', 'Lantai', 'Lemari', 'Meja', 'Pintu', 'Stop Kontak',
        ];
        $itemIds = [];
        foreach ($names as $index => $name) {
            $itemIds[] = DB::table('inspection_items')->insertGetId([
                'inspection_id' => $checkinId,
                'master_item_id' => null,
                'sort_order' => $index + 1,
                'item_name_snapshot' => $name,
                'quantity_snapshot' => $name === 'Stop Kontak' ? 2 : 1,
                'condition' => $name === 'Dinding' ? 'lecet' : 'baik',
                'notes' => $name === 'Dinding' ? 'Bekas cat lama.' : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return [
            'owner' => User::findOrFail($ownerId),
            'rental_id' => $rentalId,
            'room_id' => $roomId,
            'checkin_id' => $checkinId,
            'item_ids' => $itemIds,
        ];
    }


    private function draftId(int $rentalId): int
    {
        return (int) DB::table('inspections')->where('rental_id', $rentalId)
            ->where('type', 'check_out')->value('id');
    }

    private function draftItems(int $rentalId): array
    {
        return DB::table('inspection_items')->where('inspection_id', $this->draftId($rentalId))
            ->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function beginDraft(array $f): void
    {
        $this->actingAs($f['owner'])
            ->post(route('inspeksi.checkout.start', ['rental' => $f['rental_id']]))
            ->assertRedirect(route('inspeksi.checkout.create', ['rental' => $f['rental_id']]));
    }

    private function payload(array $ids, ?int $damagedId = null, ?string $damageCondition = 'rusak', ?string $damageNotes = 'Perlu diperbaiki.'): array
    {
        return [
            'notes' => 'Pemeriksaan akhir pengujian.',
            'items' => array_map(fn (int $id) => [
                'inspection_item_id' => $id,
                'condition' => $id === $damagedId ? $damageCondition : 'baik',
                'notes' => $id === $damagedId ? $damageNotes : null,
            ], $ids),
        ];
    }

    private function save(array $f, array $payload): void
    {
        $this->actingAs($f['owner'])->post(
            route('inspeksi.checkout.draft', ['rental' => $f['rental_id']]), $payload
        )->assertRedirect(route('inspeksi.checkout.create', ['rental' => $f['rental_id']]));
    }

    private function upload(array $f, int $itemId): void
    {
        $this->actingAs($f['owner'])->post(
            route('inspeksi.checkout.photo.upload', ['rental' => $f['rental_id'], 'item' => $itemId]),
            ['photo' => UploadedFile::fake()->image('bukti.png', 640, 480)]
        )->assertRedirect(route('inspeksi.checkout.create', ['rental' => $f['rental_id']]));
    }

    private function finish(array $f): void
    {
        $this->actingAs($f['owner'])->post(
            route('inspeksi.checkout.store', ['rental' => $f['rental_id']]), ['confirm' => '1']
        )->assertRedirect(route('inspeksi.index'));
    }

    public function test_draft_terbuat_tanpa_mengubah_kontrak_kamar_atau_checkin(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $id = $this->draftId($f['rental_id']);
        $this->assertGreaterThan(0, $id);
        $this->assertDatabaseHas('inspections', ['id' => $id, 'status' => 'draft', 'type' => 'check_out']);
        $this->assertSame(13, DB::table('inspection_items')->where('inspection_id', $id)->count());
        $this->assertSame(13, DB::table('inspection_items')->where('inspection_id', $id)->whereNull('condition')->count());
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'active']);
        $this->assertDatabaseHas('rooms', ['id' => $f['room_id'], 'status' => 'terisi']);
        $this->assertDatabaseHas('inspections', ['id' => $f['checkin_id'], 'status' => 'completed']);
    }

    public function test_draft_dapat_disimpan_dan_diedit_tanpa_finalisasi(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->save($f, $this->payload($ids));
        $payload = $this->payload($ids);
        $payload['items'][0]['condition'] = 'lecet';
        $payload['items'][0]['notes'] = 'Gores ringan.';
        $this->save($f, $payload);
        $this->assertDatabaseHas('inspection_items', ['id' => $ids[0], 'condition' => 'lecet']);
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'active']);
        $this->assertDatabaseHas('inspections', ['id' => $this->draftId($f['rental_id']), 'status' => 'draft']);
    }

    public function test_checkout_bersih_menyimpan_13_item_dan_kamar_kosong(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $this->save($f, $this->payload($this->draftItems($f['rental_id'])));
        $this->finish($f);
        $id = $this->draftId($f['rental_id']);
        $this->assertDatabaseHas('inspections', ['id' => $id, 'status' => 'completed']);
        $this->assertSame(13, DB::table('inspection_items')->where('inspection_id', $id)->count());
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'checkout_done']);
        $this->assertNotNull(DB::table('rentals')->where('id', $f['rental_id'])->value('actual_checkout_at'));
        $this->assertDatabaseHas('rooms', ['id' => $f['room_id'], 'status' => 'kosong']);
        $this->assertDatabaseHas('inspections', ['id' => $f['checkin_id'], 'status' => 'completed']);
        $this->assertSame(13, DB::table('inspection_items')->where('inspection_id', $f['checkin_id'])->count());
    }

    public function test_checkout_barang_rusak_dengan_catatan_dan_foto_menjadi_butuh_perbaikan(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->save($f, $this->payload($ids, $ids[0]));
        $this->upload($f, $ids[0]);
        $this->finish($f);
        $this->assertDatabaseHas('rooms', ['id' => $f['room_id'], 'status' => 'butuh_perbaikan']);
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'checkout_done']);
        $this->assertDatabaseHas('inspection_items', ['id' => $f['item_ids'][0], 'condition' => 'baik']);
        $this->assertSame(1, DB::table('inspection_photos')->where('inspection_item_id', $ids[0])->count());
    }

    public function test_checkout_kedua_ditolak(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $this->save($f, $this->payload($this->draftItems($f['rental_id'])));
        $this->finish($f);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.store', ['rental' => $f['rental_id']]),
            ['confirm' => '1'])->assertSessionHasErrors('inspection');
        $this->assertSame(1, DB::table('inspections')->where('rental_id', $f['rental_id'])
            ->where('type', 'check_out')->count());
    }

    public function test_checkout_sebelum_tanggal_akhir_ditolak(): void
    {
        $f = $this->fixture(3);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.start', ['rental' => $f['rental_id']]))
            ->assertSessionHasErrors('inspection');
        $this->assertSame(0, DB::table('inspections')->where('rental_id', $f['rental_id'])
            ->where('type', 'check_out')->count());
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'active']);
    }

    public function test_item_hilang_dari_payload_ditolak(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.draft', ['rental' => $f['rental_id']]),
            $this->payload(array_slice($ids, 0, 12)))->assertSessionHasErrors('items');
        $this->assertSame(13, DB::table('inspection_items')->where('inspection_id', $this->draftId($f['rental_id']))->count());
    }

    public function test_barang_rusak_tanpa_catatan_ditolak(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->save($f, $this->payload($ids, $ids[0], 'rusak', null));
        $this->upload($f, $ids[0]);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.store', ['rental' => $f['rental_id']]),
            ['confirm' => '1'])->assertSessionHasErrors('items');
        $this->assertDatabaseHas('inspections', ['id' => $this->draftId($f['rental_id']), 'status' => 'draft']);
    }

    public function test_barang_rusak_tanpa_foto_ditolak(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->save($f, $this->payload($ids, $ids[0]));
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.store', ['rental' => $f['rental_id']]),
            ['confirm' => '1'])->assertSessionHasErrors('items');
        $this->assertDatabaseHas('rentals', ['id' => $f['rental_id'], 'status' => 'active']);
    }

    public function test_foto_keenam_ditolak_dan_tidak_menyisakan_file(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $itemId = $this->draftItems($f['rental_id'])[0];
        for ($i=0; $i<5; $i++) { $this->upload($f, $itemId); }
        $this->actingAs($f['owner'])->post(
            route('inspeksi.checkout.photo.upload', ['rental' => $f['rental_id'], 'item' => $itemId]),
            ['photo' => UploadedFile::fake()->image('kelebihan.png', 640, 480)]
        )->assertSessionHasErrors('photo');
        $this->assertSame(5, DB::table('inspection_photos')->where('inspection_item_id', $itemId)->count());
        $this->assertCount(5, Storage::disk('local')->allFiles());
    }

    public function test_owner_lain_tidak_dapat_akses_checkout(): void
    {
        $f = $this->fixture();
        $now = now('Asia/Jakarta');
        $ownerId = DB::table('users')->insertGetId([
            'name' => 'Owner Lain', 'email' => 'other-'.Str::random(8).'@example.test',
            'phone' => '081230000099', 'role' => 'owner',
            'password' => Hash::make(Str::random(20)), 'activated_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $otherOwner = User::findOrFail($ownerId);
        $this->actingAs($otherOwner)->get(route('inspeksi.checkout.create', ['rental' => $f['rental_id']]))->assertForbidden();
        $this->actingAs($otherOwner)->post(route('inspeksi.checkout.start', ['rental' => $f['rental_id']]))->assertForbidden();
    }

    public function test_tenant_ditolak_mengunggah_foto(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $itemId = $this->draftItems($f['rental_id'])[0];
        $tenant = User::findOrFail(DB::table('rentals')->where('id', $f['rental_id'])->value('tenant_id'));
        $this->actingAs($tenant)->post(route('inspeksi.checkout.photo.upload', [
            'rental' => $f['rental_id'], 'item' => $itemId
        ]), ['photo' => UploadedFile::fake()->image('bukti.png')])->assertForbidden();
        $this->assertSame(0, DB::table('inspection_photos')->where('inspection_item_id', $itemId)->count());
    }

    public function test_upload_setelah_final_ditolak(): void
    {
        $f = $this->fixture();
        $this->beginDraft($f);
        $ids = $this->draftItems($f['rental_id']);
        $this->save($f, $this->payload($ids));
        $this->finish($f);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.photo.upload', [
            'rental' => $f['rental_id'], 'item' => $ids[0]
        ]), ['photo' => UploadedFile::fake()->image('terlambat.png')])->assertSessionHasErrors('inspection');
        $this->assertSame(0, DB::table('inspection_photos')->where('inspection_item_id', $ids[0])->count());
    }

    public function test_foto_asing_pada_item_atau_url_ditolak(): void
    {
        $a = $this->fixture(); $b = $this->fixture();
        $this->beginDraft($a); $this->beginDraft($b);
        $aItem = $this->draftItems($a['rental_id'])[0];
        $bItem = $this->draftItems($b['rental_id'])[0];
        $this->actingAs($a['owner'])->post(route('inspeksi.checkout.photo.upload', [
            'rental' => $a['rental_id'], 'item' => $bItem
        ]), ['photo' => UploadedFile::fake()->image('bukti.png')])->assertNotFound();
        $this->upload($b, $bItem);
        $photoId = (int) DB::table('inspection_photos')->where('inspection_item_id', $bItem)->value('id');
        $this->actingAs($a['owner'])->get(route('inspeksi.checkout.photo.image', [
            'rental' => $a['rental_id'], 'photo' => $photoId
        ]))->assertNotFound();
        $this->assertSame(0, DB::table('inspection_photos')->where('inspection_item_id', $aItem)->count());
    }
}
