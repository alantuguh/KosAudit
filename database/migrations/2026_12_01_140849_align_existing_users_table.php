<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyelaraskan tabel users lama (hasil import kosaudit.sql) dengan skema terbaru.
 * Setiap langkah dicek lebih dulu agar aman pada database baru (migrate:fresh)
 * yang tabel users-nya sudah dibuat lengkap oleh migration 0001_01_01_000000.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasPhone = Schema::hasColumn('users', 'phone');
        $hasDeletedAt = Schema::hasColumn('users', 'deleted_at');
        $hasRoleIndex = $this->hasRoleIndex();

        Schema::table('users', function (Blueprint $table) use ($hasPhone, $hasDeletedAt, $hasRoleIndex) {
            // Nomor telepon pengguna
            if (! $hasPhone) {
                $table->string('phone', 20)
                    ->nullable()
                    ->after('email');
            }

            // Ubah ENUM menjadi VARCHAR
            $table->string('role', 20)
                ->default('tenant')
                ->change();

            // Tambahkan index role
            if (! $hasRoleIndex) {
                $table->index('role', 'users_role_index');
            }

            // Tambahkan soft delete
            if (! $hasDeletedAt) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        // Tidak dibalik: kolom ini juga bagian dari skema dasar users.
    }

    private function hasRoleIndex(): bool
    {
        foreach (Schema::getIndexes('users') as $index) {
            if ($index['columns'] === ['role']) {
                return true;
            }
        }

        return false;
    }
};
