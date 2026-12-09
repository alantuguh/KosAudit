<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Profil Saya: ubah nama/HP dan ganti password akun sendiri. */
final class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    private function user(UserRole $role): User
    {
        return User::factory()->create([
            'role' => $role, 'activated_at' => now(), 'password' => 'password-lama', 'phone' => '081234567890',
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('profil.edit'))->assertRedirect(route('login'));
        $this->put(route('profil.update'), ['name' => 'X'])->assertRedirect(route('login'));
    }

    public function test_owner_and_tenant_can_open_profile_and_menu_link(): void
    {
        foreach ([UserRole::Owner, UserRole::Tenant] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('profil.edit'))->assertOk()
                ->assertSee('Profil Saya')->assertSee('Ganti Password')->assertSee($user->email);
        }
        $tenant = $this->user(UserRole::Tenant);
        $this->actingAs($tenant)->get(route('profil.edit', ['m' => 1]))->assertOk()->assertSee('Keluar dari Akun');
        $this->actingAs($tenant)->get(route('mobile.beranda'))->assertOk()->assertSee(route('profil.edit', ['m' => 1]), false);
        $this->actingAs($tenant)->get(route('portal.dashboard'))->assertOk()->assertSee(route('profil.edit'), false);
    }

    public function test_tenant_updates_own_profile_only(): void
    {
        $tenant = $this->user(UserRole::Tenant);
        $other = $this->user(UserRole::Tenant);

        $this->actingAs($tenant)->from(route('profil.edit'))->put(route('profil.update'), [
            'name' => 'Nama Baru', 'phone' => '085700001111', 'email' => 'jahat@x.test', 'role' => 'owner', 'id' => $other->id,
        ])->assertRedirect(route('profil.edit'))->assertSessionHas('success');

        $tenant->refresh();
        $this->assertSame('Nama Baru', $tenant->name);
        $this->assertSame('085700001111', $tenant->phone);
        $this->assertNotSame('jahat@x.test', $tenant->email);
        $this->assertSame(UserRole::Tenant, $tenant->role);
        $this->assertNotSame('Nama Baru', $other->fresh()->name);
        $this->assertDatabaseHas('activity_logs', ['action' => 'akun.profil', 'user_id' => $tenant->id]);
    }

    public function test_profile_validation(): void
    {
        $tenant = $this->user(UserRole::Tenant);
        $this->actingAs($tenant)->from(route('profil.edit'))
            ->put(route('profil.update'), ['name' => '', 'phone' => ''])
            ->assertSessionHasErrors(['name', 'phone']);
        $this->actingAs($tenant)->from(route('profil.edit'))
            ->put(route('profil.update'), ['name' => 'Ok', 'phone' => '12345'])
            ->assertSessionHasErrors('phone');

        // Owner boleh mengosongkan nomor HP.
        $owner = $this->user(UserRole::Owner);
        $this->actingAs($owner)->put(route('profil.update'), ['name' => 'Pemilik', 'phone' => ''])->assertSessionHasNoErrors();
        $this->assertNull($owner->fresh()->phone);
    }

    public function test_password_change_requires_current_password(): void
    {
        $tenant = $this->user(UserRole::Tenant);

        $this->actingAs($tenant)->from(route('profil.edit'))->put(route('profil.password'), [
            'current_password' => 'salah', 'password' => 'passwordbaru1', 'password_confirmation' => 'passwordbaru1',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($tenant)->from(route('profil.edit'))->put(route('profil.password'), [
            'current_password' => 'password-lama', 'password' => 'pendek', 'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->actingAs($tenant)->from(route('profil.edit'))->put(route('profil.password'), [
            'current_password' => 'password-lama', 'password' => 'passwordbaru1', 'password_confirmation' => 'beda12345',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password-lama', $tenant->fresh()->password));
    }

    public function test_password_change_logs_out_other_devices_and_new_password_works(): void
    {
        $owner = $this->user(UserRole::Owner);
        DB::table('sessions')->insert([
            'id' => 'sesi-perangkat-lain', 'user_id' => $owner->id, 'ip_address' => '10.0.0.2',
            'user_agent' => 'HP', 'payload' => '', 'last_activity' => time(),
        ]);
        $owner->createToken('api');

        $this->actingAs($owner)->from(route('profil.edit'))->put(route('profil.password'), [
            'current_password' => 'password-lama', 'password' => 'passwordbaru1', 'password_confirmation' => 'passwordbaru1',
        ])->assertRedirect(route('profil.edit'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('passwordbaru1', $owner->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-perangkat-lain']);
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertAuthenticatedAs($owner);
        $this->assertDatabaseHas('activity_logs', ['action' => 'akun.password', 'user_id' => $owner->id]);

        // Login ulang dengan password baru berhasil, password lama ditolak.
        auth()->logout();
        $this->post(route('login.post'), ['email' => $owner->email, 'password' => 'password-lama'])->assertSessionHasErrors('email');
        $this->post(route('login.post'), ['email' => $owner->email, 'password' => 'passwordbaru1'])->assertRedirect(route('dashboard'));
    }
}
