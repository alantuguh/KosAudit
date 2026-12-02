<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained('rentals')->restrictOnDelete();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            // check_in atau check_out; divalidasi di Request dan Service (Tahap 8C).
            $table->string('type', 20);
            // draft atau completed. Hanya completed yang berdampak pada status sewa.
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            // Mencegah dua pemeriksaan check-in atau check-out per kontrak.
            $table->unique(['rental_id', 'type'], 'inspections_rental_type_unique');
            $table->index(['type', 'status'], 'inspections_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
