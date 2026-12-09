<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\Notify;
use App\Support\StatusLabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Tahap 11A-D. Rupiah integer, zero automatic fees, immutable published revisions.
 * Lock order for state transitions: rental -> case -> finding/dispute.
 */
final class DepositAuditService
{
    private function fail(string $message, string $field = 'deposit'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function isOwner(User $user, object $case): void
    {
        abort_unless($user->isOwner() && (int) $case->owner_id === (int) $user->id, 403);
    }

    private function isTenant(User $user, object $case): void
    {
        abort_unless($user->isTenant() && (int) $case->tenant_id === (int) $user->id, 403);
    }

    /** Read-only authorization; tenant cannot see the unpublished first draft. */
    public function viewCase(User $user, int $caseId): object
    {
        $case = DB::table('deposit_cases')->where('id', $caseId)->first();
        abort_if($case === null, 404);
        if ($user->isOwner()) {
            $this->isOwner($user, $case);
        } elseif ($user->isTenant()) {
            $this->isTenant($user, $case);
            abort_if((int) $case->revision_no === 0, 404);
        } else {
            abort(403);
        }
        return $case;
    }

    /** Returns locked rental and case; matches the lock ordering used by other transitions. */
    private function lockCase(int $caseId): array
    {
        $pointer = DB::table('deposit_cases')->where('id', $caseId)->first();
        abort_if($pointer === null, 404);
        $rental = Rental::query()->whereKey($pointer->rental_id)->lockForUpdate()->firstOrFail();
        $case = DB::table('deposit_cases')->where('id', $caseId)->lockForUpdate()->first();
        abort_if($case === null, 404);
        return [$rental, $case];
    }

    public function start(User $owner, int $rentalId): int
    {
        abort_unless($owner->isOwner(), 403);

        return DB::transaction(function () use ($owner, $rentalId): int {
            $rental = Rental::query()->whereKey($rentalId)->lockForUpdate()->firstOrFail();
            abort_unless((int) $rental->owner_id === (int) $owner->id, 403);
            $existing = DB::table('deposit_cases')->where('rental_id', $rentalId)->first();
            if ($existing !== null) {
                return (int) $existing->id;
            }
            if ($rental->getRawOriginal('status') !== 'checkout_done') {
                $this->fail('Audit deposit hanya dapat dimulai setelah Check-out final.');
            }

            $comparison = app(InspectionComparisonService::class)->compare($rental);
            if ($comparison['totals']['perlu_verifikasi'] > 0) {
                $this->fail('Snapshot inspeksi belum cocok. Verifikasi item sebelum memulai audit deposit.');
            }

            $deposit = (int) $rental->deposit_amount;
            $time = now();
            $caseId = DB::table('deposit_cases')->insertGetId([
                'rental_id' => $rentalId,
                'owner_id' => $owner->id,
                'tenant_id' => $rental->tenant_id,
                'checkin_id' => $comparison['checkIn']->id,
                'checkout_id' => $comparison['checkOut']->id,
                'status' => 'draft',
                'revision_no' => 0,
                'deposit_amount' => $deposit,
                'deduction_total' => 0,
                'refund_amount' => $deposit,
                'created_at' => $time,
                'updated_at' => $time,
            ]);
            $inByOrder = $comparison['checkIn']->items->keyBy('sort_order');
            $outByOrder = $comparison['checkOut']->items->keyBy('sort_order');
            foreach ($comparison['rows']->where('result', 'memburuk') as $row) {
                $order = $row['sort_order'];
                $in = $inByOrder->get($order);
                $out = $outByOrder->get($order);
                DB::table('deposit_findings')->insert([
                    'deposit_case_id' => $caseId,
                    'checkin_item_id' => $in->id,
                    'checkout_item_id' => $out->id,
                    'sort_order' => $order,
                    'item_name_snapshot' => $row['item_name'],
                    'initial_condition' => $in->condition,
                    'final_condition' => $out->condition,
                    'decision' => 'pending',
                    'amount' => 0,
                    'reason' => null,
                    'created_at' => $time,
                    'updated_at' => $time,
                ]);
            }
            return $caseId;
        }, 3);
    }

    public function decide(User $owner, int $caseId, int $findingId, array $input): void
    {
        DB::transaction(function () use ($owner, $caseId, $findingId, $input): void {
            [, $case] = $this->lockCase($caseId);
            $this->isOwner($owner, $case);
            if ($case->status !== 'draft') {
                $this->fail('Keputusan hanya dapat diubah ketika audit masih draft.');
            }
            $finding = DB::table('deposit_findings')->where('id', $findingId)
                ->where('deposit_case_id', $caseId)->lockForUpdate()->first();
            abort_if($finding === null, 404);
            $decision = (string) $input['decision'];
            if (! in_array($decision, ['pending', 'waived', 'charged', 'wear'], true)) {
                $this->fail('Keputusan tidak dikenal.', 'decision');
            }

            // Item "Tidak Ada" wajib diverifikasi ulang sebelum dianggap hilang.
            $isMissing = $finding->final_condition === 'tidak_ada';
            $missingCheck = $isMissing ? ($input['missing_verification'] ?? $finding->missing_verification) : null;
            $missingNote = trim((string) ($input['missing_note'] ?? ''));
            if ($isMissing && $decision !== 'pending') {
                if (! in_array($missingCheck, ['confirmed', 'found'], true)) {
                    $this->fail('Item tidak ditemukan saat Check-out. Pilih hasil verifikasi ulang: ditemukan kembali atau dikonfirmasi hilang.', 'missing_verification');
                }
                if ($missingCheck === 'found' && $decision === 'charged') {
                    $this->fail('Item sudah ditemukan kembali sehingga tidak dapat dipotong sebagai barang hilang.', 'decision');
                }
                if ($decision === 'wear') {
                    $this->fail('Barang hilang bukan keausan wajar. Pilih "Tanpa potongan" atau "Potong deposit".', 'decision');
                }
            }
            if ($decision === 'charged' && (int) $case->deposit_amount === 0) {
                $this->fail('Deposit kontrak ini Rp0, sehingga tidak ada dana yang dapat dipotong. Pilih "Tanpa potongan" atau "Keausan wajar".', 'decision');
            }

            $amount = $decision === 'charged' ? (int) ($input['amount'] ?? 0) : 0;

            // Kompatibilitas dengan formulir lama: bila estimasi tidak dikirim,
            // estimasi awal untuk keputusan charged sama dengan potongannya.
            $estimateInput = $input['estimated_replacement_cost'] ?? null;
            $estimatedCost = $estimateInput === null
                ? $amount
                : (int) $estimateInput;

            $reason = trim((string) ($input['reason'] ?? ''));
            if ($estimatedCost < 0) {
                $this->fail('Estimasi biaya tidak boleh negatif.', 'estimated_replacement_cost');
            }
            if ($decision === 'charged' && $amount > $estimatedCost) {
                $this->fail('Potongan tidak boleh melebihi estimasi biaya.', 'amount');
            }
            if (in_array($decision, ['pending', 'wear'], true)) {
                $estimatedCost = 0;
            }
            if ($decision === 'wear' && $reason === '') {
                $reason = 'Keausan wajar akibat pemakaian normal; tidak dipotong sesuai kebijakan deposit.';
            }
            if ($decision === 'charged') {
                if ($amount <= 0 || $amount > (int) $case->deposit_amount || $reason === '') {
                    $this->fail('Potongan harus positif, tidak melebihi deposit, serta memiliki alasan.', 'amount');
                }
                $hasPhoto = DB::table('inspection_photos')
                    ->where('inspection_item_id', $finding->checkout_item_id)->exists();
                if (! $hasPhoto) {
                    $this->fail('Potongan membutuhkan foto bukti Check-out pada item terkait.', 'decision');
                }
            }
            DB::table('deposit_findings')->where('id', $findingId)->update([
                'missing_verification' => $isMissing ? $missingCheck : null,
                'missing_note' => $isMissing && $missingNote !== '' ? $missingNote : ($isMissing ? $finding->missing_note : null),
                'decision' => $decision,
                'amount' => $amount,
                'estimated_replacement_cost' => $estimatedCost,
                'reason' => $reason === '' ? null : $reason,
                'verified_by' => $decision === 'pending' ? null : $owner->id,
                'verified_at' => $decision === 'pending' ? null : now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    /** Protect against changes to final inspection snapshots after the audit began. */
    private function assertFreshComparison(object $case, Rental $rental, array $findings): void
    {
        $comparison = app(InspectionComparisonService::class)->compare($rental);
        if ($comparison['totals']['perlu_verifikasi'] > 0
            || (int) $comparison['checkIn']->id !== (int) $case->checkin_id
            || (int) $comparison['checkOut']->id !== (int) $case->checkout_id
            || (int) $rental->deposit_amount !== (int) $case->deposit_amount) {
            $this->fail('Data inspeksi atau deposit awal berubah. Audit harus ditinjau ulang.');
        }
        $worsened = $comparison['rows']->where('result', 'memburuk')->values();
        if ($worsened->count() !== count($findings)) {
            $this->fail('Daftar temuan tidak cocok dengan komparasi terbaru.');
        }
        foreach ($worsened as $row) {
            $entry = collect($findings)->first(fn (object $f): bool => (int) $f->sort_order === (int) $row['sort_order']);
            if ($entry === null
                || $entry->item_name_snapshot !== $row['item_name']
                || $entry->initial_condition !== $comparison['checkIn']->items->firstWhere('sort_order', $row['sort_order'])->condition
                || $entry->final_condition !== $comparison['checkOut']->items->firstWhere('sort_order', $row['sort_order'])->condition) {
                $this->fail('Temuan audit tidak sesuai snapshot inspeksi.');
            }
        }
    }

    public function publish(User $owner, int $caseId): void
    {
        DB::transaction(function () use ($owner, $caseId): void {
            [$rental, $case] = $this->lockCase($caseId);
            $this->isOwner($owner, $case);
            if ($case->status !== 'draft') {
                $this->fail('Hanya audit draft yang dapat dikirim.');
            }
            $findings = DB::table('deposit_findings')->where('deposit_case_id', $caseId)
                ->orderBy('sort_order')->lockForUpdate()->get()->all();
            $this->assertFreshComparison($case, $rental, $findings);
            $total = 0;
            $snapshot = [];
            foreach ($findings as $finding) {
                if (! in_array($finding->decision, ['waived', 'charged', 'wear'], true)
                    || $finding->verified_at === null) {
                    $this->fail('Seluruh temuan harus diverifikasi sebelum dikirim.');
                }
                if ($finding->final_condition === 'tidak_ada'
                    && ! in_array($finding->missing_verification, ['confirmed', 'found'], true)) {
                    $this->fail('Item "' . $finding->item_name_snapshot . '" belum diverifikasi ulang sebagai hilang atau ditemukan.');
                }
                $amount = (int) $finding->amount;
                if (in_array($finding->decision, ['waived', 'wear'], true) && $amount !== 0) {
                    $this->fail('Temuan tanpa potongan harus bernilai Rp0.');
                }
                if ($finding->decision === 'charged') {
                    if ($amount <= 0 || trim((string) $finding->reason) === '') {
                        $this->fail('Potongan perlu nominal dan alasan yang sah.');
                    }
                    if (! DB::table('inspection_photos')->where('inspection_item_id', $finding->checkout_item_id)->exists()) {
                        $this->fail('Foto bukti potongan tidak ditemukan.');
                    }
                }
                $total += $amount;
                if ($total > (int) $case->deposit_amount) {
                    $this->fail('Total potongan tidak boleh lebih besar daripada deposit awal.');
                }
                $photosIn = DB::table('inspection_photos')->where('inspection_item_id', $finding->checkin_item_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $photosOut = DB::table('inspection_photos')->where('inspection_item_id', $finding->checkout_item_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $snapshot[] = [
                    'finding_id' => (int) $finding->id,
                    'item' => $finding->item_name_snapshot,
                    'initial_condition' => $finding->initial_condition,
                    'final_condition' => $finding->final_condition,
                    'decision' => $finding->decision,
                    'missing_verification' => $finding->missing_verification,
                    'missing_note' => $finding->missing_note,
                    'amount' => $amount,
                    // Simpan nilai saat rincian diterbitkan agar revisi historis tetap utuh.
                    // Untuk data draft lama yang belum punya estimasi, gunakan potongan.
                    'estimated_replacement_cost' => max(
                        (int) ($finding->estimated_replacement_cost ?? 0),
                        $amount
                    ),
                    'reason' => $finding->reason,
                    'before_photo_ids' => $photosIn,
                    'after_photo_ids' => $photosOut,
                ];
            }
            $revision = (int) $case->revision_no + 1;
            $refund = max(0, (int) $case->deposit_amount - $total);
            $at = now();
            $dueAt = $at->copy()->addDays(app(AppSettings::class)->responseDays());
            DB::table('deposit_versions')->insert([
                'deposit_case_id' => $caseId,
                'revision_no' => $revision,
                'deposit_amount' => $case->deposit_amount,
                'deduction_total' => $total,
                'refund_amount' => $refund,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'published_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'status' => 'awaiting_tenant',
                'revision_no' => $revision,
                'deduction_total' => $total,
                'refund_amount' => $refund,
                'submitted_at' => $at,
                'response_due_at' => $dueAt,
                'reminder_sent_at' => null,
                'approved_at' => null,
                'approval_source' => null,
                'updated_at' => $at,
            ]);

            $deadline = CarbonImmutable::parse($dueAt)->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') . ' WIB';
            DB::afterCommit(fn () => Notify::user(
                (int) $case->tenant_id,
                $revision > 1 ? "Rincian deposit direvisi (Revisi {$revision})" : 'Rincian deposit telah diterbitkan',
                'Deposit kembali ' . StatusLabel::rupiah($refund) . " dari potongan " . StatusLabel::rupiah($total)
                    . ". Mohon setujui atau ajukan keberatan sebelum {$deadline}.",
                route('deposit.tenant.show', ['case' => $caseId]),
                'fact_check', 'warning', 'deposit.terbit'
            ));
        }, 3);
    }

    public function approve(User $tenant, int $caseId): void
    {
        DB::transaction(function () use ($tenant, $caseId): void {
            [, $case] = $this->lockCase($caseId);
            $this->isTenant($tenant, $case);
            if ($case->status !== 'awaiting_tenant') {
                $this->fail('Persetujuan hanya tersedia untuk rincian yang menunggu konfirmasi.');
            }
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'status' => 'approved', 'approved_at' => now(), 'approval_source' => 'tenant', 'updated_at' => now(),
            ]);
            DB::afterCommit(fn () => Notify::user(
                (int) $case->owner_id,
                "{$tenant->name} menyetujui rincian deposit",
                'Silakan transfer ' . StatusLabel::rupiah((int) $case->refund_amount) . ' lalu catat transfer beserta buktinya.',
                route('deposit.audit.show', ['rental' => $case->rental_id]),
                'task_alt', 'success', 'deposit.setuju'
            ));
        }, 3);
    }

    /** @param list<int> $findingIds Temuan yang dikeberatkan (opsional). */
    public function dispute(User $tenant, int $caseId, string $reason, ?UploadedFile $photo = null, array $findingIds = []): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($tenant, $caseId, $reason, $photo, $findingIds, &$path): void {
                [, $case] = $this->lockCase($caseId);
                $this->isTenant($tenant, $case);
                if ($case->status !== 'awaiting_tenant') {
                    $this->fail('Keberatan hanya bisa diajukan saat menunggu konfirmasi.');
                }
                $at = now();
                $disputeId = DB::table('deposit_disputes')->insertGetId([
                    'deposit_case_id' => $caseId,
                    'revision_no' => $case->revision_no,
                    'reason' => $reason,
                    'finding_ids' => $findingIds === [] ? null : json_encode(array_values(array_unique(array_map('intval', $findingIds)))),
                    'status' => 'open',
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
                if ($photo !== null) {
                    $mime = $photo->getMimeType();
                    $ext = match ($mime) {
                        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                        default => null,
                    };
                    if ($ext === null) {
                        $this->fail('Format bukti keberatan harus JPG, PNG, atau WebP.', 'photo');
                    }
                    $path = $photo->storeAs(
                        'deposit-disputes/' . $disputeId,
                        Str::uuid() . '.' . $ext,
                        'local'
                    );
                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('Gagal menyimpan bukti keberatan.');
                    }
                    DB::table('deposit_dispute_photos')->insert([
                        'dispute_id' => $disputeId,
                        'uploaded_by' => $tenant->id,
                        'disk' => 'local',
                        'path' => $path,
                        'mime_type' => $mime,
                        'file_size' => (int) $photo->getSize(),
                        'created_at' => $at,
                        'updated_at' => $at,
                    ]);
                }
                DB::table('deposit_cases')->where('id', $caseId)->update([
                    'status' => 'disputed', 'updated_at' => $at,
                ]);
                DB::afterCommit(fn () => Notify::user(
                    (int) $case->owner_id,
                    "Keberatan deposit dari {$tenant->name}",
                    mb_strimwidth($reason, 0, 140, '…'),
                    route('deposit.audit.show', ['rental' => $case->rental_id]),
                    'report_problem', 'danger', 'deposit.keberatan'
                ));
            }, 3);
        } catch (Throwable $e) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /** Owner must respond, then revise/re-publish. Old version & dispute remain immutable. */
    public function reopen(User $owner, int $caseId, string $response): void
    {
        DB::transaction(function () use ($owner, $caseId, $response): void {
            [, $case] = $this->lockCase($caseId);
            $this->isOwner($owner, $case);
            if ($case->status !== 'disputed') {
                $this->fail('Tidak ada keberatan aktif untuk ditanggapi.');
            }
            $dispute = DB::table('deposit_disputes')->where('deposit_case_id', $caseId)
                ->where('revision_no', $case->revision_no)->lockForUpdate()->first();
            abort_if($dispute === null, 404);
            DB::table('deposit_disputes')->where('id', $dispute->id)->update([
                'status' => 'addressed',
                'owner_response' => $response,
                'responded_by' => $owner->id,
                'responded_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'status' => 'draft', 'approved_at' => null, 'approval_source' => null,
                'response_due_at' => null, 'updated_at' => now(),
            ]);
            DB::afterCommit(fn () => Notify::user(
                (int) $case->tenant_id,
                'Keberatan Anda telah ditanggapi',
                'Pengelola sedang merevisi rincian deposit. Tanggapan: ' . mb_strimwidth($response, 0, 120, '…'),
                route('deposit.tenant.show', ['case' => $caseId]),
                'forum', 'info', 'deposit.tanggapan'
            ));
        }, 3);
    }

    /**
     * Only record an external/manual transfer; no money is sent by KosAudit.
     * Bukti transfer (foto/PDF) disimpan privat dan dapat dilihat Penghuni.
     * Deposit Rp0 (sisa nol) diselesaikan tanpa transfer.
     */
    public function recordTransfer(User $owner, int $caseId, int $amount, string $reference, string $date, ?UploadedFile $proof = null): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($owner, $caseId, $amount, $reference, $date, $proof, &$path): void {
                [, $case] = $this->lockCase($caseId);
                $this->isOwner($owner, $case);
                if ($case->status !== 'approved' || $case->approved_at === null) {
                    $this->fail('Pengembalian hanya dapat dicatat sesudah persetujuan Penghuni.');
                }
                if ($amount !== (int) $case->refund_amount) {
                    $this->fail('Jumlah transfer wajib sama dengan deposit yang disetujui.', 'amount');
                }
                $zero = (int) $case->refund_amount === 0;
                if ($zero) {
                    $reference = trim($reference) !== '' ? $reference : 'TANPA-TRANSFER-' . $caseId;
                }
                $mime = null;
                $size = null;
                if ($proof !== null) {
                    $mime = $proof->getMimeType();
                    $ext = match ($mime) {
                        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
                        default => null,
                    };
                    if ($ext === null) {
                        $this->fail('Bukti transfer harus berupa JPG, PNG, WebP, atau PDF.', 'proof');
                    }
                    $path = $proof->storeAs('deposit-transfers/' . $caseId, Str::uuid() . '.' . $ext, 'local');
                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('Gagal menyimpan bukti transfer.');
                    }
                    $size = (int) $proof->getSize();
                }
                DB::table('deposit_cases')->where('id', $caseId)->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'transferred_on' => $date,
                    'paid_amount' => $amount,
                    'payment_reference' => $reference,
                    'paid_by' => $owner->id,
                    'transfer_proof_path' => $path,
                    'transfer_proof_mime' => $mime,
                    'transfer_proof_size' => $size,
                    'tenant_received_at' => $zero ? now() : null,
                    'updated_at' => now(),
                ]);
                DB::afterCommit(fn () => Notify::user(
                    (int) $case->tenant_id,
                    $zero ? 'Proses deposit selesai' : 'Deposit telah ditransfer',
                    $zero
                        ? 'Sisa deposit Rp0 sehingga tidak ada transfer. Rincian tetap dapat dilihat sebagai arsip.'
                        : StatusLabel::rupiah($amount) . " ditransfer (ref. {$reference}). Lihat bukti transfer lalu konfirmasi bila dana sudah diterima.",
                    route('deposit.tenant.show', ['case' => $caseId]),
                    'payments', 'success', 'deposit.transfer'
                ));
            }, 3);
        } catch (Throwable $e) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /** Penghuni mengonfirmasi dana sudah masuk ke rekeningnya. */
    public function confirmReceived(User $tenant, int $caseId): void
    {
        DB::transaction(function () use ($tenant, $caseId): void {
            [, $case] = $this->lockCase($caseId);
            $this->isTenant($tenant, $case);
            if ($case->status !== 'paid') {
                $this->fail('Konfirmasi hanya tersedia setelah transfer dicatat.');
            }
            if ($case->tenant_received_at !== null) {
                return;
            }
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'tenant_received_at' => now(), 'tenant_receipt_issue' => null, 'updated_at' => now(),
            ]);
            DB::afterCommit(fn () => Notify::user(
                (int) $case->owner_id,
                "{$tenant->name} mengonfirmasi deposit diterima",
                'Proses deposit selesai sepenuhnya.',
                route('deposit.audit.show', ['rental' => $case->rental_id]),
                'verified', 'success', 'deposit.diterima'
            ));
        }, 3);
    }

    /** Penghuni melaporkan dana belum masuk; Owner diberi tahu untuk mengecek ulang. */
    public function reportNotReceived(User $tenant, int $caseId, string $note): void
    {
        DB::transaction(function () use ($tenant, $caseId, $note): void {
            [, $case] = $this->lockCase($caseId);
            $this->isTenant($tenant, $case);
            if ($case->status !== 'paid' || $case->tenant_received_at !== null) {
                $this->fail('Laporan hanya tersedia untuk transfer yang belum dikonfirmasi.');
            }
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'tenant_receipt_issue' => $note, 'updated_at' => now(),
            ]);
            DB::afterCommit(fn () => Notify::user(
                (int) $case->owner_id,
                "{$tenant->name}: dana deposit belum diterima",
                mb_strimwidth($note, 0, 140, '…'),
                route('deposit.audit.show', ['rental' => $case->rental_id]),
                'error', 'danger', 'deposit.belum_diterima'
            ));
        }, 3);
    }

    /** Owner memperpanjang batas waktu respons Penghuni. */
    public function extendDeadline(User $owner, int $caseId, int $days): void
    {
        DB::transaction(function () use ($owner, $caseId, $days): void {
            [, $case] = $this->lockCase($caseId);
            $this->isOwner($owner, $case);
            if ($case->status !== 'awaiting_tenant') {
                $this->fail('Batas waktu hanya dapat diperpanjang saat menunggu respons Penghuni.');
            }
            $base = $case->response_due_at && now()->lt($case->response_due_at) ? CarbonImmutable::parse($case->response_due_at) : CarbonImmutable::now();
            $due = $base->addDays(max(1, min(14, $days)));
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'response_due_at' => $due, 'reminder_sent_at' => null, 'updated_at' => now(),
            ]);
            $label = $due->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') . ' WIB';
            DB::afterCommit(fn () => Notify::user(
                (int) $case->tenant_id,
                'Batas waktu respons deposit diperpanjang',
                "Anda dapat menyetujui atau mengajukan keberatan hingga {$label}.",
                route('deposit.tenant.show', ['case' => $caseId]),
                'event', 'info', 'deposit.perpanjang'
            ));
        }, 3);
    }

    /**
     * Pengingat & batas waktu respons Penghuni.
     * Dipanggil oleh scheduler (kosaudit:deposit-deadlines) dan juga secara ringan
     * saat halaman deposit/dashboard dibuka, sehingga tetap berjalan tanpa cron.
     *
     * @return array{reminded:int, auto_approved:int}
     */
    public function sweepDeadlines(): array
    {
        $settings = app(AppSettings::class);
        $now = now();
        $reminded = 0;
        $approved = 0;

        $soon = DB::table('deposit_cases')
            ->where('status', 'awaiting_tenant')
            ->whereNotNull('response_due_at')
            ->whereNull('reminder_sent_at')
            ->where('response_due_at', '>', $now)
            ->where('response_due_at', '<=', $now->copy()->addHours($settings->reminderHours()))
            ->limit(100)->get();
        foreach ($soon as $case) {
            $updated = DB::table('deposit_cases')->where('id', $case->id)->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => $now]);
            if ($updated === 0) {
                continue;
            }
            $reminded++;
            $label = CarbonImmutable::parse($case->response_due_at)->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') . ' WIB';
            Notify::user((int) $case->tenant_id, 'Pengingat: rincian deposit menunggu respons Anda',
                "Batas waktu respons {$label}." . ($settings->autoApprove() ? ' Setelah itu rincian dianggap disetujui.' : ''),
                route('deposit.tenant.show', ['case' => $case->id]), 'alarm', 'warning', 'deposit.pengingat');
            ActivityLog::record(null, 'deposit.pengingat', "Pengingat batas waktu respons dikirim ke penghuni (kasus #{$case->id})", 'deposit_case', (int) $case->id);
        }

        if (! $settings->autoApprove()) {
            return ['reminded' => $reminded, 'auto_approved' => 0];
        }

        $expired = DB::table('deposit_cases')
            ->where('status', 'awaiting_tenant')
            ->whereNotNull('response_due_at')
            ->where('response_due_at', '<=', $now)
            ->limit(100)->pluck('id');
        foreach ($expired as $caseId) {
            $done = DB::transaction(function () use ($caseId, $now): ?object {
                [, $case] = $this->lockCase((int) $caseId);
                if ($case->status !== 'awaiting_tenant' || $case->response_due_at === null || $now->lt($case->response_due_at)) {
                    return null;
                }
                DB::table('deposit_cases')->where('id', $caseId)->update([
                    'status' => 'approved', 'approved_at' => $now, 'approval_source' => 'timeout', 'updated_at' => $now,
                ]);

                return $case;
            }, 3);
            if ($done === null) {
                continue;
            }
            $approved++;
            Notify::user((int) $done->tenant_id, 'Rincian deposit dianggap disetujui',
                'Batas waktu respons telah lewat tanpa tanggapan, sehingga rincian disetujui otomatis sesuai kebijakan. Pengelola akan mentransfer ' . StatusLabel::rupiah((int) $done->refund_amount) . '.',
                route('deposit.tenant.show', ['case' => $caseId]), 'schedule', 'info', 'deposit.otomatis');
            Notify::user((int) $done->owner_id, 'Deposit disetujui otomatis (lewat batas waktu)',
                'Penghuni tidak merespons hingga batas waktu. Silakan transfer ' . StatusLabel::rupiah((int) $done->refund_amount) . ' dan catat buktinya.',
                route('deposit.audit.show', ['rental' => $done->rental_id]), 'schedule', 'warning', 'deposit.otomatis');
            ActivityLog::record(null, 'deposit.otomatis', "Rincian deposit disetujui otomatis karena melewati batas waktu (kasus #{$caseId})", 'deposit_case', (int) $caseId);
        }

        return ['reminded' => $reminded, 'auto_approved' => $approved];
    }

    /**
     * Sinkronkan temuan draft dengan hasil inspeksi terbaru (mis. setelah koreksi inspeksi).
     * Keputusan item yang kondisinya tidak berubah dipertahankan.
     */
    public function syncFindings(int $caseId): void
    {
        DB::transaction(function () use ($caseId): void {
            [$rental, $case] = $this->lockCase($caseId);
            if ($case->status !== 'draft') {
                $this->fail('Temuan hanya dapat disinkronkan saat audit masih draft.');
            }
            $comparison = app(InspectionComparisonService::class)->compare($rental);
            $inByOrder = $comparison['checkIn']->items->keyBy('sort_order');
            $outByOrder = $comparison['checkOut']->items->keyBy('sort_order');
            $existing = DB::table('deposit_findings')->where('deposit_case_id', $caseId)->get()->keyBy('sort_order');
            $keep = [];
            $time = now();
            foreach ($comparison['rows']->where('result', 'memburuk') as $row) {
                $order = (int) $row['sort_order'];
                $in = $inByOrder->get($order);
                $out = $outByOrder->get($order);
                $keep[] = $order;
                $old = $existing->get($order);
                if ($old !== null && $old->initial_condition === $in->condition && $old->final_condition === $out->condition) {
                    continue;
                }
                if ($old !== null) {
                    DB::table('deposit_findings')->where('id', $old->id)->update([
                        'initial_condition' => $in->condition, 'final_condition' => $out->condition,
                        'decision' => 'pending', 'amount' => 0, 'estimated_replacement_cost' => 0,
                        'missing_verification' => null, 'missing_note' => null, 'reason' => null,
                        'verified_by' => null, 'verified_at' => null, 'updated_at' => $time,
                    ]);
                    continue;
                }
                DB::table('deposit_findings')->insert([
                    'deposit_case_id' => $caseId, 'checkin_item_id' => $in->id, 'checkout_item_id' => $out->id,
                    'sort_order' => $order, 'item_name_snapshot' => $row['item_name'],
                    'initial_condition' => $in->condition, 'final_condition' => $out->condition,
                    'decision' => 'pending', 'amount' => 0, 'reason' => null,
                    'created_at' => $time, 'updated_at' => $time,
                ]);
            }
            DB::table('deposit_findings')->where('deposit_case_id', $caseId)
                ->when($keep !== [], fn ($q) => $q->whereNotIn('sort_order', $keep))->delete();
        }, 3);
    }
}
