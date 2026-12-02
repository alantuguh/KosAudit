<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposit_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_id')->unique()->constrained('rentals')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checkin_id')->constrained('inspections')->restrictOnDelete();
            $table->foreignId('checkout_id')->constrained('inspections')->restrictOnDelete();
            $table->string('status', 32)->default('draft');
            $table->unsignedInteger('revision_no')->default(0);
            $table->unsignedBigInteger('deposit_amount');
            $table->unsignedBigInteger('deduction_total')->default(0);
            $table->unsignedBigInteger('refund_amount');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->date('transferred_on')->nullable();
            $table->unsignedBigInteger('paid_amount')->nullable();
            $table->string('payment_reference', 120)->nullable()->unique();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->index(['owner_id', 'status']);
        });

        Schema::create('deposit_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deposit_case_id')->constrained('deposit_cases')->restrictOnDelete();
            $table->foreignId('checkin_item_id')->constrained('inspection_items')->restrictOnDelete();
            $table->foreignId('checkout_item_id')->constrained('inspection_items')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->string('item_name_snapshot', 100);
            $table->string('initial_condition', 20);
            $table->string('final_condition', 20);
            $table->string('decision', 20)->default('pending'); // pending|waived|charged
            $table->unsignedBigInteger('amount')->default(0);
            $table->text('reason')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['deposit_case_id', 'checkout_item_id'], 'deposit_findings_case_item_unique');
        });

        Schema::create('deposit_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deposit_case_id')->constrained('deposit_cases')->restrictOnDelete();
            $table->unsignedInteger('revision_no');
            $table->unsignedBigInteger('deposit_amount');
            $table->unsignedBigInteger('deduction_total');
            $table->unsignedBigInteger('refund_amount');
            $table->json('snapshot'); // Immutable published breakdown; never update via app
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['deposit_case_id', 'revision_no'], 'deposit_versions_case_revision_unique');
        });

        Schema::create('deposit_disputes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deposit_case_id')->constrained('deposit_cases')->restrictOnDelete();
            $table->unsignedInteger('revision_no');
            $table->text('reason');
            $table->string('status', 20)->default('open'); // open|addressed
            $table->text('owner_response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['deposit_case_id', 'revision_no'], 'deposit_disputes_case_revision_unique');
        });

        Schema::create('deposit_dispute_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispute_id')->unique()->constrained('deposit_disputes')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path', 512);
            $table->string('mime_type', 100);
            $table->unsignedInteger('file_size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_dispute_photos');
        Schema::dropIfExists('deposit_disputes');
        Schema::dropIfExists('deposit_versions');
        Schema::dropIfExists('deposit_findings');
        Schema::dropIfExists('deposit_cases');
    }
};
