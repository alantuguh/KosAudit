
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel undangan aktivasi.
     */
    public function up(): void
    {
        Schema::create('tenant_invitations', function (Blueprint $table) {
            $table->id();

            // Akun Penghuni penerima undangan.
            $table->foreignId('tenant_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Owner yang membuat undangan.
            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            // Hanya hash token yang disimpan.
            $table->string('token_hash', 64)->unique();

            // Masa berlaku aktivasi.
            $table->timestamp('expires_at');

            // Terisi setelah aktivasi berhasil.
            $table->timestamp('used_at')->nullable();

            // Terisi jika undangan dicabut.
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->index([
                'tenant_id',
                'used_at',
                'revoked_at',
            ]);
        });
    }

    /**
     * Membatalkan migration.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_invitations');
    }
};
