<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'mysql',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            'kosaudit_test',
            DB::connection()->getDatabaseName(),
            'Pengujian harus menggunakan kosaudit_test.'
        );

        $this->assertSame(
            'kosaudit_test',
            DB::selectOne('SELECT DATABASE() AS name')->name
        );

        Mail::fake();
    }

    // --------------------------------------------------
    // FIXTURE AKUN
    // --------------------------------------------------

    private function owner(): User
    {
        return User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
            'password' => 'password',
        ]);
    }

    private function tenant(): User
    {
        return User::factory()->create([
            'role' => UserRole::Tenant,
            'activated_at' => now(),
            'password' => 'password',
        ]);
    }

    private function uniqueEmail(string $prefix): string
    {
        return $prefix . '-'
            . Str::lower(Str::random(16))
            . '@example.test';
    }

    // --------------------------------------------------
    // LOGIN
    // --------------------------------------------------

    public function test_user_can_login_with_valid_credentials(): void
    {
        $owner = $this->owner();

        $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'token',
                'token_type',
                'user' => [
                    'id',
                    'email',
                    'role',
                ],
            ])
            ->assertJsonPath('user.role', 'owner');
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $owner = $this->owner();

        $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'salah-total',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_login_response_never_exposes_password(): void
    {
        $owner = $this->owner();

        $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonMissingPath('user.password');
    }

    // --------------------------------------------------
    // PROFIL DAN LOGOUT
    // --------------------------------------------------

    public function test_guest_cannot_access_me(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_get_profile(): void
    {
        $tenant = $this->tenant();

        Sanctum::actingAs($tenant);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $tenant->email);
    }

    public function test_logout_revokes_current_token(): void
    {
        $owner = $this->owner();

        $token = $owner->createToken('auth-test')
            ->plainTextToken;

        $tokenId = $owner->tokens()
            ->latest('id')
            ->firstOrFail()
            ->id;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing(
            'personal_access_tokens',
            ['id' => $tokenId]
        );

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    // --------------------------------------------------
    // UNDANGAN AKUN PENGHUNI
    // --------------------------------------------------

    public function test_owner_can_register_tenant(): void
    {
        $owner = $this->owner();

        Sanctum::actingAs($owner);

        $email = $this->uniqueEmail('register');

        $this->postJson('/api/auth/register', [
            'name' => 'Siti Penghuni',
            'email' => $email,
            'phone' => '081234567890',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'tenant');

        $tenant = User::where('email', $email)
            ->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $tenant->id,
            'role' => UserRole::Tenant->value,
            'activated_at' => null,
        ]);

        $this->assertFalse($tenant->isActivated());

        $this->assertSame(
            1,
            $tenant->tenantInvitations()->count()
        );

        Mail::assertSent(
            TenantActivationMail::class,
            1
        );
    }

    public function test_owner_cannot_register_another_owner_via_role_field(): void
    {
        Sanctum::actingAs($this->owner());

        $email = $this->uniqueEmail('role-test');

        $this->postJson('/api/auth/register', [
            'name' => 'Penyusup',
            'email' => $email,
            'phone' => '081234567891',
            'role' => 'owner',
        ])
            ->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => $email,
            'role' => UserRole::Tenant->value,
        ]);

        $this->assertDatabaseMissing('users', [
            'email' => $email,
            'role' => UserRole::Owner->value,
        ]);
    }

    public function test_tenant_cannot_register_users(): void
    {
        Sanctum::actingAs($this->tenant());

        $email = $this->uniqueEmail('blocked');

        $this->postJson('/api/auth/register', [
            'name' => 'Penghuni Baru',
            'email' => $email,
            'phone' => '081234567892',
        ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', [
            'email' => $email,
        ]);
    }

    public function test_register_validates_input(): void
    {
        Sanctum::actingAs($this->owner());

        $this->postJson('/api/auth/register', [
            'email' => 'bukan-email',
            'phone' => '12345',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'email',
                'phone',
            ]);
    }

    // --------------------------------------------------
    // ROLE DAN MIDDLEWARE
    // --------------------------------------------------

    public function test_owner_can_access_owner_dashboard(): void
    {
        Sanctum::actingAs($this->owner());

        $this->getJson('/api/owner/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'summary' => [
                    'total_rooms',
                    'rooms_by_status',
                    'total_tenants',
                    'total_master_items',
                ],
            ]);
    }

    public function test_tenant_cannot_access_owner_dashboard(): void
    {
        Sanctum::actingAs($this->tenant());

        $this->getJson('/api/owner/dashboard')
            ->assertForbidden();
    }

    public function test_owner_cannot_access_tenant_dashboard(): void
    {
        Sanctum::actingAs($this->owner());

        $this->getJson('/api/tenant/dashboard')
            ->assertForbidden();
    }

    public function test_api_returns_json_even_without_accept_header(): void
    {
        $this->get('/api/owner/dashboard')
            ->assertUnauthorized()
            ->assertJson([
                'message' => 'Unauthenticated.',
            ]);
    }
}
