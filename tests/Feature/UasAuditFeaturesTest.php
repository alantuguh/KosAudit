<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AppSettings;
use App\Services\DepositAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Penyempurnaan alur audit: batas waktu respons, pengingat, item hilang, keausan wajar,
 * deposit Rp0, bukti transfer, diskusi per item, koreksi inspeksi, kebijakan kontrak,
 * log aktivitas, laporan, serta keamanan akses lintas Owner/Penghuni.
 */
final class UasAuditFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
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

    /**
     * Kontrak dengan Check-in & Check-out final.
     * AC: baik→rusak, Kursi: baik→lecet, Lampu: baik→tidak_ada (semua berfoto).
     *
     * @return array{owner:User,tenant:User,rental_id:int,checkin_id:int,checkout_id:int}
     */
    private function fixture(int $deposit = 500000, ?User $owner = null, ?User $tenant = null): array
    {
        $owner ??= $this->owner();
        $tenant ??= $this->tenant();
        $now = now();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'room_number' => 'U' . Str::upper(Str::random(5)), 'type' => 'Standar', 'monthly_price' => 900000,
            'status' => 'kosong', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rentalId = (int) DB::table('rentals')->insertGetId([
            'rental_code' => 'KOS-UAS-' . Str::upper(Str::random(12)), 'owner_id' => $owner->id, 'tenant_id' => $tenant->id,
            'room_id' => $roomId, 'start_date' => $now->copy()->subDays(40)->toDateString(),
            'end_date' => $now->copy()->subDay()->toDateString(), 'deposit_amount' => $deposit, 'status' => 'checkout_done',
            'actual_checkin_at' => $now->copy()->subDays(40), 'actual_checkout_at' => $now->copy()->subHour(),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $ids = [];
        foreach (['check_in', 'check_out'] as $type) {
            $ids[$type] = (int) DB::table('inspections')->insertGetId([
                'rental_id' => $rentalId, 'inspected_by' => $owner->id, 'type' => $type, 'status' => 'completed',
                'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $final = ['AC' => 'rusak', 'Kursi' => 'lecet', 'Lampu' => 'tidak_ada', 'Meja' => 'baik'];
        $order = 1;
        foreach ($final as $name => $end) {
            foreach (['check_in' => 'baik', 'check_out' => $end] as $type => $condition) {
                $itemId = (int) DB::table('inspection_items')->insertGetId([
                    'inspection_id' => $ids[$type], 'master_item_id' => null, 'sort_order' => $order,
                    'item_name_snapshot' => $name, 'quantity_snapshot' => 1, 'condition' => $condition,
                    'notes' => $condition === 'baik' ? null : 'Catatan ' . $name, 'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($type === 'check_out' && $condition !== 'baik') {
                    DB::table('inspection_photos')->insert([
                        'inspection_item_id' => $itemId, 'uploaded_by' => $owner->id, 'disk' => 'local',
                        'path' => 'checkout-evidence/' . $ids[$type] . '/' . $itemId . '/x.png', 'mime_type' => 'image/png',
                        'file_size' => 100, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            $order++;
        }

        return ['owner' => $owner, 'tenant' => $tenant, 'rental_id' => $rentalId,
            'checkin_id' => $ids['check_in'], 'checkout_id' => $ids['check_out']];
    }

    private function finding(int $caseId, string $item): ?object
    {
        return DB::table('deposit_findings')->where('deposit_case_id', $caseId)->where('item_name_snapshot', $item)->first();
    }

    /** Mulai audit dan putuskan semua temuan secara sah (AC dipotong, Kursi keausan wajar, Lampu dikonfirmasi hilang). */
    private function readyCase(array $f, int $acAmount = 100000, int $lampAmount = 50000): int
    {
        $svc = app(DepositAuditService::class);
        $caseId = $svc->start($f['owner'], $f['rental_id']);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'AC')->id, [
            'decision' => 'charged', 'amount' => $acAmount, 'estimated_replacement_cost' => $acAmount, 'reason' => 'Kompresor AC rusak.',
        ]);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'Kursi')->id, ['decision' => 'wear']);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'Lampu')->id, [
            'decision' => $lampAmount > 0 ? 'charged' : 'waived', 'amount' => $lampAmount, 'estimated_replacement_cost' => $lampAmount,
            'reason' => 'Lampu hilang.', 'missing_verification' => 'confirmed', 'missing_note' => 'Sudah dicek gudang.',
        ]);

        return $caseId;
    }

    public function test_publish_menetapkan_batas_waktu_dan_mengirim_notifikasi_ke_penghuni(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        $this->actingAs($f['owner'])->post(route('deposit.audit.publish', ['case' => $caseId]))->assertRedirect();

        $case = DB::table('deposit_cases')->find($caseId);
        $this->assertSame('awaiting_tenant', $case->status);
        $this->assertNotNull($case->response_due_at);
        $this->assertSame(350000, (int) $case->refund_amount);
        $this->assertSame(1, $f['tenant']->fresh()->unreadNotifications()->count());

        $this->actingAs($f['tenant'])->get(route('notifikasi.index'))->assertOk()->assertSee('Rincian deposit telah diterbitkan');
        $this->actingAs($f['tenant'])->get(route('deposit.tenant.show', ['case' => $caseId]))
            ->assertOk()->assertSee('Batas respons')->assertSee('Keausan Wajar')->assertSee('Dikonfirmasi Hilang');
    }

    public function test_pengingat_lalu_persetujuan_otomatis_setelah_batas_waktu(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        app(DepositAuditService::class)->publish($f['owner'], $caseId);
        $svc = app(DepositAuditService::class);

        $this->travel(2)->days();
        $this->travel(2)->hours();
        $this->assertSame(['reminded' => 1, 'auto_approved' => 0], $svc->sweepDeadlines());
        $this->assertSame(['reminded' => 0, 'auto_approved' => 0], $svc->sweepDeadlines());

        $this->travel(1)->days();
        $this->assertSame(1, $svc->sweepDeadlines()['auto_approved']);
        $case = DB::table('deposit_cases')->find($caseId);
        $this->assertSame('approved', $case->status);
        $this->assertSame('timeout', $case->approval_source);
        $this->assertTrue($f['owner']->fresh()->notifications()->where('data', 'like', '%otomatis%')->exists());
        $this->assertDatabaseHas('activity_logs', ['action' => 'deposit.otomatis', 'subject_id' => $caseId]);
    }

    public function test_tanpa_persetujuan_otomatis_kasus_tetap_menunggu_dan_bisa_diperpanjang(): void
    {
        app(AppSettings::class)->put(['auto_approve_on_timeout' => false]);
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        app(DepositAuditService::class)->publish($f['owner'], $caseId);
        $this->travel(5)->days();
        app(DepositAuditService::class)->sweepDeadlines();
        $this->assertSame('awaiting_tenant', DB::table('deposit_cases')->find($caseId)->status);

        $this->actingAs($f['owner'])->post(route('deposit.audit.extend', ['case' => $caseId]), ['days' => 2])->assertRedirect();
        $this->assertTrue(now()->addDay()->lt(DB::table('deposit_cases')->find($caseId)->response_due_at));
    }

    public function test_item_hilang_wajib_diverifikasi_sebelum_dipotong(): void
    {
        $f = $this->fixture();
        $svc = app(DepositAuditService::class);
        $caseId = $svc->start($f['owner'], $f['rental_id']);
        $lamp = (int) $this->finding($caseId, 'Lampu')->id;

        try {
            $svc->decide($f['owner'], $caseId, $lamp, ['decision' => 'charged', 'amount' => 50000, 'reason' => 'Hilang']);
            $this->fail('Item hilang tanpa verifikasi harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('missing_verification', $e->errors());
        }
        try {
            $svc->decide($f['owner'], $caseId, $lamp, ['decision' => 'charged', 'amount' => 50000, 'reason' => 'Hilang', 'missing_verification' => 'found']);
            $this->fail('Item yang ditemukan tidak boleh dipotong.');
        } catch (ValidationException) {
            $this->assertSame('pending', $this->finding($caseId, 'Lampu')->decision);
        }
        $svc->decide($f['owner'], $caseId, $lamp, ['decision' => 'waived', 'missing_verification' => 'found', 'missing_note' => 'Ada di laci.']);
        $this->assertSame('found', $this->finding($caseId, 'Lampu')->missing_verification);
    }

    public function test_keausan_wajar_selalu_rp0_dan_tersimpan_di_snapshot(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        app(DepositAuditService::class)->publish($f['owner'], $caseId);
        $snapshot = collect(json_decode(DB::table('deposit_versions')->where('deposit_case_id', $caseId)->value('snapshot'), true));
        $kursi = $snapshot->firstWhere('item', 'Kursi');
        $this->assertSame('wear', $kursi['decision']);
        $this->assertSame(0, $kursi['amount']);
        $this->assertSame('confirmed', $snapshot->firstWhere('item', 'Lampu')['missing_verification']);
    }

    public function test_deposit_nol_tidak_bisa_dipotong_dan_selesai_tanpa_transfer(): void
    {
        $f = $this->fixture(0);
        $svc = app(DepositAuditService::class);
        $caseId = $svc->start($f['owner'], $f['rental_id']);
        try {
            $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'AC')->id, ['decision' => 'charged', 'amount' => 1, 'reason' => 'x']);
            $this->fail('Deposit Rp0 tidak boleh dipotong.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'AC')->id, ['decision' => 'waived']);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'Kursi')->id, ['decision' => 'wear']);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'Lampu')->id, ['decision' => 'waived', 'missing_verification' => 'confirmed']);
        $svc->publish($f['owner'], $caseId);
        $svc->approve($f['tenant'], $caseId);
        $this->actingAs($f['owner'])->post(route('deposit.audit.transfer', ['case' => $caseId]), [
            'amount' => 0, 'transferred_on' => now('Asia/Jakarta')->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $case = DB::table('deposit_cases')->find($caseId);
        $this->assertSame('paid', $case->status);
        $this->assertSame(0, (int) $case->refund_amount);
        $this->assertNotNull($case->tenant_received_at);
    }

    public function test_bukti_transfer_wajib_dan_dapat_dilihat_penghuni_lalu_dikonfirmasi(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        $svc = app(DepositAuditService::class);
        $svc->publish($f['owner'], $caseId);
        $svc->approve($f['tenant'], $caseId);

        $this->actingAs($f['owner'])->post(route('deposit.audit.transfer', ['case' => $caseId]), [
            'amount' => 350000, 'reference' => 'TRF-UAS-0001', 'transferred_on' => now('Asia/Jakarta')->toDateString(),
        ])->assertSessionHasErrors('proof');

        $this->actingAs($f['owner'])->post(route('deposit.audit.transfer', ['case' => $caseId]), [
            'amount' => 350000, 'reference' => 'TRF-UAS-0001', 'transferred_on' => now('Asia/Jakarta')->toDateString(),
            'proof' => UploadedFile::fake()->image('bukti.jpg', 400, 600),
        ])->assertSessionHasNoErrors();

        $this->actingAs($f['tenant'])->get(route('deposit.transfer.proof', ['case' => $caseId]))->assertOk();
        $this->actingAs($this->tenant())->get(route('deposit.transfer.proof', ['case' => $caseId]))->assertForbidden();
        $this->actingAs($this->owner())->get(route('deposit.transfer.proof', ['case' => $caseId]))->assertForbidden();

        $this->actingAs($f['tenant'])->post(route('deposit.tenant.received', ['case' => $caseId]))->assertRedirect();
        $this->assertNotNull(DB::table('deposit_cases')->find($caseId)->tenant_received_at);
        $this->actingAs($f['owner'])->get(route('deposit.audit.show', ['rental' => $f['rental_id']]))
            ->assertOk()->assertSee('Selesai • Dana Diterima');
    }

    public function test_diskusi_per_item_dan_keberatan_spesifik(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        app(DepositAuditService::class)->publish($f['owner'], $caseId);
        $ac = $this->finding($caseId, 'AC');

        $this->actingAs($f['tenant'])->post(route('deposit.comment.store', ['case' => $caseId]), [
            'sort_order' => $ac->sort_order, 'body' => 'AC sudah sering mati sejak awal, apakah bisa dicek ulang?',
        ])->assertRedirect();
        $this->assertDatabaseHas('deposit_finding_comments', ['deposit_case_id' => $caseId, 'item_name' => 'AC']);
        $this->assertTrue($f['owner']->fresh()->notifications()->where('data', 'like', '%Pertanyaan%')->exists());

        $this->actingAs($this->tenant())->post(route('deposit.comment.store', ['case' => $caseId]), [
            'sort_order' => $ac->sort_order, 'body' => 'Penyusup',
        ])->assertForbidden();

        $this->actingAs($f['tenant'])->post(route('deposit.tenant.dispute', ['case' => $caseId]), [
            'reason' => 'Kerusakan AC bukan karena pemakaian saya.', 'finding_ids' => [$ac->id],
        ])->assertRedirect();
        $this->assertSame([(int) $ac->id], json_decode(DB::table('deposit_disputes')->where('deposit_case_id', $caseId)->value('finding_ids'), true));
        $this->actingAs($f['owner'])->get(route('deposit.audit.show', ['rental' => $f['rental_id']]))
            ->assertOk()->assertSee('Item yang dikeberatkan');
    }

    public function test_riwayat_revisi_terlihat_penghuni_dengan_perubahan_nominal(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        $svc = app(DepositAuditService::class);
        $svc->publish($f['owner'], $caseId);
        $svc->dispute($f['tenant'], $caseId, 'Nominal AC terlalu besar dibanding harga servis.');
        $svc->reopen($f['owner'], $caseId, 'Disesuaikan dengan nota servis resmi.');
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'AC')->id, [
            'decision' => 'charged', 'amount' => 60000, 'estimated_replacement_cost' => 60000, 'reason' => 'Sesuai nota servis.',
        ]);
        $svc->publish($f['owner'], $caseId);

        $this->actingAs($f['tenant'])->get(route('deposit.tenant.show', ['case' => $caseId]))->assertOk()
            ->assertSee('Revisi 2 diterbitkan')->assertSee('potongan turun')->assertSee('Disesuaikan dengan nota servis resmi.');
    }

    public function test_koreksi_inspeksi_sebelum_terbit_menyinkronkan_temuan_dan_terkunci_setelah_terbit(): void
    {
        $f = $this->fixture();
        $svc = app(DepositAuditService::class);
        $caseId = $svc->start($f['owner'], $f['rental_id']);
        $kursiOut = DB::table('inspection_items')->where('inspection_id', $f['checkout_id'])->where('item_name_snapshot', 'Kursi')->first();

        $this->actingAs($this->owner())->post(route('inspeksi.koreksi.store', ['inspection' => $f['checkout_id']]), [
            'item_id' => $kursiOut->id, 'condition' => 'baik', 'reason' => 'Salah input kondisi kursi.',
        ])->assertForbidden();

        $this->actingAs($f['owner'])->get(route('inspeksi.koreksi', ['inspection' => $f['checkout_id']]))->assertOk();
        $this->actingAs($f['owner'])->post(route('inspeksi.koreksi.store', ['inspection' => $f['checkout_id']]), [
            'item_id' => $kursiOut->id, 'condition' => 'baik', 'reason' => 'Salah input kondisi kursi saat check-out.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('inspection_corrections', ['inspection_item_id' => $kursiOut->id, 'old_condition' => 'lecet', 'new_condition' => 'baik']);
        $this->assertNull($this->finding($caseId, 'Kursi'));
        $this->assertTrue($f['tenant']->fresh()->notifications()->where('data', 'like', '%dikoreksi%')->exists());

        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'AC')->id, ['decision' => 'wear']);
        $svc->decide($f['owner'], $caseId, (int) $this->finding($caseId, 'Lampu')->id, ['decision' => 'waived', 'missing_verification' => 'found']);
        $svc->publish($f['owner'], $caseId);

        $acOut = DB::table('inspection_items')->where('inspection_id', $f['checkout_id'])->where('item_name_snapshot', 'AC')->first();
        $this->actingAs($f['owner'])->post(route('inspeksi.koreksi.store', ['inspection' => $f['checkout_id']]), [
            'item_id' => $acOut->id, 'condition' => 'baik', 'reason' => 'Mencoba koreksi setelah terbit.',
        ])->assertSessionHasErrors('item_id');
    }

    public function test_kebijakan_disalin_ke_kontrak_dan_disetujui_penghuni(): void
    {
        $owner = $this->owner();
        $tenant = $this->tenant();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'room_number' => 'P' . Str::upper(Str::random(4)), 'type' => 'Standar', 'monthly_price' => 800000,
            'status' => 'kosong', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->post(route('sewa.store'), [
            'tenant_id' => $tenant->id, 'room_id' => $roomId,
            'start_date' => now('Asia/Jakarta')->addDays(3)->toDateString(),
            'end_date' => now('Asia/Jakarta')->addMonths(6)->toDateString(), 'deposit_amount' => 500000,
        ])->assertSessionHasNoErrors();
        $rental = DB::table('rentals')->where('tenant_id', $tenant->id)->first();
        $this->assertStringContainsString('KEAUSAN WAJAR', (string) $rental->policy_snapshot);
        $this->assertDatabaseHas('activity_logs', ['action' => 'sewa.buat', 'subject_id' => $rental->id]);

        $this->actingAs($tenant)->get(route('portal.dashboard'))->assertOk()->assertSee('Setujui Kebijakan Deposit');
        $this->actingAs($tenant)->get(route('mobile.beranda'))->assertOk()->assertSee('Setujui Kebijakan Deposit');
        $this->actingAs($this->tenant())->post(route('portal.policy.accept', ['rental' => $rental->id]), ['agree' => '1'])->assertNotFound();
        $this->actingAs($tenant)->post(route('portal.policy.accept', ['rental' => $rental->id]), ['agree' => '1'])->assertRedirect();
        $this->assertNotNull(DB::table('rentals')->find($rental->id)->policy_accepted_at);
        $this->actingAs($owner)->get(route('sewa.show', ['rental' => $rental->id]))->assertOk()->assertSee('Disetujui penghuni');
    }

    public function test_pengaturan_laporan_aktivitas_dan_pdf(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        $this->actingAs($f['owner'])->post(route('deposit.audit.publish', ['case' => $caseId]));

        $this->actingAs($f['owner'])->put(route('pengaturan.update'), [
            'tenant_response_days' => 5, 'reminder_hours_before' => 12, 'auto_approve_on_timeout' => '1',
            'deposit_policy' => 'Kebijakan deposit uji coba yang cukup panjang.', 'wear_policy' => 'Keausan wajar tidak dipotong sama sekali.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(5, app(AppSettings::class)->responseDays());

        $this->actingAs($f['owner'])->get(route('laporan.deposit'))->assertOk()->assertSee('Rekap Deposit per Periode');
        $this->actingAs($f['owner'])->get(route('laporan.deposit.print'))->assertOk()->assertSee('Laporan Rekap Deposit');
        $this->actingAs($f['owner'])->get(route('laporan.deposit.csv'))->assertOk()->assertDownload();
        $this->actingAs($f['owner'])->get(route('deposit.report.audit', ['case' => $caseId]))->assertOk()->assertSee('Laporan Audit');
        $this->actingAs($f['tenant'])->get(route('deposit.report.audit', ['case' => $caseId]))->assertOk();
        $this->actingAs($f['owner'])->get(route('aktivitas.index'))->assertOk()->assertSee('Menerbitkan rincian deposit');

        // Penghuni tidak boleh membuka halaman Owner.
        foreach (['pengaturan.edit', 'laporan.deposit', 'aktivitas.index'] as $name) {
            $this->actingAs($f['tenant'])->get(route($name))->assertForbidden();
        }
    }

    public function test_owner_dan_penghuni_lain_tidak_dapat_membuka_data_orang_lain(): void
    {
        $f = $this->fixture();
        $caseId = $this->readyCase($f);
        app(DepositAuditService::class)->publish($f['owner'], $caseId);
        $otherOwner = $this->owner();
        $otherTenant = $this->tenant();

        $ownerPages = [
            route('sewa.show', ['rental' => $f['rental_id']]),
            route('sewa.edit', ['rental' => $f['rental_id']]),
            route('deposit.audit.show', ['rental' => $f['rental_id']]),
            route('inspeksi.komparasi.show', ['rental' => $f['rental_id']]),
            route('inspeksi.koreksi', ['inspection' => $f['checkout_id']]),
            route('inspeksi.bast', ['inspection' => $f['checkin_id']]),
            route('deposit.report.audit', ['case' => $caseId]),
        ];
        foreach ($ownerPages as $url) {
            $status = $this->actingAs($otherOwner)->get($url)->getStatusCode();
            $this->assertContains($status, [403, 404], "Owner lain dapat membuka {$url} (status {$status})");
        }
        $this->actingAs($otherOwner)->post(route('deposit.audit.extend', ['case' => $caseId]), ['days' => 1])->assertForbidden();

        foreach ([route('deposit.tenant.show', ['case' => $caseId]), route('deposit.report.audit', ['case' => $caseId])] as $url) {
            $status = $this->actingAs($otherTenant)->get($url)->getStatusCode();
            $this->assertContains($status, [403, 404], "Penghuni lain dapat membuka {$url} (status {$status})");
        }
        $this->actingAs($otherTenant)->post(route('deposit.tenant.approve', ['case' => $caseId]), ['confirm' => '1'])->assertForbidden();
        $this->actingAs($otherTenant)->get(route('portal.dashboard'))->assertOk()->assertDontSee(DB::table('rentals')->find($f['rental_id'])->rental_code);

        // Penghuni tidak dapat mengakses rute Owner sama sekali.
        $this->actingAs($f['tenant'])->get(route('deposit.audit.show', ['rental' => $f['rental_id']]))->assertForbidden();
        $this->actingAs($f['tenant'])->get(route('sewa.index'))->assertForbidden();

        // Notifikasi milik orang lain tidak bisa dibuka.
        $notification = $f['tenant']->notifications()->first();
        $this->actingAs($otherTenant)->get(route('notifikasi.open', ['id' => $notification->id]))->assertNotFound();
    }

    public function test_penghuni_dari_hp_otomatis_ke_tampilan_mobile_dan_bisa_memilih_desktop(): void
    {
        $tenant = $this->tenant();
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
        $laptop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

        $this->actingAs($tenant)->withHeader('User-Agent', $iphone)->get(route('portal.dashboard'))->assertRedirect(route('mobile.beranda'));
        $this->actingAs($tenant)->withHeader('User-Agent', $iphone)->get(route('deposit.tenant.index'))->assertRedirect(route('mobile.deposit'));
        $this->actingAs($tenant)->withHeader('User-Agent', $laptop)->get(route('portal.dashboard'))->assertOk()->assertSee('Tampilan Mobile');

        $this->actingAs($tenant)->get(route('tampilan.switch', ['mode' => 'desktop']))
            ->assertRedirect(route('portal.dashboard'))->assertCookie('kosaudit_view', 'desktop');
        $this->actingAs($tenant)->withHeader('User-Agent', $iphone)->withCookie('kosaudit_view', 'desktop')
            ->get(route('portal.dashboard'))->assertOk();
        $this->actingAs($tenant)->get(route('mobile.beranda'))->assertOk()->assertSee(route('tampilan.switch', ['mode' => 'desktop']));

        $this->actingAs($this->owner())->get(route('tampilan.switch', ['mode' => 'mobile']))->assertForbidden();
    }

    public function test_daftar_kontrak_hanya_detail_sedangkan_edit_dan_batal_di_halaman_detail(): void
    {
        $owner = $this->owner();
        $tenant = $this->tenant();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'room_number' => 'S' . Str::upper(Str::random(4)), 'type' => 'Standar', 'monthly_price' => 800000,
            'status' => 'kosong', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->post(route('sewa.store'), [
            'tenant_id' => $tenant->id, 'room_id' => $roomId,
            'start_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'end_date' => now('Asia/Jakarta')->addMonths(3)->toDateString(), 'deposit_amount' => 300000,
        ])->assertSessionHasNoErrors();
        $rental = DB::table('rentals')->where('tenant_id', $tenant->id)->first();

        $this->actingAs($owner)->get(route('sewa.index'))->assertOk()
            ->assertSee(route('sewa.show', ['rental' => $rental->id]))
            ->assertDontSee(route('sewa.edit', ['rental' => $rental->id]));

        $this->actingAs($owner)->get(route('sewa.show', ['rental' => $rental->id]))->assertOk()
            ->assertSee(route('sewa.edit', ['rental' => $rental->id]))
            ->assertSee('modal-batal-kontrak')
            ->assertSee('Check-in tersedia mulai');

        $this->actingAs($owner)->post(route('sewa.cancel', ['rental' => $rental->id]), ['reason' => 'Penghuni batal pindah.'])
            ->assertRedirect(route('sewa.show', ['rental' => $rental->id]));
        $this->assertSame('cancelled', DB::table('rentals')->find($rental->id)->status);
    }
}
