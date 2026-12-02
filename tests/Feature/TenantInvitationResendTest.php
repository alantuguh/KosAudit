<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\User;
use App\Services\TenantInvitationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantInvitationResendTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Pastikan database testing yang digunakan.
        $this->assertSame(
            'mysql',
            DB::connection()->getDriverName(),
            'Pengujian harus menggunakan MySQL.'
        );

        $this->assertSame(
            'kosaudit_test',
            DB::connection()->getDatabaseName(),
            'Pengujian harus memakai kosaudit_test.'
        );

        $actualDatabase = DB::selectOne(
            'SELECT DATABASE() AS name'
        )->name;

        $this->assertSame(
            'kosaudit_test',
            $actualDatabase,
            'Database aktif bukan kosaudit_test.'
        );

        // Email tidak benar-benar dikirim.
        Mail::fake();
    }

    /**
     * Membuat akun Owner aktif khusus pengujian.
     */
    private function owner(): User
    {
        return User::factory()->create([
            'role' => UserRole::Owner,
            'activated_at' => now(),
            'password' => 'OwnerTesting123!',
        ]);
    }

    /**
     * Membuat Penghuni melalui service undangan asli.
     */
    private function createTenant(User $owner): User
    {
        return app(TenantInvitationService::class)
            ->inviteNewTenant($owner, [
                'name' => 'Penghuni Uji Kirim Ulang',

                'email' => 'resend-'
                    . Str::lower(Str::random(12))
                    . '@example.test',

                'phone' => '0812'
                    . str_pad(
                        (string) random_int(0, 99999999),
                        8,
                        '0',
                        STR_PAD_LEFT
                    ),
            ]);
    }

    /**
     * Mengambil URL aktivasi dari email palsu.
     *
     * @return array<int, string>
     */
    private function mailedUrls(): array
    {
        $urls = [];

        Mail::assertSent(
            TenantActivationMail::class,
            function (
                TenantActivationMail $mail
            ) use (&$urls): bool {

                $urls[] = $mail->activationUrl;

                return true;
            }
        );

        return $urls;
    }

    /**
     * Mengambil token dari URL aktivasi.
     */
    private function token(string $url): string
    {
        return basename(
            (string) parse_url(
                $url,
                PHP_URL_PATH
            )
        );
    }

    /**
     * Test 1:
     * Owner dapat mengirim ulang undangan.
     * Token sebelumnya harus dicabut.
     */
    public function test_owner_can_resend_and_previous_token_becomes_invalid(): void
    {
        $owner = $this->owner();

        $tenant = $this->createTenant($owner);

        $firstUrl = $this->mailedUrls()[0];

        $oldInvitation = $tenant
            ->tenantInvitations()
            ->firstOrFail();

        // Lewati batas minimal lima menit.
        $this->travel(6)->minutes();

        $this->actingAs($owner)
            ->post(
                route(
                    'penghuni.invitation.resend',
                    ['tenant' => $tenant->id]
                )
            )
            ->assertRedirect(
                route('penghuni.index')
            )
            ->assertSessionHas(
                'invitation_success'
            );

        // Email undangan harus terkirim dua kali.
        Mail::assertSent(
            TenantActivationMail::class,
            2
        );

        $newUrl = $this->mailedUrls()[1];

        $this->assertNotSame(
            $firstUrl,
            $newUrl
        );

        // Token lama sudah dicabut.
        $this->assertNotNull(
            $oldInvitation->fresh()->revoked_at
        );

        $this->assertSame(
            2,
            $tenant->tenantInvitations()->count()
        );

        $this->assertFalse(
            $tenant->fresh()->isActivated()
        );

        // Token lama harus menghasilkan 404.
        $this->get(
            route(
                'tenant.activation.show',
                [
                    'token' => $this->token($firstUrl),
                ]
            )
        )->assertNotFound();

        // Token baru masih valid.
        $this->get(
            route(
                'tenant.activation.show',
                [
                    'token' => $this->token($newUrl),
                ]
            )
        )->assertOk();
    }

    /**
     * Test 2:
     * Resend sebelum lima menit harus ditolak.
     */
    public function test_resend_before_five_minutes_is_rejected(): void
    {
        $owner = $this->owner();

        $tenant = $this->createTenant($owner);

        $this->actingAs($owner)
            ->post(
                route(
                    'penghuni.invitation.resend',
                    ['tenant' => $tenant->id]
                )
            )
            ->assertSessionHasErrors(
                'invitation'
            );

        Mail::assertSent(
            TenantActivationMail::class,
            1
        );

        $this->assertSame(
            1,
            $tenant->tenantInvitations()->count()
        );
    }

    /**
     * Test 3:
     * Akun yang sudah aktif tidak boleh
     * menerima undangan aktivasi baru.
     */
    public function test_activated_tenant_cannot_receive_another_invitation(): void
    {
        $owner = $this->owner();

        $tenant = $this->createTenant($owner);

        $tenant->activated_at = now();
        $tenant->save();

        $this->travel(6)->minutes();

        $this->actingAs($owner)
            ->post(
                route(
                    'penghuni.invitation.resend',
                    ['tenant' => $tenant->id]
                )
            )
            ->assertSessionHasErrors(
                'invitation'
            );

        Mail::assertSent(
            TenantActivationMail::class,
            1
        );

        $this->assertSame(
            1,
            $tenant->tenantInvitations()->count()
        );
    }

    /**
     * Test 4:
     * Penghuni tidak boleh menggunakan
     * endpoint kirim ulang milik Owner.
     */
    public function test_tenant_cannot_call_owner_resend_route(): void
    {
        $owner = $this->owner();

        $tenant = $this->createTenant($owner);

        // Pastikan yang diuji adalah akses role,
        // bukan penolakan akibat akun belum aktif.
        $tenant->activated_at = now();
        $tenant->save();

        $this->actingAs($tenant)
            ->post(
                route(
                    'penghuni.invitation.resend',
                    ['tenant' => $tenant->id]
                )
            )
            ->assertForbidden();

        Mail::assertSent(
            TenantActivationMail::class,
            1
        );

        $this->assertSame(
            1,
            $tenant->tenantInvitations()->count()
        );
    }

    /**
     * Test 5:
     * Maksimal empat undangan dalam 24 jam.
     */
    public function test_more_than_four_invitations_in_twenty_four_hours_is_rejected(): void
    {
        $owner = $this->owner();

        $tenant = $this->createTenant($owner);

        $this->actingAs($owner);

        // Undangan awal + tiga kali resend
        // menghasilkan empat undangan.
        for ($i = 0; $i < 3; $i++) {

            $this->travel(6)->minutes();

            $this->post(
                route(
                    'penghuni.invitation.resend',
                    ['tenant' => $tenant->id]
                )
            )
            ->assertSessionHas(
                'invitation_success'
            );
        }

        $this->assertSame(
            4,
            $tenant->tenantInvitations()->count()
        );

        // Percobaan undangan kelima.
        $this->travel(6)->minutes();

        $this->post(
            route(
                'penghuni.invitation.resend',
                ['tenant' => $tenant->id]
            )
        )
        ->assertSessionHasErrors(
            'invitation'
        );

        // Tidak boleh ada email kelima.
        Mail::assertSent(
            TenantActivationMail::class,
            4
        );

        // Jumlah record harus tetap empat.
        $this->assertSame(
            4,
            $tenant->tenantInvitations()->count()
        );
    }
}
