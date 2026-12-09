<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur penyempurnaan alur audit:
 * pengaturan, notifikasi, log aktivitas, batas waktu respons, bukti transfer,
 * verifikasi item hilang, keausan wajar, diskusi per item, koreksi inspeksi,
 * dan kebijakan deposit yang disetujui sebelum sewa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table): void {
                $table->string('key', 80)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_role', 20)->nullable();
                $table->string('action', 80);
                $table->string('description', 500);
                $table->string('subject_type', 40)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->json('properties')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['action', 'created_at']);
                $table->index(['subject_type', 'subject_id']);
            });
        }

        Schema::table('deposit_cases', function (Blueprint $table): void {
            if (! Schema::hasColumn('deposit_cases', 'response_due_at')) {
                $table->timestamp('response_due_at')->nullable()->after('submitted_at');
                $table->timestamp('reminder_sent_at')->nullable()->after('response_due_at');
                $table->string('approval_source', 20)->nullable()->after('approved_at'); // tenant|timeout
                $table->string('transfer_proof_path', 512)->nullable()->after('paid_by');
                $table->string('transfer_proof_mime', 100)->nullable()->after('transfer_proof_path');
                $table->unsignedInteger('transfer_proof_size')->nullable()->after('transfer_proof_mime');
                $table->timestamp('tenant_received_at')->nullable()->after('transfer_proof_size');
                $table->text('tenant_receipt_issue')->nullable()->after('tenant_received_at');
            }
        });

        Schema::table('deposit_findings', function (Blueprint $table): void {
            if (! Schema::hasColumn('deposit_findings', 'missing_verification')) {
                // Untuk item "Tidak Ada": null (belum dicek) | confirmed (hilang) | found (ditemukan).
                $table->string('missing_verification', 20)->nullable()->after('final_condition');
                $table->text('missing_note')->nullable()->after('missing_verification');
            }
        });

        Schema::table('deposit_disputes', function (Blueprint $table): void {
            if (! Schema::hasColumn('deposit_disputes', 'finding_ids')) {
                $table->json('finding_ids')->nullable()->after('reason');
            }
        });

        if (! Schema::hasTable('deposit_finding_comments')) {
            Schema::create('deposit_finding_comments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('deposit_case_id')->constrained('deposit_cases')->cascadeOnDelete();
                // Nama item disimpan agar diskusi tetap terbaca walau temuan disinkron ulang.
                $table->unsignedSmallInteger('sort_order');
                $table->string('item_name', 100);
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->text('body');
                $table->timestamps();
                $table->index(['deposit_case_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('inspection_corrections')) {
            Schema::create('inspection_corrections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('inspection_id')->constrained('inspections')->restrictOnDelete();
                $table->foreignId('inspection_item_id')->constrained('inspection_items')->restrictOnDelete();
                $table->string('item_name', 100);
                $table->string('old_condition', 20)->nullable();
                $table->string('new_condition', 20);
                $table->text('old_notes')->nullable();
                $table->text('new_notes')->nullable();
                $table->text('reason');
                $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        // Rincian lama yang masih menunggu respons diberi batas waktu baru (3 hari dari sekarang),
        // agar tidak langsung dianggap disetujui saat fitur ini pertama kali aktif.
        \Illuminate\Support\Facades\DB::table('deposit_cases')
            ->where('status', 'awaiting_tenant')->whereNull('response_due_at')
            ->update(['response_due_at' => now()->addDays(3)]);

        Schema::table('rentals', function (Blueprint $table): void {
            if (! Schema::hasColumn('rentals', 'policy_snapshot')) {
                $table->text('policy_snapshot')->nullable()->after('notes');
                $table->timestamp('policy_accepted_at')->nullable()->after('policy_snapshot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table): void {
            $table->dropColumn(['policy_snapshot', 'policy_accepted_at']);
        });
        Schema::dropIfExists('inspection_corrections');
        Schema::dropIfExists('deposit_finding_comments');
        Schema::table('deposit_disputes', fn (Blueprint $t) => $t->dropColumn('finding_ids'));
        Schema::table('deposit_findings', fn (Blueprint $t) => $t->dropColumn(['missing_verification', 'missing_note']));
        Schema::table('deposit_cases', fn (Blueprint $t) => $t->dropColumn([
            'response_due_at', 'reminder_sent_at', 'approval_source', 'transfer_proof_path',
            'transfer_proof_mime', 'transfer_proof_size', 'tenant_received_at', 'tenant_receipt_issue',
        ]));
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('app_settings');
    }
};
