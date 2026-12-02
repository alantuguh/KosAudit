<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\User;
use App\Services\TenantInvitationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantActivationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Memastikan pengujian menggunakan database testing.
     */
    private function ensureTestDatabase(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'Pengujian harus menggunakan MySQL.'
        );

        $this->assertSame(
            'kosaudit_test',
            $connection->getDatabaseName(),
            'Pengujian harus memakai kosaudit_test.'
        );

        $actualDatabase = DB::selectOne(
            'SELECT DATABASE() AS name'
        )->name;

        $this->assertSame(
            'kosaudit_test',
            $actualDatabase,
            'Database MySQL aktif tidak sesuai.'
        );
    }

    /**
     * Membuat Owner aktif untuk pengujian.
     *
     * Tidak bergantung pada akun Owner
     * yang sebelumnya ada di database.
     */
    private function createActiveOwner(): User
    {
        return User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
            'password' => 'OwnerTesting123!',
        ]);
    }

    /**
     * Test 1:
     * Undangan dapat digunakan satu kali saja.
     */
    public function test_invitation_can_be_used_only_once(): void
    {
        $this->ensureTestDatabase();

        Mail::fake();

        $owner = $this->createActiveOwner();

        $email = 'activation-'
            . Str::lower(Str::random(12))
            . '@example.test';

        $tenant = app(TenantInvitationService::class)
            ->inviteNewTenant($owner, [
                'name' => 'Penghuni Uji Aktivasi',
                'email' => $email,
                'phone' => '081234567891',
            ]);

        $this->assertFalse($tenant->isActivated());

        $activationUrl = null;

        Mail::assertSent(
            TenantActivationMail::class,
            function ($mail) use ($email, &$activationUrl) {
                $activationUrl = $mail->activationUrl;

                return $mail->hasTo($email);
            }
        );

        $this->assertNotNull($activationUrl);

        $token = basename(
            parse_url($activationUrl, PHP_URL_PATH)
        );

        $password = 'SandiPenghuni123!';

        // Aktivasi pertama harus berhasil.
        $this->post(
            route('tenant.activation.store', [
                'token' => $token,
            ]),
            [
                'password' => $password,
                'password_confirmation' => $password,
            ]
        )->assertRedirect(route('login'));

        $tenant->refresh();

        $this->assertTrue($tenant->isActivated());

        $this->assertTrue(
            Hash::check($password, $tenant->password)
        );

        // Token tidak boleh digunakan kedua kali.
        $this->post(
            route('tenant.activation.store', [
                'token' => $token,
            ]),
            [
                'password' => $password,
                'password_confirmation' => $password,
            ]
        )->assertNotFound();
    }

    /**
     * Test 2:
     * Penghuni yang belum aktif tidak dapat login.
     */
    public function test_inactive_tenant_cannot_login(): void
    {
        $this->ensureTestDatabase();

        $email = 'inactive-'
            . Str::lower(Str::random(12))
            . '@example.test';

        $tenant = User::factory()->create([
            'name' => 'Penghuni Belum Aktif',
            'email' => $email,
            'phone' => '081234567892',
            'role' => UserRole::Tenant,
            'activated_at' => null,
            'password' => 'SandiSementara123!',
        ]);

        $this->assertFalse($tenant->isActivated());

        // Login browser harus ditolak.
        $this->post('/login', [
            'email' => $email,
            'password' => 'SandiSementara123!',
        ])->assertSessionHasErrors('email');

        // Login API juga harus ditolak.
        $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => 'SandiSementara123!',
        ])->assertStatus(422);
    }

    /**
     * Test 3:
     * Undangan yang kedaluwarsa harus ditolak.
     */
    public function test_expired_invitation_is_rejected(): void
    {
        $this->ensureTestDatabase();

        Mail::fake();

        $owner = $this->createActiveOwner();

        $email = 'expired-'
            . Str::lower(Str::random(12))
            . '@example.test';

        $tenant = app(TenantInvitationService::class)
            ->inviteNewTenant($owner, [
                'name' => 'Penghuni Uji Kedaluwarsa',
                'email' => $email,
                'phone' => '081234567893',
            ]);

        $activationUrl = null;

        Mail::assertSent(
            TenantActivationMail::class,
            function ($mail) use ($email, &$activationUrl) {
                if (! $mail->hasTo($email)) {
                    return false;
                }

                $activationUrl = $mail->activationUrl;

                return true;
            }
        );

        $this->assertNotNull($activationUrl);

        $token = basename(
            parse_url($activationUrl, PHP_URL_PATH)
        );

        // Simulasi undangan yang sudah kedaluwarsa.
        $invitation = $tenant->tenantInvitations()
            ->firstOrFail();

        $invitation->expires_at = now()->subMinute();
        $invitation->save();

        // Tautan kedaluwarsa harus menghasilkan 404.
        $this->get(
            route('tenant.activation.show', [
                'token' => $token,
            ])
        )->assertNotFound();

        // Akun harus tetap belum aktif.
        $this->assertFalse(
            $tenant->fresh()->isActivated()
        );
    }
}
