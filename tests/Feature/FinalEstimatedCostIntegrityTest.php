<?php

declare(strict_types=1);
namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\{User,Room,MasterItem,Rental};
use App\Services\{DepositAuditService,InspectionComparisonService};
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

final class FinalEstimatedCostIntegrityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'kosaudit_test'
            || (string) DB::selectOne('SELECT DATABASE() AS name')->name !== 'kosaudit_test') {
            throw new RuntimeException('DIBATALKAN: tes ini hanya untuk MySQL kosaudit_test.');
        }
        Storage::fake('local');
        $db->beginTransaction();
    }

    protected function tearDown(): void
    {
        try { if (DB::connection()->transactionLevel() > 0) DB::connection()->rollBack(); }
        finally { parent::tearDown(); }
    }

    private function fixture(): array
    {
        $now = now();
        $owner = User::factory()->create(['role'=>UserRole::Owner, 'activated_at'=>$now]);
        $tenant = User::factory()->create(['role'=>UserRole::Tenant, 'activated_at'=>$now]);
        $room = Room::factory()->create(['room_number'=>'ES'.Str::upper(Str::random(7)), 'status'=>'kosong']);
        $master = MasterItem::factory()->create();
        $room->masterItems()->attach($master->id, ['quantity'=>1]);
        $rentalId = DB::table('rentals')->insertGetId([
            'rental_code'=>'KOS-ES-'.Str::upper(Str::random(16)),
            'owner_id'=>$owner->id, 'tenant_id'=>$tenant->id, 'room_id'=>$room->id,
            'start_date'=>$now->copy()->subDays(30)->toDateString(),
            'end_date'=>$now->copy()->subDay()->toDateString(),
            'deposit_amount'=>500000, 'status'=>'checkout_done',
            'actual_checkin_at'=>$now->copy()->subDays(29), 'actual_checkout_at'=>$now,
            'created_at'=>$now, 'updated_at'=>$now,
        ]);
        $ci = DB::table('inspections')->insertGetId([
            'rental_id'=>$rentalId, 'inspected_by'=>$owner->id, 'type'=>'check_in',
            'status'=>'completed', 'completed_at'=>$now->copy()->subDays(29),
            'created_at'=>$now, 'updated_at'=>$now,
        ]);
        $co = DB::table('inspections')->insertGetId([
            'rental_id'=>$rentalId, 'inspected_by'=>$owner->id, 'type'=>'check_out',
            'status'=>'completed', 'completed_at'=>$now,
            'created_at'=>$now, 'updated_at'=>$now,
        ]);
        $common = [
            'master_item_id'=>$master->id, 'sort_order'=>1,
            'item_name_snapshot'=>$master->name, 'quantity_snapshot'=>1,
            'created_at'=>$now, 'updated_at'=>$now,
        ];
        DB::table('inspection_items')->insert([...$common, 'inspection_id'=>$ci, 'condition'=>'baik']);
        $itemId = DB::table('inspection_items')->insertGetId([
            ...$common, 'inspection_id'=>$co, 'condition'=>'rusak', 'notes'=>'Butuh teknisi',
        ]);
        $path = 'qa-estimate/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, 'Foto simulasi QA');
        DB::table('inspection_photos')->insert([
            'inspection_item_id'=>$itemId, 'uploaded_by'=>$owner->id,
            'disk'=>'local', 'path'=>$path, 'mime_type'=>'image/png', 'file_size'=>15,
            'created_at'=>$now, 'updated_at'=>$now,
        ]);
        return compact('owner','room','master','itemId') + ['rental'=>Rental::findOrFail($rentalId)];
    }

    public function test_estimasi_terpisah_dari_potongan_dan_snapshot_tahan_arsip(): void
    {
        $f = $this->fixture();
        $service = app(DepositAuditService::class);
        $caseId = $service->start($f['owner'], (int)$f['rental']->id);
        $finding = DB::table('deposit_findings')->where('deposit_case_id',$caseId)->first();
        $this->assertNotNull($finding);
        $service->decide($f['owner'],$caseId,(int)$finding->id,[
            'decision'=>'charged', 'estimated_replacement_cost'=>120000,
            'amount'=>50000, 'reason'=>'Biaya ditaksir Rp120.000, hanya Rp50.000 dibebankan.',
        ]);
        $service->publish($f['owner'],$caseId);
        $case = DB::table('deposit_cases')->find($caseId);
        $version = DB::table('deposit_versions')->where('deposit_case_id',$caseId)->first();
        $snapshot = json_decode($version->snapshot,true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(120000,(int)$snapshot[0]['estimated_replacement_cost']);
        $this->assertSame(50000,(int)$snapshot[0]['amount']);
        $this->assertSame(50000,(int)$case->deduction_total);
        $this->assertSame(450000,(int)$case->refund_amount);
        Sanctum::actingAs($f['owner']);
        $this->deleteJson('/api/owner/master-items/'.$f['master']->id)->assertOk();
        $this->assertSoftDeleted('master_items',['id'=>$f['master']->id]);
        $this->assertDatabaseHas('room_master_item',[
            'room_id'=>$f['room']->id, 'master_item_id'=>$f['master']->id,
        ]);
        $this->assertSame($f['master']->name,
            DB::table('inspection_items')->where('id',$f['itemId'])->value('item_name_snapshot'));
        $comparison = app(InspectionComparisonService::class)->compare($f['rental']->fresh());
        $this->assertSame(1,(int)$comparison['totals']['memburuk']);
        $saved = json_decode(DB::table('deposit_versions')->find($version->id)->snapshot,true);
        $this->assertSame(120000,(int)$saved[0]['estimated_replacement_cost']);
    }

    public function test_potongan_yang_melebihi_estimasi_ditolak(): void
    {
        $f = $this->fixture();
        $service = app(DepositAuditService::class);
        $caseId = $service->start($f['owner'],(int)$f['rental']->id);
        $finding = DB::table('deposit_findings')->where('deposit_case_id',$caseId)->first();
        $this->expectException(ValidationException::class);
        $service->decide($f['owner'],$caseId,(int)$finding->id,[
            'decision'=>'charged','estimated_replacement_cost'=>40000,
            'amount'=>50000,'reason'=>'Melebihi estimasi dan harus ditolak.',
        ]);
    }
}
