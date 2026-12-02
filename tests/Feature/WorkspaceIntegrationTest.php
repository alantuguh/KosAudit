<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\MasterItem;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Pengaman database testing.
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'Pengujian harus menggunakan MySQL.'
        );

        $this->assertSame(
            'kosaudit_test',
            $connection->getDatabaseName(),
            'Pengujian harus menggunakan kosaudit_test.'
        );

        $this->assertSame(
            'kosaudit_test',
            DB::selectOne(
                'SELECT DATABASE() AS name'
            )->name
        );

        // Email tidak benar-benar dikirim.
        Mail::fake();
    }

    /**
     * Membuat akun aktif untuk pengujian.
     */
    private function activeUser(UserRole $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'activated_at' => now(),
            'password' => 'password',
        ]);
    }

    private function owner(): User
    {
        return $this->activeUser(UserRole::Owner);
    }

    private function tenant(): User
    {
        return $this->activeUser(UserRole::Tenant);
    }

    private function roomNumber(): string
    {
        return 'T' . Str::upper(Str::random(7));
    }

    /**
     * Test 1:
     * Halaman Owner hanya dapat diakses Owner.
     */
    public function test_owner_pages_require_an_owner_session(): void
    {
        // Guest diarahkan ke login.
        $this->get('/kamar')
            ->assertRedirect(route('login'));

        $this->get('/penghuni')
            ->assertRedirect(route('login'));

        // Penghuni aktif tidak boleh masuk.
        $tenant = $this->tenant();

        $this->actingAs($tenant)
            ->get('/kamar')
            ->assertForbidden();

        // Owner aktif diperbolehkan mengakses.
        $this->actingAs($this->owner())
            ->get('/kamar')
            ->assertOk()
            ->assertSee('Data Kamar')
            ->assertDontSee('Portal Penghuni');
    }

    /**
     * Test 2:
     * Login Owner menggunakan akun backend.
     */
    public function test_owner_login_uses_the_backend_credentials_and_role(): void
    {
        $owner = $this->owner();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
            'role' => 'owner',
        ])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);
    }

    /**
     * Test 3:
     * Login Penghuni membuka portal terbaru.
     */
    public function test_tenant_login_uses_the_backend_account_and_opens_preview_portal(): void
    {
        $tenant = $this->tenant();

        $this->post('/login', [
            'email' => $tenant->email,
            'password' => 'password',
            'role' => 'tenant',
        ])
            ->assertRedirect(route('portal.dashboard'));

        $this->assertAuthenticatedAs($tenant);

        $this->get('/portal-penghuni')
            ->assertOk()
            ->assertSeeText('Portal Penghuni')
            ->assertSeeText('Dashboard Penghuni')
            ->assertDontSee('Perhitungan Deposit');
    }

    /**
     * Test 4:
     * Data Kamar membaca database asli testing.
     */
    public function test_owner_room_screen_reads_backend_rooms_and_items(): void
    {
        $owner = $this->owner();

        $number = $this->roomNumber();

        $room = Room::factory()->create([
            'room_number' => $number,
        ]);

        $item = MasterItem::factory()->create([
            'name' => 'Kasur',
        ]);

        $room->masterItems()->attach(
            $item->id,
            ['quantity' => 1]
        );

        $this->actingAs($owner)
            ->get('/kamar')
            ->assertOk()
            ->assertSee('Kamar ' . $number)
            ->assertSee('Kasur');
    }

    /**
     * Test 5:
     * Owner membuat kamar dari workspace.
     */
    public function test_owner_can_create_room_from_the_workspace_form(): void
    {
        $owner = $this->owner();

        $item = MasterItem::factory()->create();

        $number = $this->roomNumber();

        $this->actingAs($owner)
            ->post('/kamar', [
                'room_number' => $number,
                'type' => 'Standar',
                'monthly_price' => 900000,
                'items' => [
                    [
                        'master_item_id' => $item->id,
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertRedirect(route('kamar.index'));

        $room = Room::where(
            'room_number',
            $number
        )->firstOrFail();

        $this->assertDatabaseHas(
            'room_master_item',
            [
                'room_id' => $room->id,
                'master_item_id' => $item->id,
                'quantity' => 2,
            ]
        );
    }

    /**
     * Test 6:
     * Owner membuat Penghuni melalui undangan.
     */
    public function test_owner_can_create_a_tenant_account_from_the_workspace_form(): void
    {
        $owner = $this->owner();

        $email = 'workspace-'
            . Str::lower(Str::random(12))
            . '@example.test';

        $this->actingAs($owner)
            ->post('/penghuni', [
                'name' => 'Rina Wulandari',
                'email' => $email,
                'phone' => '081234567890',
            ])
            ->assertRedirect(route('penghuni.index'));

        $tenant = User::where(
            'email',
            $email
        )->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $tenant->id,
            'role' => UserRole::Tenant->value,
            'activated_at' => null,
        ]);

        $this->assertFalse(
            $tenant->isActivated()
        );

        $this->assertSame(
            1,
            $tenant->tenantInvitations()->count()
        );

        Mail::assertSent(
            TenantActivationMail::class,
            1
        );
    }

    /**
     * Test 7:
     * Halaman Owner dapat dirender.
     */
    public function test_owner_workspace_pages_render_with_backend_data(): void
    {
        $owner = $this->owner();

        $number = $this->roomNumber();

        Room::factory()->create([
            'room_number' => $number,
        ]);

        $uris = [
            '/',
            '/kamar',
            '/kamar/' . $number,
            '/penghuni',
            '/sewa',
            '/inspeksi/form',
            '/inspeksi/komparasi',
            '/deposit/perhitungan',
        ];

        foreach ($uris as $uri) {
            $this->actingAs($owner)
                ->get($uri)
                ->assertOk();
        }
    }

    /**
     * Test 8:
     * Halaman mobile Penghuni dapat dirender.
     */
    public function test_tenant_mobile_preview_pages_render(): void
    {
        $tenant = $this->tenant();

        foreach ([
            '/m/beranda',
            '/m/kondisi',
            '/m/deposit',
        ] as $uri) {
            $this->actingAs($tenant)
                ->get($uri)
                ->assertOk();
        }
    }
}
