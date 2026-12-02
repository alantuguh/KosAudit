<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            // Tetap menyimpan snapshot meskipun MasterItem dihapus permanen.
            $table->foreignId('master_item_id')->nullable()->constrained('master_items')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->string('item_name_snapshot', 100);
            $table->unsignedTinyInteger('quantity_snapshot');
            // baik, lecet, rusak, tidak_ada; NULL boleh ketika draft.
            $table->string('condition', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['inspection_id', 'sort_order'], 'inspection_items_order_unique');
            $table->unique(['inspection_id', 'master_item_id'], 'inspection_items_master_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_items');
    }
};
