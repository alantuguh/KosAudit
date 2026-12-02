<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\DepositAuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class DepositWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'kosaudit_test'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'kosaudit_test') {
            throw new RuntimeException('DIBATALKAN: Pengujian hanya boleh menggunakan MySQL kosaudit_test.');
        }
        Storage::fake('local');
        $db->beginTransaction();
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

    /** @return array{owner:User,tenant:User,rental:Rental,in:array<int,int>,out:array<int,int>} */
    private function fixture(string $state = 'completed'): array
    {
        $now = now();
        $owner = User::factory()->create(['role'=>UserRole::Owner,'activated_at'=>$now]);
        $tenant = User::factory()->create(['role'=>UserRole::Tenant,'activated_at'=>$now]);
        $room = Room::factory()->create([
            'room_number'=>'DP'.Str::upper(Str::random(7)),
            'status'=>$state === 'completed' ? 'kosong' : 'terisi',
        ]);
        $id = DB::table('rentals')->insertGetId([
            'rental_code'=>'KOS-DP-'.Str::upper(Str::random(16)),
            'owner_id'=>$owner->id,'tenant_id'=>$tenant->id,'room_id'=>$room->id,
            'start_date'=>$now->copy()->subDays(30)->toDateString(),
            'end_date'=>$now->copy()->subDay()->toDateString(),
            'deposit_amount'=>500000,
            'status'=>$state === 'completed' ? 'checkout_done' : 'active',
            'actual_checkin_at'=>$now->copy()->subDays(29),
            'actual_checkout_at'=>$state === 'completed' ? $now : null,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $ci = DB::table('inspections')->insertGetId([
            'rental_id'=>$id,'inspected_by'=>$owner->id,'type'=>'check_in','status'=>'completed',
            'completed_at'=>$now->copy()->subDays(29),'created_at'=>$now,'updated_at'=>$now,
        ]);
        $co = DB::table('inspections')->insertGetId([
            'rental_id'=>$id,'inspected_by'=>$owner->id,'type'=>'check_out',
            'status'=>$state,'completed_at'=>$state === 'completed' ? $now : null,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $initial = [];
        $final = [];
        foreach (['AC','Kasur','Dinding'] as $index=>$name) {
            $common = [
                'master_item_id'=>null,'sort_order'=>$index+1,
                'item_name_snapshot'=>$name,'quantity_snapshot'=>1,
                'created_at'=>$now,'updated_at'=>$now,
            ];
            $initial[] = DB::table('inspection_items')->insertGetId([
                ...$common,'inspection_id'=>$ci,'condition'=>'baik',
            ]);
            $final[] = DB::table('inspection_items')->insertGetId([
                ...$common,'inspection_id'=>$co,
                'condition'=>match($name) {'AC'=>'rusak','Dinding'=>'lecet',default=>'baik'},
                'notes'=>$name === 'AC' ? 'Rusak saat keluar' : null,
            ]);
        }
        foreach ([0,2] as $i) {
            $path="checkout-evidence/{$co}/{$final[$i]}/foto{$i}.png";
            Storage::disk('local')->put($path, 'fake png contents');
            DB::table('inspection_photos')->insert([
                'inspection_item_id'=>$final[$i],
                'uploaded_by'=>$owner->id,'disk'=>'local','path'=>$path,
                'mime_type'=>'image/png','file_size'=>17,
                'created_at'=>$now,'updated_at'=>$now,
            ]);
        }
        return ['owner'=>$owner,'tenant'=>$tenant,'rental'=>Rental::findOrFail($id),'in'=>$initial,'out'=>$final];
    }

    private function start(array $f): int
    {
        return app(DepositAuditService::class)->start($f['owner'], (int) $f['rental']->id);
    }

    /** @return array<int,object> */
    private function findings(int $case): array
    {
        return DB::table('deposit_findings')->where('deposit_case_id', $case)
            ->orderBy('sort_order')->get()->all();
    }

    private function decideAll(array $f, int $case, int $ac = 75000, int $dinding = 0): void
    {
        $service = app(DepositAuditService::class);
        foreach ($this->findings($case) as $item) {
            $amount = $item->item_name_snapshot === 'AC' ? $ac : $dinding;
            $service->decide($f['owner'], $case, $item->id, [
                'decision'=>$amount > 0 ? 'charged' : 'waived',
                'amount'=>$amount,
                'reason'=>$amount > 0 ? 'Biaya perbaikan terverifikasi oleh Owner' : 'Tanpa potongan',
            ]);
        }
    }

    private function publish(array $f, int $case, int $ac=75000, int $dinding=0): void
    {
        $this->decideAll($f, $case, $ac, $dinding);
        app(DepositAuditService::class)->publish($f['owner'], $case);
    }

    public function test_11a_draft_tidak_memotong_deposit_dan_tidak_mengubah_inspeksi(): void
    {
        $f=$this->fixture();
        $before=DB::table('inspections')->where('rental_id',$f['rental']->id)->get()->toArray();
        $case=$this->start($f);
        $row=DB::table('deposit_cases')->find($case);
        $this->assertSame('draft',$row->status);
        $this->assertSame(0,(int)$row->deduction_total);
        $this->assertSame(500000,(int)$row->refund_amount);
        $this->assertCount(2,$this->findings($case));
        $this->assertEquals($before,DB::table('inspections')->where('rental_id',$f['rental']->id)->get()->toArray());
        $this->assertSame('checkout_done',$f['rental']->fresh()->getRawOriginal('status'));
    }

    public function test_11a_belum_check_out_final_ditolak(): void
    {
        $f=$this->fixture('draft');
        $this->expectException(ValidationException::class);
        $this->start($f);
    }

    public function test_11a_temuan_pending_tidak_bisa_dikirim(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $this->expectException(ValidationException::class);
        app(DepositAuditService::class)->publish($f['owner'],$case);
    }

    public function test_11a_potongan_tanpa_alasan_ditolak(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $this->expectException(ValidationException::class);
        app(DepositAuditService::class)->decide($f['owner'],$case,$this->findings($case)[0]->id,[
            'decision'=>'charged','amount'=>75000,'reason'=>'',
        ]);
    }

    public function test_11a_terbitkan_nominal_verifikasi_manual_dan_revisi(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        $row=DB::table('deposit_cases')->find($case);
        $this->assertSame('awaiting_tenant',$row->status);
        $this->assertSame(75000,(int)$row->deduction_total);
        $this->assertSame(425000,(int)$row->refund_amount);
        $this->assertSame(1,(int)$row->revision_no);
        $version=DB::table('deposit_versions')->where('deposit_case_id',$case)->first();
        $this->assertCount(2,json_decode($version->snapshot,true));
    }

    public function test_11a_total_potongan_tidak_boleh_melebihi_deposit(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $this->decideAll($f,$case,300000,300000);
        $this->expectException(ValidationException::class);
        app(DepositAuditService::class)->publish($f['owner'],$case);
    }

    public function test_11a_snapshot_tidak_cocok_diblokir(): void
    {
        $f=$this->fixture();
        DB::table('inspection_items')->where('id',$f['out'][0])->update(['quantity_snapshot'=>2]);
        $this->expectException(ValidationException::class);
        $this->start($f);
    }

    public function test_11b_draft_tidak_bisa_dilihat_penghuni(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $this->actingAs($f['tenant'])->get(route('deposit.tenant.show',['case'=>$case]))->assertNotFound();
    }

    public function test_11b_rincian_hanya_untuk_penghuni_pemilik_kontrak(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        $this->actingAs($f['tenant'])->get(route('deposit.tenant.show',['case'=>$case]))
            ->assertOk()->assertSee('425.000')->assertSee('AC');
        $other=User::factory()->create(['role'=>UserRole::Tenant,'activated_at'=>now()]);
        $this->actingAs($other)->get(route('deposit.tenant.show',['case'=>$case]))->assertForbidden();
    }

    public function test_11b_foto_privat_hanya_untuk_pemilik_kasus(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        $photo=DB::table('inspection_photos')->where('inspection_item_id',$f['out'][0])->first();
        $url=route('deposit.evidence.photo',['case'=>$case,'photo'=>$photo->id]);
        $this->actingAs($f['tenant'])->get($url)->assertOk();
        $other=User::factory()->create(['role'=>UserRole::Tenant,'activated_at'=>now()]);
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    public function test_11c_penghuni_menyetujui_dan_pengulangan_ditolak(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        app(DepositAuditService::class)->approve($f['tenant'],$case);
        $this->assertSame('approved',DB::table('deposit_cases')->find($case)->status);
        $this->expectException(ValidationException::class);
        app(DepositAuditService::class)->approve($f['tenant'],$case);
    }

    public function test_11c_penghuni_bisa_keberatan_bukan_langsung_disetujui(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        app(DepositAuditService::class)->dispute($f['tenant'],$case,'Nilai perbaikan AC perlu diklarifikasi.');
        $this->assertSame('disputed',DB::table('deposit_cases')->find($case)->status);
        $this->assertDatabaseHas('deposit_disputes',['deposit_case_id'=>$case,'revision_no'=>1,'status'=>'open']);
    }

    public function test_11c_foto_keberatan_opsional_tersimpan_privat(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        $photo=UploadedFile::fake()->image('keberatan.png',200,200);
        app(DepositAuditService::class)->dispute($f['tenant'],$case,'Saya memiliki bukti kondisi saat keluar.',$photo);
        $proof=DB::table('deposit_dispute_photos')->first();
        $this->assertNotNull($proof);
        Storage::disk('local')->assertExists($proof->path);
        $this->actingAs($f['tenant'])->get(route('deposit.dispute.photo',['case'=>$case,'photo'=>$proof->id]))->assertOk();
    }

    public function test_11d_tanggapan_owner_dapat_revisi_tanpa_menghapus_versi_lama(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        app(DepositAuditService::class)->dispute($f['tenant'],$case,'Harap pertimbangkan biaya perbaikan kembali.');
        app(DepositAuditService::class)->reopen($f['owner'],$case,'Biaya akan kami koreksi setelah pemeriksaan ulang.');
        $this->assertSame('draft',DB::table('deposit_cases')->find($case)->status);
        $this->publish($f,$case,25000,0);
        $revisions=DB::table('deposit_versions')->where('deposit_case_id',$case)->orderBy('revision_no')->get();
        $this->assertCount(2,$revisions);
        $this->assertSame(425000,(int)$revisions[0]->refund_amount);
        $this->assertSame(475000,(int)$revisions[1]->refund_amount);
        $this->assertSame('addressed',DB::table('deposit_disputes')->first()->status);
    }

    public function test_11d_transfer_hanya_setelah_disetujui_dan_harus_sesuai(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        try {
            app(DepositAuditService::class)->recordTransfer($f['owner'],$case,425000,'TXN-123456',now()->toDateString());
            $this->fail('Transfer seharusnya ditolak sebelum persetujuan.');
        } catch (ValidationException $e) {
            $this->assertSame('awaiting_tenant',DB::table('deposit_cases')->find($case)->status);
        }
        app(DepositAuditService::class)->approve($f['tenant'],$case);
        try {
            app(DepositAuditService::class)->recordTransfer($f['owner'],$case,400000,'TXN-654321',now()->toDateString());
            $this->fail('Nominal berbeda harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('approved',DB::table('deposit_cases')->find($case)->status);
        }
        app(DepositAuditService::class)->recordTransfer($f['owner'],$case,425000,'TXN-123456',now()->toDateString());
        $this->assertSame('paid',DB::table('deposit_cases')->find($case)->status);
        $this->assertSame('checkout_done',$f['rental']->fresh()->getRawOriginal('status'));
    }

    public function test_11e_owner_lain_tidak_boleh_mengubah_temuan(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $other=User::factory()->create(['role'=>UserRole::Owner,'activated_at'=>now()]);
        $finding=$this->findings($case)[0];
        $this->actingAs($other)->post(route('deposit.audit.finding',['case'=>$case,'finding'=>$finding->id]),[
            'decision'=>'waived','amount'=>0,
        ])->assertForbidden();
        $this->assertSame('pending',DB::table('deposit_findings')->find($finding->id)->decision);
    }

    public function test_11e_tenant_tidak_bisa_akses_route_owner(): void
    {
        $f=$this->fixture();$case=$this->start($f);
        $this->actingAs($f['tenant'])->get(route('deposit.audit.show',['rental'=>$f['rental']->id]))->assertForbidden();
        $this->actingAs($f['tenant'])->post(route('deposit.audit.publish',['case'=>$case]))->assertForbidden();
    }

    public function test_11e_kasus_tidak_bisa_dipublikasi_dua_kali(): void
    {
        $f=$this->fixture();$case=$this->start($f);$this->publish($f,$case);
        $this->expectException(ValidationException::class);
        app(DepositAuditService::class)->publish($f['owner'],$case);
    }
}
