
<?php

use App\Enums\RentalStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();

            // Kode kontrak yang unik.
            $table->string('rental_code', 40)->unique();

            // Owner penanggung jawab kontrak.
            $table->foreignId('owner_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Penghuni yang menyewa.
            $table->foreignId('tenant_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Kamar yang disewa.
            $table->foreignId('room_id')
                ->constrained('rooms')
                ->restrictOnDelete();

            // Periode kontrak.
            $table->date('start_date');
            $table->date('end_date')->nullable();

            // Deposit disimpan dalam Rupiah bulat.
            $table->unsignedBigInteger('deposit_amount');

            // Lifecycle kontrak.
            $table->string('status', 32)
                ->default(RentalStatus::Draft->value);

            // Akan digunakan saat aktivasi/undangan penghuni.
            $table->timestamp('tenant_accepted_at')
                ->nullable();

            // Waktu inspeksi/penempatan aktual.
            $table->timestamp('actual_checkin_at')
                ->nullable();

            $table->timestamp('actual_checkout_at')
                ->nullable();

            $table->timestamp('completed_at')
                ->nullable();

            $table->timestamp('cancelled_at')
                ->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            // Indeks untuk pencarian dan validasi kontrak.
            $table->index(
                ['room_id', 'status', 'start_date', 'end_date'],
                'rentals_room_schedule_idx'
            );

            $table->index(['tenant_id', 'status']);
            $table->index(['owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};
