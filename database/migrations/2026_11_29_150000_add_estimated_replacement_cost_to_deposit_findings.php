<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deposit_findings', function (Blueprint $table): void {
            // Estimasi biaya perbaikan/penggantian; bukan potongan deposit otomatis.
            $table->unsignedBigInteger('estimated_replacement_cost')->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('deposit_findings', function (Blueprint $table): void {
            $table->dropColumn('estimated_replacement_cost');
        });
    }
};
