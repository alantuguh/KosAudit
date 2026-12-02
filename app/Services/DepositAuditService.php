<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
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
            if ($decision === 'pending') {
                $estimatedCost = 0;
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
                if (! in_array($finding->decision, ['waived', 'charged'], true)
                    || $finding->verified_at === null) {
                    $this->fail('Seluruh temuan harus diverifikasi sebelum dikirim.');
                }
                $amount = (int) $finding->amount;
                if ($finding->decision === 'waived' && $amount !== 0) {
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
            $refund = (int) $case->deposit_amount - $total;
            $at = now();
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
                'updated_at' => $at,
            ]);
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
                'status' => 'approved', 'approved_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function dispute(User $tenant, int $caseId, string $reason, ?UploadedFile $photo = null): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($tenant, $caseId, $reason, $photo, &$path): void {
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
                'status' => 'draft', 'approved_at' => null, 'updated_at' => now(),
            ]);
        }, 3);
    }

    /** Only record an external/manual transfer; no money is sent by KosAudit. */
    public function recordTransfer(User $owner, int $caseId, int $amount, string $reference, string $date): void
    {
        DB::transaction(function () use ($owner, $caseId, $amount, $reference, $date): void {
            [, $case] = $this->lockCase($caseId);
            $this->isOwner($owner, $case);
            if ($case->status !== 'approved' || $case->approved_at === null) {
                $this->fail('Pengembalian hanya dapat dicatat sesudah persetujuan Penghuni.');
            }
            if ($amount !== (int) $case->refund_amount) {
                $this->fail('Jumlah transfer wajib sama dengan deposit yang disetujui.', 'amount');
            }
            DB::table('deposit_cases')->where('id', $caseId)->update([
                'status' => 'paid',
                'paid_at' => now(),
                'transferred_on' => $date,
                'paid_amount' => $amount,
                'payment_reference' => $reference,
                'paid_by' => $owner->id,
                'updated_at' => now(),
            ]);
        }, 3);
    }
}
