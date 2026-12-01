
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nomor telepon pengguna
            $table->string('phone', 20)
                ->nullable()
                ->after('email');

            // Ubah ENUM menjadi VARCHAR
            $table->string('role', 20)
                ->default('tenant')
                ->change();

            // Tambahkan index role
            $table->index('role', 'users_role_index');

            // Tambahkan soft delete
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_index');
            $table->dropColumn(['phone', 'deleted_at']);

            $table->enum('role', ['owner', 'tenant'])
                ->default('tenant')
                ->change();
        });
    }
};
