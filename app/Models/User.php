<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Atribut yang boleh diisi melalui mass assignment.
     *
     * activated_at sengaja tidak dimasukkan
     * agar status aktivasi tidak dapat diatur
     * secara bebas melalui User::create() atau fill().
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'role',
        'password',
    ];

    /**
     * Atribut yang disembunyikan dari
     * serialisasi JSON model.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Konversi tipe atribut.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',

            // Fase 4 - Tahap 7:
            // Status aktivasi akun Penghuni.
            'activated_at' => 'datetime',

            // Password di-hash otomatis oleh Laravel.
            'password' => 'hashed',

            // Role menggunakan PHP Enum.
            'role' => UserRole::class,
        ];
    }

    // --------------------------------------------------
    // HELPERS ROLE
    // --------------------------------------------------

    /**
     * Apakah pengguna merupakan Owner?
     */
    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    /**
     * Apakah pengguna merupakan Penghuni?
     */
    public function isTenant(): bool
    {
        return $this->role === UserRole::Tenant;
    }

    /**
     * Memeriksa apakah pengguna memiliki
     * salah satu role yang diberikan.
     */
    public function hasRole(UserRole|string ...$roles): bool
    {
        foreach ($roles as $role) {
            $role = $role instanceof UserRole
                ? $role
                : UserRole::tryFrom($role);

            if ($this->role === $role) {
                return true;
            }
        }

        return false;
    }

    // --------------------------------------------------
    // HELPER AKTIVASI AKUN - TAHAP 7
    // --------------------------------------------------

    /**
     * Menentukan apakah akun sudah aktif.
     *
     * Akun baru:
     * activated_at = NULL
     *
     * Akun aktif:
     * activated_at berisi timestamp.
     */
    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    /**
     * Rekening pengembalian deposit dalam bentuk tersamar,
     * contoh "BCA •••• 6789". Null bila belum dicatat.
     */
    public function maskedBankAccount(): ?string
    {
        $number = preg_replace('/\D+/', '', (string) $this->bank_account_number);

        if ($number === '' || blank($this->bank_name)) {
            return null;
        }

        return trim($this->bank_name) . ' •••• ' . substr($number, -4);
    }

    // --------------------------------------------------
    // QUERY SCOPES
    // --------------------------------------------------

    /**
     * Mengambil pengguna dengan role Owner.
     */
    public function scopeOwners(Builder $query): Builder
    {
        return $query->where(
            'role',
            UserRole::Owner->value
        );
    }

    /**
     * Mengambil pengguna dengan role Tenant.
     */
    public function scopeTenants(Builder $query): Builder
    {
        return $query->where(
            'role',
            UserRole::Tenant->value
        );
    }

    /**
     * Mengambil akun yang sudah aktif.
     */
    public function scopeActivated(Builder $query): Builder
    {
        return $query->whereNotNull('activated_at');
    }

    /**
     * Mengambil akun yang belum aktif.
     */
    public function scopeNotActivated(Builder $query): Builder
    {
        return $query->whereNull('activated_at');
    }

    // --------------------------------------------------
    // RELASI DATABASE
    // --------------------------------------------------

    /**
     * Riwayat kontrak sewa milik Penghuni.
     *
     * Foreign key:
     * rentals.tenant_id -> users.id
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(
            Rental::class,
            'tenant_id'
        );
    }

    /**
     * Riwayat undangan aktivasi yang
     * diterima oleh akun Penghuni.
     *
     * Foreign key:
     * tenant_invitations.tenant_id -> users.id
     */
    public function tenantInvitations(): HasMany
    {
        return $this->hasMany(
            TenantInvitation::class,
            'tenant_id'
        );
    }

    /**
     * Undangan aktivasi yang dibuat oleh Owner.
     *
     * Foreign key:
     * tenant_invitations.created_by -> users.id
     */
    public function createdTenantInvitations(): HasMany
    {
        return $this->hasMany(
            TenantInvitation::class,
            'created_by'
        );
    }
}
