<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Tahap 12C: 2 skenario integrasi lintas-modul melalui HTTP.
 * Fixture Check-in final dibuat secara eksplisit; tes ini memulai alur
 * dari draft Check-out sampai konfirmasi/revisi deposit, BUKAN UAT browser.
 */
final class FinalQaJourneyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'kosaudit_test'
            || (DB::selectOne('SELECT DATABASE() AS name')->name ?? null) !== 'kosaudit_test') {
            throw new RuntimeException('DIBATALKAN: FinalQaJourneyTest hanya untuk MySQL kosaudit_test.');
        }
        Storage::fake('local');
        $connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (DB::connection()->transactionLevel() > 0) {
                DB::connection()->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{owner:User,tenant:User,rental:Rental,room_id:int,checkin_id:int} */
    private function fixture(): array
    {
        $now = now('Asia/Jakarta');
        $owner = User::factory()->create(['role' => UserRole::Owner, 'activated_at' => $now]);
        $tenant = User::factory()->create(['role' => UserRole::Tenant, 'activated_at' => $now]);
        $roomData = [
            'room_number' => 'QA' . Str::upper(Str::random(6)),
            'type' => 'Standar',
            'monthly_price' => 900000,
            'status' => 'terisi',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $roomData['owner_id'] = $owner->id;
        }
        $roomId = (int) DB::table('rooms')->insertGetId($roomData);
        $rentalId = (int) DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-QA-' . Str::upper(Str::random(16)),
            'owner_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => $now->copy()->subDays(30)->toDateString(),
            'end_date' => $now->copy()->subDay()->toDateString(),
            'deposit_amount' => 500000,
            'status' => 'active',
            'actual_checkin_at' => $now->copy()->subDays(29),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $checkinId = (int) DB::table('inspections')->insertGetId([
            'rental_id' => $rentalId,
            'inspected_by' => $owner->id,
            'type' => 'check_in',
            'status' => 'completed',
            'notes' => 'Fixture QA, bukan data penghuni nyata.',
            'completed_at' => $now->copy()->subDays(29),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $names = ['AC', 'Bantal', 'Dinding', 'Jendela', 'Kasur', 'Kunci Pintu',
            'Kursi', 'Lampu', 'Lantai', 'Lemari', 'Meja', 'Pintu', 'Stop Kontak'];
        foreach ($names as $i => $name) {
            DB::table('inspection_items')->insert([
                'inspection_id' => $checkinId,
                'master_item_id' => null,
                'sort_order' => $i + 1,
                'item_name_snapshot' => $name,
                'quantity_snapshot' => $name === 'Stop Kontak' ? 2 : 1,
                'condition' => 'baik',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        return [
            'owner' => $owner, 'tenant' => $tenant,
            'rental' => Rental::findOrFail($rentalId),
            'room_id' => $roomId, 'checkin_id' => $checkinId,
        ];
    }

    /**
     * Memulai draft dan menyelesaikan Check-out: AC menjadi rusak,
     * foto & catatan diberikan; item lain tetap baik.
     */
    private function completeCheckout(array $f): void
    {
        $id = (int) $f['rental']->id;
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.start', ['rental' => $id]))
            ->assertRedirect(route('inspeksi.checkout.create', ['rental' => $id]));
        $checkoutId = (int) DB::table('inspections')->where('rental_id', $id)
            ->where('type', 'check_out')->value('id');
        $items = DB::table('inspection_items')->where('inspection_id', $checkoutId)
            ->orderBy('sort_order')->get();
        $this->assertCount(13, $items);
        $payload = $items->map(static fn (object $item): array => [
            'inspection_item_id' => (int) $item->id,
            'condition' => $item->item_name_snapshot === 'AC' ? 'rusak' : 'baik',
            'notes' => $item->item_name_snapshot === 'AC' ? 'AC tidak mendingin, perlu pemeriksaan teknisi.' : null,
        ])->all();
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.draft', ['rental' => $id]), [
            'notes' => 'Pemeriksaan akhir QA.', 'items' => $payload,
        ])->assertRedirect(route('inspeksi.checkout.create', ['rental' => $id]));
        $acItem = $items->firstWhere('item_name_snapshot', 'AC');
        $this->assertNotNull($acItem);
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.photo.upload', [
            'rental' => $id, 'item' => $acItem->id,
        ]), ['photo' => UploadedFile::fake()->image('ac-qa.png', 640, 480)])
            ->assertRedirect(route('inspeksi.checkout.create', ['rental' => $id]));
        $this->actingAs($f['owner'])->post(route('inspeksi.checkout.store', ['rental' => $id]), [
            'confirm' => '1',
        ])->assertRedirect(route('inspeksi.index'));
        $this->assertDatabaseHas('rentals', ['id' => $id, 'status' => 'checkout_done']);
        $this->assertDatabaseHas('rooms', ['id' => $f['room_id'], 'status' => 'butuh_perbaikan']);
        $this->assertDatabaseHas('inspections', ['id' => $f['checkin_id'], 'status' => 'completed']);
        $this->actingAs($f['owner'])
            ->get(route('inspeksi.komparasi.show', ['rental' => $id]))->assertOk();
    }

    private function startAndPublish(array $f, int $amount): int
    {
        $rental = (int) $f['rental']->id;
        $this->actingAs($f['owner'])->post(route('deposit.audit.start', ['rental' => $rental]))
            ->assertRedirect(route('deposit.audit.show', ['rental' => $rental]));
        $caseId = (int) DB::table('deposit_cases')->where('rental_id', $rental)->value('id');
        $finding = DB::table('deposit_findings')->where('deposit_case_id', $caseId)->first();
        $this->assertNotNull($finding);
        $this->actingAs($f['owner'])->post(route('deposit.audit.finding', [
            'case' => $caseId, 'finding' => $finding->id,
        ]), [
            'decision' => 'charged',
            'amount' => $amount,
            'reason' => 'Kondisi AC telah diperiksa; biaya diperhitungkan secara manual.',
        ])->assertRedirect(route('deposit.audit.show', ['rental' => $rental]));
        $this->actingAs($f['owner'])
            ->post(route('deposit.audit.publish', ['case' => $caseId]))
            ->assertRedirect(route('deposit.audit.show', ['rental' => $rental]));
        return $caseId;
    }

    public function test_12c_checkout_komparasi_deposit_setuju_dan_catat_transfer(): void
    {
        $f = $this->fixture();
        $this->completeCheckout($f);
        $caseId = $this->startAndPublish($f, 75000);
        $this->assertDatabaseHas('deposit_cases', [
            'id' => $caseId, 'status' => 'awaiting_tenant',
            'deposit_amount' => 500000, 'deduction_total' => 75000,
            'refund_amount' => 425000,
        ]);
        $this->actingAs($f['tenant'])->get(route('deposit.tenant.show', ['case' => $caseId]))
            ->assertOk()->assertSee('425.000');
        $this->actingAs($f['tenant'])->post(route('deposit.tenant.approve', ['case' => $caseId]), [
            'confirm' => '1',
        ])->assertRedirect(route('deposit.tenant.show', ['case' => $caseId]));
        $this->assertDatabaseHas('deposit_cases', ['id' => $caseId, 'status' => 'approved']);
        $this->actingAs($f['owner'])->post(route('deposit.audit.transfer', ['case' => $caseId]), [
            'amount' => 425000,
            'reference' => 'QA-TRANSFER-' . Str::upper(Str::random(10)),
            'transferred_on' => now('Asia/Jakarta')->toDateString(),
            // Bukti transfer wajib agar Penghuni dapat memverifikasi pembayaran.
            'proof' => \Illuminate\Http\UploadedFile::fake()->image('bukti-transfer.jpg', 600, 800),
        ])->assertRedirect(route('deposit.audit.show', ['rental' => $f['rental']->id]));
        $this->assertDatabaseHas('deposit_cases', [
            'id' => $caseId, 'status' => 'paid', 'paid_amount' => 425000,
        ]);
    }

    public function test_12c_keberatan_dan_revisi_tidak_menghapus_versi_lama(): void
    {
        $f = $this->fixture();
        $this->completeCheckout($f);
        $caseId = $this->startAndPublish($f, 75000);
        $this->actingAs($f['tenant'])->post(route('deposit.tenant.dispute', ['case' => $caseId]), [
            'reason' => 'Saya keberatan terhadap nominal biaya AC karena perlu pemeriksaan ulang.',
            'photo' => UploadedFile::fake()->image('bukti-keberatan.png', 640, 480),
        ])->assertRedirect(route('deposit.tenant.show', ['case' => $caseId]));
        $this->assertDatabaseHas('deposit_cases', ['id' => $caseId, 'status' => 'disputed']);
        $this->actingAs($f['owner'])->post(route('deposit.audit.respond', ['case' => $caseId]), [
            'response' => 'Bukti keberatan diterima, biaya diverifikasi ulang dan dikoreksi.',
        ])->assertRedirect(route('deposit.audit.show', ['rental' => $f['rental']->id]));
        $finding = DB::table('deposit_findings')->where('deposit_case_id', $caseId)->first();
        $this->actingAs($f['owner'])->post(route('deposit.audit.finding', [
            'case' => $caseId, 'finding' => $finding->id,
        ]), [
            'decision' => 'charged', 'amount' => 50000,
            'reason' => 'Revisi setelah pemeriksaan bukti keberatan Penghuni.',
        ])->assertRedirect(route('deposit.audit.show', ['rental' => $f['rental']->id]));
        $this->actingAs($f['owner'])->post(route('deposit.audit.publish', ['case' => $caseId]))
            ->assertRedirect(route('deposit.audit.show', ['rental' => $f['rental']->id]));
        $this->assertDatabaseHas('deposit_cases', [
            'id' => $caseId, 'status' => 'awaiting_tenant',
            'revision_no' => 2, 'refund_amount' => 450000,
        ]);
        $this->assertDatabaseHas('deposit_versions', [
            'deposit_case_id' => $caseId, 'revision_no' => 1, 'refund_amount' => 425000,
        ]);
        $this->assertDatabaseHas('deposit_versions', [
            'deposit_case_id' => $caseId, 'revision_no' => 2, 'refund_amount' => 450000,
        ]);
        $this->actingAs($f['tenant'])->post(route('deposit.tenant.approve', ['case' => $caseId]), [
            'confirm' => '1',
        ])->assertRedirect(route('deposit.tenant.show', ['case' => $caseId]));
        $this->assertDatabaseHas('deposit_cases', ['id' => $caseId, 'status' => 'approved']);
    }
}
