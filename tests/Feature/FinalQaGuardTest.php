<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Web\DepositEvidenceController;
use App\Http\Controllers\Web\DepositOwnerController;
use App\Http\Controllers\Web\DepositTenantController;
use App\Services\DepositAuditService;
use App\Services\InspectionComparisonService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Tahap 12: pemeriksaan read-only terhadap rute, middleware, struktur,
 * dan kelas yang dipakai Tahap 10–11. Tidak membuat/mengubah data.
 * Ini BUKAN pentest ataupun pengganti QA manual.
 */
final class FinalQaGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $db = DB::connection();
        $actual = (string) (DB::selectOne('SELECT DATABASE() AS name')->name ?? '');
        if ($db->getDriverName() !== 'mysql'
            || $db->getDatabaseName() !== 'kosaudit_test'
            || $actual !== 'kosaudit_test') {
            throw new RuntimeException(
                'DIBATALKAN: FinalQaGuardTest hanya boleh memakai MySQL kosaudit_test.'
            );
        }
    }

    private function assertMiddleware(string $name, string $middleware): void
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route {$name} tidak ditemukan");
        $this->assertContains($middleware, $route->gatherMiddleware(),
            "Route {$name} harus menggunakan middleware {$middleware}");
    }

    public function test_12a_tabel_kritis_tersedia(): void
    {
        foreach ([
            'rentals', 'rooms', 'users', 'inspections',
            'inspection_items', 'inspection_photos', 'deposit_cases',
            'deposit_findings', 'deposit_versions', 'deposit_disputes',
            'deposit_dispute_photos',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan");
        }
    }

    public function test_12a_kolom_status_dan_nominal_tersedia(): void
    {
        foreach ([
            'deposit_cases' => [
                'rental_id', 'owner_id', 'tenant_id', 'status', 'revision_no',
                'deposit_amount', 'deduction_total', 'refund_amount',
                'approved_at', 'paid_at', 'paid_amount', 'payment_reference',
            ],
            'inspections' => ['rental_id', 'type', 'status', 'completed_at'],
            'inspection_items' => ['inspection_id', 'condition', 'sort_order', 'quantity_snapshot'],
            'deposit_versions' => ['deposit_case_id', 'revision_no', 'snapshot'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column),
                    "Kolom {$table}.{$column} tidak ditemukan");
            }
        }
    }

    public function test_12b_seluruh_route_owner_memerlukan_owner_login(): void
    {
        foreach ([
            'deposit.perhitungan', 'deposit.audit.show', 'deposit.audit.start',
            'deposit.audit.finding', 'deposit.audit.publish',
            'deposit.audit.respond', 'deposit.audit.transfer',
            'inspeksi.komparasi', 'inspeksi.komparasi.show',
        ] as $name) {
            $this->assertMiddleware($name, 'auth');
            $this->assertMiddleware($name, 'role:owner');
        }
    }

    public function test_12b_seluruh_route_deposit_tenant_memerlukan_tenant_login(): void
    {
        foreach ([
            'deposit.tenant.index', 'deposit.tenant.show',
            'deposit.tenant.approve', 'deposit.tenant.dispute',
        ] as $name) {
            $this->assertMiddleware($name, 'auth');
            $this->assertMiddleware($name, 'role:tenant');
        }
    }

    public function test_12b_foto_privat_mewajibkan_login_dan_bukan_public_storage(): void
    {
        foreach (['deposit.evidence.photo', 'deposit.dispute.photo'] as $name) {
            $this->assertMiddleware($name, 'auth');
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertContains('GET', $route->methods());
            $this->assertFalse(str_starts_with($route->uri(), 'storage/'));
        }
    }

    public function test_12b_endpoint_mutasi_menggunakan_http_post(): void
    {
        foreach ([
            'deposit.audit.start', 'deposit.audit.finding', 'deposit.audit.publish',
            'deposit.audit.respond', 'deposit.audit.transfer',
            'deposit.tenant.approve', 'deposit.tenant.dispute',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route {$name} tidak ditemukan");
            $this->assertContains('POST', $route->methods(),
                "Route {$name} seharusnya POST");
            $this->assertNotContains('GET', $route->methods(),
                "Route mutasi {$name} tidak boleh memakai GET");
        }
    }

    public function test_12b_service_dan_controller_deposit_tersedia(): void
    {
        foreach ([
            DepositAuditService::class,
            InspectionComparisonService::class,
            DepositOwnerController::class,
            DepositTenantController::class,
            DepositEvidenceController::class,
        ] as $class) {
            $this->assertTrue(class_exists($class), "Class {$class} tidak tersedia");
        }
    }
}
