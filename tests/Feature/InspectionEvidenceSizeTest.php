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

/**
 * P8F-03: validasi ukuran >3 MB; gambar valid berdimensi kecil tetap ditolak.
 *
 * Penting: tes ini TIDAK memakai RefreshDatabase / migrate:fresh.
 * Jalankan hanya sesudah migration selesai di database khusus kosaudit_test.
 */
final class InspectionEvidenceSizeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();

        // Pengaman dijalankan SEBELUM ada transaksi atau penulisan data.
        if (
            $connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'kosaudit_test'
        ) {
            throw new RuntimeException(
                'PENGUJIAN DIBATALKAN: koneksi harus MySQL database kosaudit_test. ' .
                'Koneksi saat ini: ' . $connection->getDriverName() . '/' . $connection->getDatabaseName()
            );
        }

        // Semua insert pengujian dibatalkan setelah tes; tidak menyentuh data dev.
        $connection->beginTransaction();

        // File upload diarahkan ke storage palsu, bukan storage foto asli.
        Storage::fake('local');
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

    public function test_foto_lebih_dari_tiga_mb_ditolak_tanpa_mengubah_inspeksi(): void
    {
        $now = now();
        $suffix = strtolower(Str::random(12));

        // 1. Buat fixture sendiri pada database TEST, tidak memakai rental ID 3 asli.
        $ownerId = DB::table('users')->insertGetId([
            'name' => 'Owner Pengujian Foto',
            'email' => "owner-foto-{$suffix}@example.test",
            'phone' => '081230000001',
            'role' => 'owner',
            'password' => Hash::make(Str::random(32)),
            'activated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $tenantId = DB::table('users')->insertGetId([
            'name' => 'Penghuni Pengujian Foto',
            'email' => "tenant-foto-{$suffix}@example.test",
            'phone' => '081230000002',
            'role' => 'tenant',
            'password' => Hash::make(Str::random(32)),
            'activated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $roomData = [
            'room_number' => 'T' . strtoupper(Str::random(7)),
            'type' => 'Standar',
            'monthly_price' => 1000000,
            'status' => 'terisi',
            'created_at' => $now,
            'updated_at' => $now,
        ];

        // Tetap kompatibel bila skema rooms ternyata memiliki owner_id.
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $roomData['owner_id'] = $ownerId;
        }

        $roomId = DB::table('rooms')->insertGetId($roomData);

        $rentalId = DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-TEST-' . strtoupper(Str::random(12)),
            'owner_id' => $ownerId,
            'tenant_id' => $tenantId,
            'room_id' => $roomId,
            'start_date' => $now->toDateString(),
            'end_date' => $now->copy()->addDays(5)->toDateString(),
            'deposit_amount' => 500000,
            'status' => 'active',
            'actual_checkin_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $inspectionId = DB::table('inspections')->insertGetId([
            'rental_id' => $rentalId,
            'inspected_by' => $ownerId,
            'type' => 'check_in',
            'status' => 'completed',
            'notes' => 'Pemeriksaan awal pengujian.',
            'completed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $itemId = DB::table('inspection_items')->insertGetId([
            'inspection_id' => $inspectionId,
            'master_item_id' => null,
            'sort_order' => 1,
            'item_name_snapshot' => 'AC',
            'quantity_snapshot' => 1,
            'condition' => 'baik',
            'notes' => 'Kondisi awal baik.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 2. Gambar PNG berukuran 3500 KB (3,42 MiB), dimensi 800x600.
        // Fake size diterapkan oleh Laravel, sehingga tidak membebani upload nyata.
        $oversizeImage = UploadedFile::fake()
            ->image('foto-terlalu-besar.png', 800, 600)
            ->size(3500);

        $this->assertGreaterThan(3072, $oversizeImage->getSize() / 1024);

        $response = $this->actingAs(User::findOrFail($ownerId))->post(
            route('inspeksi.evidence.upload', [
                'inspection' => $inspectionId,
                'item' => $itemId,
            ]),
            ['photo' => $oversizeImage]
        );

        // 3. Memastikan penolakan benar-benar berasal dari batas ukuran,
        // bukan dari batas resolusi gambar.
        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'photo' => 'Ukuran foto maksimal 3 MB.',
        ]);

        // 4. Tidak ada foto baru maupun file di storage palsu.
        $this->assertSame(0, DB::table('inspection_photos')
            ->where('inspection_item_id', $itemId)->count());

        $this->assertSame([], Storage::disk('local')->allFiles(
            "inspection-evidence/{$inspectionId}/{$itemId}"
        ));

        // Snapshot dan status final tetap utuh.
        $this->assertDatabaseHas('inspections', [
            'id' => $inspectionId,
            'status' => 'completed',
            'type' => 'check_in',
        ]);
        $this->assertDatabaseHas('inspection_items', [
            'id' => $itemId,
            'condition' => 'baik',
            'quantity_snapshot' => 1,
        ]);
        $this->assertDatabaseHas('rentals', [
            'id' => $rentalId,
            'status' => 'active',
        ]);
    }
}
