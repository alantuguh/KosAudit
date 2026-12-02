<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantCrudTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Pengaman database testing.
        $this->assertSame(
            'mysql',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            'kosaudit_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertSame(
            'kosaudit_test',
            DB::selectOne(
                'SELECT DATABASE() AS name'
            )->name
        );

        Mail::fake();

        // Owner aktif untuk setiap test.
        $this->owner = User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
            'password' => 'password',
        ]);

        Sanctum::actingAs($this->owner);
    }

    private function tenant(
        array $attributes = []
    ): User {
        return User::factory()->create([
            'role' => UserRole::Tenant,
            'activated_at' => now(),
            ...$attributes,
        ]);
    }

    private function uniqueEmail(
        string $prefix
    ): string {
        return $prefix . '-'
            . Str::lower(Str::random(12))
            . '@example.test';
    }

    /**
     * Test 1: Owner melihat daftar Penghuni.
     */
    public function test_owner_can_list_only_tenants(): void
    {
        $this->tenant();
        $this->tenant();

        $this->getJson('/api/owner/tenants')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing([
                'email' => $this->owner->email,
            ]);
    }

    /**
     * Test 2: Pencarian Penghuni.
     */
    public function test_owner_can_search_tenants(): void
    {
        $this->tenant([
            'name' => 'Budi Santoso',
        ]);

        $this->tenant([
            'name' => 'Siti Aminah',
        ]);

        $this->getJson(
            '/api/owner/tenants?search=budi'
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.name',
                'Budi Santoso'
            );
    }

    /**
     * Test 3: Pembuatan akun melalui undangan.
     */
    public function test_owner_can_create_tenant(): void
    {
        $email = $this->uniqueEmail('rina');

        $this->postJson('/api/owner/tenants', [
            'name' => 'Rina',
            'email' => $email,
            'phone' => '081298765432',
        ])
            ->assertCreated()
            ->assertJsonPath(
                'data.role',
                'tenant'
            );

        $tenant = User::where(
            'email',
            $email
        )->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $tenant->id,
            'role' => 'tenant',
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
     * Test 4: Detail Penghuni.
     */
    public function test_owner_can_view_tenant(): void
    {
        $tenant = $this->tenant();

        $this->getJson(
            "/api/owner/tenants/{$tenant->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'data.email',
                $tenant->email
            );
    }

    /**
     * Test 5: Owner tidak dapat diakses
     * melalui endpoint khusus Penghuni.
     */
    public function test_owner_account_is_not_reachable_via_tenant_endpoints(): void
    {
        $id = $this->owner->id;

        $this->getJson(
            "/api/owner/tenants/{$id}"
        )->assertNotFound();

        $this->deleteJson(
            "/api/owner/tenants/{$id}"
        )->assertNotFound();
    }

    /**
     * Test 6: Update profil tidak
     * mengubah password.
     */
    public function test_update_without_password_keeps_old_password(): void
    {
        $tenant = $this->tenant();

        $oldHash = $tenant->password;

        $this->patchJson(
            "/api/owner/tenants/{$tenant->id}",
            ['phone' => '081311112222']
        )
            ->assertOk()
            ->assertJsonPath(
                'data.phone',
                '081311112222'
            );

        $this->assertSame(
            $oldHash,
            $tenant->refresh()->password
        );
    }

    /**
     * Test 7: Perilaku perubahan password lama.
     *
     * Perlu ditinjau ulang saat menerapkan
     * kebijakan reset password mandiri.
     */
    public function test_changing_password_revokes_tenant_tokens(): void
    {
        $tenant = $this->tenant();

        $tenant->createToken('hp');

        $this->patchJson(
            "/api/owner/tenants/{$tenant->id}",
            [
                'password' => 'passwordbaru1',
                'password_confirmation' =>
                    'passwordbaru1',
            ]
        )->assertOk();

        $tenant->refresh();

        $this->assertTrue(
            Hash::check(
                'passwordbaru1',
                $tenant->password
            )
        );

        $this->assertCount(
            0,
            $tenant->tokens
        );
    }

    /**
     * Test 8: Email harus unik.
     */
    public function test_email_must_stay_unique_on_update(): void
    {
        $tenant = $this->tenant();
        $other = $this->tenant();

        $this->patchJson(
            "/api/owner/tenants/{$tenant->id}",
            ['email' => $other->email]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    /**
     * Test 9: Hapus Penghuni dan token.
     */
    public function test_owner_can_delete_tenant_and_revoke_tokens(): void
    {
        $tenant = $this->tenant();

        $accessToken = $tenant
            ->createToken('hp')
            ->accessToken;

        $this->deleteJson(
            "/api/owner/tenants/{$tenant->id}"
        )->assertOk();

        $this->assertSoftDeleted($tenant);

        $this->assertDatabaseMissing(
            'personal_access_tokens',
            ['id' => $accessToken->id]
        );
    }

    /**
     * Test 10: Penghuni tidak bisa
     * mengelola akun penghuni lain.
     */
    public function test_tenant_cannot_manage_tenants(): void
    {
        Sanctum::actingAs(
            $this->tenant()
        );

        $this->getJson(
            '/api/owner/tenants'
        )->assertForbidden();
    }
}
