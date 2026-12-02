<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantInvitation extends Model
{
    /**
     * Kolom yang boleh diisi oleh
     * TenantInvitationService.
     */
    protected $fillable = [
        'tenant_id',
        'created_by',
        'token_hash',
        'expires_at',
        'used_at',
        'revoked_at',
    ];

    /**
     * Hash token disembunyikan
     * dari serialisasi JSON.
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * Konversi atribut tanggal.
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke akun Penghuni.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'tenant_id'
        );
    }

    /**
     * Relasi ke Owner pembuat undangan.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /**
     * Periksa apakah undangan masih berlaku.
     */
    public function isUsable(): bool
    {
        return $this->used_at === null
            && $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
