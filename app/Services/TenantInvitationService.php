<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Mail\TenantActivationMail;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantInvitationService
{
    private const INVITATION_HOURS = 48;
    private const RESEND_COOLDOWN_MINUTES = 5;
    private const MAX_INVITATIONS_PER_24_HOURS = 4; // termasuk undangan pertama

    /** Membuat Penghuni baru dan undangan pertama. Dipanggil dari Web dan API Owner. */
    public function inviteNewTenant(User $owner, array $data): User
    {
        abort_unless($owner->isOwner(), 403);

        [$tenant, $plainToken] = DB::transaction(function () use ($owner, $data): array {
            $tenant = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                ...\App\Support\BankAccountRules::normalize($data),
                'role' => UserRole::Tenant,
                // Password acak tidak pernah diberikan kepada Owner atau Penghuni.
                'password' => Str::random(64),
            ]);

            $plainToken = $this->newInvitation($tenant, $owner);
            return [$tenant, $plainToken];
        }, attempts: 3);

        $this->sendMail($tenant, $plainToken);
        return $tenant;
    }

    /**
     * Terbitkan undangan pengganti; token lama dicabut dalam transaksi MySQL.
     * Ada jeda lima menit dan paling banyak empat undangan dalam 24 jam.
     * Dipanggil hanya setelah Owner terautentikasi; tetap memeriksa role di sini.
     */
    public function resend(User $owner, User $tenant): void
    {
        abort_unless($owner->isOwner(), 403);

        [$lockedTenant, $plainToken] = DB::transaction(function () use ($owner, $tenant): array {
            // Selalu kunci user sebelum baris invitation, sama seperti activate().
            $lockedTenant = User::query()
                ->lockForUpdate()
                ->findOrFail($tenant->getKey());

            if (! $lockedTenant->isTenant() || $lockedTenant->isActivated()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan hanya dapat dikirim ulang untuk akun Penghuni yang belum aktif.',
                ]);
            }

            $latest = TenantInvitation::query()
                ->where('tenant_id', $lockedTenant->id)
                ->orderByDesc('id')
                ->first();

            if ($latest?->created_at !== null &&
                $latest->created_at->gt(now()->subMinutes(self::RESEND_COOLDOWN_MINUTES))) {
                throw ValidationException::withMessages([
                    'invitation' => 'Tunggu minimal 5 menit sejak undangan terakhir sebelum mengirim ulang.',
                ]);
            }

            $sentLastDay = TenantInvitation::query()
                ->where('tenant_id', $lockedTenant->id)
                ->where('created_at', '>=', now()->subHours(24))
                ->count();

            if ($sentLastDay >= self::MAX_INVITATIONS_PER_24_HOURS) {
                throw ValidationException::withMessages([
                    'invitation' => 'Batas 4 undangan per 24 jam untuk akun ini sudah tercapai.',
                ]);
            }

            // Semua token aktif sebelumnya (termasuk yang sudah kedaluwarsa)
            // ditandai revoked agar audit trail tetap tersimpan.
            TenantInvitation::query()
                ->where('tenant_id', $lockedTenant->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);

            $plainToken = $this->newInvitation($lockedTenant, $owner);
            return [$lockedTenant, $plainToken];
        }, attempts: 3);

        // Pengiriman dilakukan setelah commit, agar token sudah ada di database.
        // Untuk produksi, gunakan transactional outbox / queue retry.
        $this->sendMail($lockedTenant, $plainToken);
    }

    /** Digunakan GET halaman aktivasi; POST tetap mengecek ulang di transaksi. */
    public function isValid(string $token): bool
    {
        if (! preg_match('/^[A-Za-z0-9]{64}$/', $token)) {
            return false;
        }

        $invitation = TenantInvitation::query()
            ->with('tenant')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $invitation !== null
            && $invitation->isUsable()
            && $invitation->tenant !== null
            && $invitation->tenant->isTenant()
            && ! $invitation->tenant->isActivated();
    }

    /**
     * Aktivasi satu kali pakai; lock ordering diselaraskan dengan resend():
     * user dahulu, kemudian undangan. Ini mengurangi risiko deadlock.
     */
    public function activate(string $token, string $password): User
    {
        abort_unless((bool) preg_match('/^[A-Za-z0-9]{64}$/', $token), 404);
        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($hash, $password): User {
            $preview = TenantInvitation::query()
                ->where('token_hash', $hash)
                ->firstOrFail();

            $tenant = User::query()
                ->lockForUpdate()
                ->findOrFail($preview->tenant_id);

            $invitation = TenantInvitation::query()
                ->whereKey($preview->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                hash_equals($hash, $invitation->token_hash)
                && $invitation->isUsable()
                && $tenant->isTenant()
                && ! $tenant->isActivated(),
                404
            );

            // Cast password => hashed pada User otomatis menyimpan hash.
            $tenant->password = $password;
            $tenant->activated_at = now();
            $tenant->email_verified_at ??= now();
            $tenant->save();

            $invitation->used_at = now();
            $invitation->save();

            return $tenant;
        }, attempts: 3);
    }

    /** Hanya hash token yang disimpan dalam database. */
    private function newInvitation(User $tenant, User $owner): string
    {
        $token = Str::random(64);

        TenantInvitation::create([
            'tenant_id' => $tenant->id,
            'created_by' => $owner->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::INVITATION_HOURS),
        ]);

        return $token;
    }

    private function sendMail(User $tenant, string $plainToken): void
    {
        Mail::to($tenant->email)->send(new TenantActivationMail(
            $tenant->name,
            route('tenant.activation.show', ['token' => $plainToken])
        ));
    }
}
