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
 * P8F-04: unggah foto keenam ditolak; foto yang sudah ada dan inspeksi final tetap utuh.
 *
 * Penting: tes ini TIDAK memakai RefreshDatabase / migrate:fresh.
 * Jalankan hanya sesudah migration selesai di database khusus kosaudit_test.
 */
final class InspectionEvidenceLimitTest extends TestCase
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

    public function test_foto_keenam_ditolak_dan_inspeksi_final_tidak_berubah(): void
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

        // 2. Buat lima metadata foto di dalam transaksi tes.
        //    Tidak perlu membuat file fisik karena batas dihitung dari jumlah row.
        for ($i = 1; $i <= 5; $i++) {
            DB::table('inspection_photos')->insert([
                'inspection_item_id' => $itemId,
                'uploaded_by' => $ownerId,
                'disk' => 'local',
                'path' => "inspection-evidence/{$inspectionId}/{$itemId}/seed-{$i}.png",
                'original_name' => null,
                'mime_type' => 'image/png',
                'file_size' => 1024,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->assertSame(5, DB::table('inspection_photos')
            ->where('inspection_item_id', $itemId)->count());

        // 3. Owner mengirim foto valid keenam ke endpoint sungguhan.
        $response = $this->actingAs(User::findOrFail($ownerId))->post(
            route('inspeksi.evidence.upload', [
                'inspection' => $inspectionId,
                'item' => $itemId,
            ]),
            ['photo' => UploadedFile::fake()->image('keenam.png', 120, 120)]
        );

        // 4. Controller harus menolak upload keenam.
        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'photo' => 'Maksimal 5 foto untuk satu item.',
        ]);

        // Jumlah baris tidak bertambah.
        $this->assertSame(5, DB::table('inspection_photos')
            ->where('inspection_item_id', $itemId)->count());

        // File keenam yang sempat ditulis harus sudah dibersihkan.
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
