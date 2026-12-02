<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inspection\UploadCheckOutPhotoRequest;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Services\CheckOutDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CheckOutEvidenceController extends Controller
{
    private const MAX_PER_ITEM = 5;

    public function upload(
        UploadCheckOutPhotoRequest $request,
        Rental $rental,
        InspectionItem $item
    ): RedirectResponse {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);
        abort_unless((int) $rental->owner_id === (int) $owner->id, 403);

        $draft = Inspection::query()->where('rental_id', $rental->id)
            ->where('type', 'check_out')->firstOrFail();
        abort_unless((int) $item->inspection_id === (int) $draft->id, 404);

        $file = $request->file('photo');
        $mime = $file->getMimeType();
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if ($extension === null) {
            throw ValidationException::withMessages(['photo' => 'Format foto tidak didukung.']);
        }

        $folder = 'checkout-evidence/' . $draft->id . '/' . $item->id;
        $path = $file->storeAs($folder, Str::uuid() . '.' . $extension, 'local');
        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['photo' => 'Foto gagal ditulis ke Storage.']);
        }

        try {
            DB::transaction(function () use ($owner, $rental, $draft, $item, $path, $file, $mime): void {
                // Lock rental lebih dulu, untuk serialisasi dengan finalisasi.
                $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
                app(CheckOutDraftService::class)->assertEligible($owner, $lockedRental);
                app(CheckOutDraftService::class)->assertCheckoutDate($lockedRental);

                $lockedDraft = Inspection::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();
                if ($lockedDraft->status !== 'draft') {
                    throw ValidationException::withMessages(['photo' => 'Check-out sudah final. Foto tidak dapat ditambahkan.']);
                }
                $lockedItem = InspectionItem::query()->whereKey($item->id)
                    ->where('inspection_id', $lockedDraft->id)->lockForUpdate()->firstOrFail();
                if ($lockedItem->photos()->count() >= self::MAX_PER_ITEM) {
                    throw ValidationException::withMessages(['photo' => 'Maksimal 5 foto per item.']);
                }
                $lockedItem->photos()->create([
                    'uploaded_by' => $owner->id,
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => null,
                    'mime_type' => $mime,
                    'file_size' => (int) $file->getSize(),
                ]);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()->route('inspeksi.checkout.create', ['rental' => $rental->id])
            ->with('success', 'Foto ' . $item->item_name_snapshot . ' berhasil diunggah ke draft.');
    }

    public function image(
        Request $request,
        Rental $rental,
        InspectionPhoto $photo
    ): StreamedResponse {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);
        abort_unless((int) $rental->owner_id === (int) $owner->id, 403);

        $inspection = Inspection::query()->where('rental_id', $rental->id)
            ->where('type', 'check_out')->firstOrFail();
        $item = $photo->item;
        abort_unless($item !== null && (int) $item->inspection_id === (int) $inspection->id, 404);
        abort_unless($photo->disk === 'local', 404);
        abort_unless(in_array($photo->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        $prefix = 'checkout-evidence/' . $inspection->id . '/' . $item->id . '/';
        $path = $photo->getRawOriginal('path');
        abort_unless(is_string($path) && str_starts_with($path, $prefix)
            && ! str_contains($path, '..') && ! str_contains($path, '\\'), 404);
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
            'Content-Type' => $photo->mime_type,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
