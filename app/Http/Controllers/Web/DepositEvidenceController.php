<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DepositAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DepositEvidenceController extends Controller
{
    private function streamFile(string $path, string $mime): StreamedResponse
    {
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);
        abort_unless(! str_contains($path, '..') && ! str_contains($path, chr(92)), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);
        return response()->stream(function () use ($path): void {
            $stream = Storage::disk('local')->readStream($path);
            if (! is_resource($stream)) {
                return;
            }
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function inspectionPhoto(Request $request, int $case, int $photo, DepositAuditService $service): StreamedResponse
    {
        $audit = $service->viewCase($request->user(), $case);
        $row = DB::table('inspection_photos as p')
            ->join('inspection_items as i', 'i.id', '=', 'p.inspection_item_id')
            ->where('p.id', $photo)->select('p.*', 'i.inspection_id')->first();
        abort_if($row === null || $row->disk !== 'local', 404);
        $isBefore = (int) $row->inspection_id === (int) $audit->checkin_id;
        $isAfter = (int) $row->inspection_id === (int) $audit->checkout_id;
        abort_unless($isBefore || $isAfter, 404);

        // Only IDs published in the last immutable revision are available to tenants.
        $latest = DB::table('deposit_versions')->where('deposit_case_id', $case)
            ->orderByDesc('revision_no')->first();
        if ($request->user()->isTenant()) {
            abort_if($latest === null, 404);
            $allowed = collect(json_decode($latest->snapshot, true, 512, JSON_THROW_ON_ERROR))
                ->flatMap(fn (array $item): array => array_merge(
                    $item['before_photo_ids'] ?? [], $item['after_photo_ids'] ?? []
                ))->map(fn ($id) => (int) $id)->all();
            abort_unless(in_array($photo, $allowed, true), 404);
        } else {
            $itemIds = DB::table('deposit_findings')->where('deposit_case_id', $case)
                ->get(['checkin_item_id', 'checkout_item_id']);
            abort_unless($itemIds->contains(fn ($f): bool =>
                (int) $f->checkin_item_id === (int) $row->inspection_item_id
                || (int) $f->checkout_item_id === (int) $row->inspection_item_id), 404);
        }
        $prefix = $isBefore
            ? "inspection-evidence/{$audit->checkin_id}/{$row->inspection_item_id}/"
            : "checkout-evidence/{$audit->checkout_id}/{$row->inspection_item_id}/";
        abort_unless(str_starts_with((string) $row->path, $prefix), 404);
        return $this->streamFile($row->path, $row->mime_type);
    }

    public function disputePhoto(Request $request, int $case, int $photo, DepositAuditService $service): StreamedResponse
    {
        $service->viewCase($request->user(), $case);
        $row = DB::table('deposit_dispute_photos as p')
            ->join('deposit_disputes as d', 'd.id', '=', 'p.dispute_id')
            ->where('p.id', $photo)->where('d.deposit_case_id', $case)
            ->select('p.*')->first();
        abort_if($row === null || $row->disk !== 'local', 404);
        abort_unless(str_starts_with((string) $row->path, "deposit-disputes/{$row->dispute_id}/"), 404);
        return $this->streamFile($row->path, $row->mime_type);
    }

    /** Bukti transfer pengembalian (foto/PDF) untuk Owner dan Penghuni pemilik kasus. */
    public function transferProof(Request $request, int $case, DepositAuditService $service): StreamedResponse
    {
        $audit = $service->viewCase($request->user(), $case);
        $path = (string) ($audit->transfer_proof_path ?? '');
        $mime = (string) ($audit->transfer_proof_mime ?? '');
        abort_if($path === '' || str_contains($path, '..') || str_contains($path, chr(92)), 404);
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'], true), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->stream(function () use ($path): void {
            $stream = Storage::disk('local')->readStream($path);
            if (! is_resource($stream)) {
                return;
            }
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="bukti-transfer-' . $case . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
