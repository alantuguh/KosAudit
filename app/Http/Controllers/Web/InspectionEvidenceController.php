<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inspection\StoreInspectionEvidenceRequest;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionPhoto;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Bukti tambahan untuk Check-in yang sudah final.
 * Tidak mengubah snapshot kondisi, waktu final, status kontrak, atau status kamar.
 */
final class InspectionEvidenceController extends Controller
{
    private const MAX_PHOTOS_PER_ITEM = 5;

    public function show(Request $request, Inspection $inspection): View
    {
        $this->assertOwnerAccess($request, $inspection);
        $this->assertCompletedCheckIn($inspection);

        $inspection->load(['items.photos']);
        $rental = $inspection->rental;

        return view('inspeksi.bukti-check-in', [
            'inspection' => $inspection,
            'rental' => $rental,
            'tenant' => User::findOrFail($rental->tenant_id),
            'room' => Room::findOrFail($rental->room_id),
            'maxPhotosPerItem' => self::MAX_PHOTOS_PER_ITEM,
        ]);
    }

    public function upload(
        StoreInspectionEvidenceRequest $request,
        Inspection $inspection,
        InspectionItem $item
    ): RedirectResponse {
        $this->assertOwnerAccess($request, $inspection);
        $this->assertCompletedCheckIn($inspection);
        abort_unless((int) $item->inspection_id === (int) $inspection->id, 404);

        $file = $request->file('photo');
        $mime = $file->getMimeType();
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        // Pemeriksaan ulang agar ekstensi tersimpan tidak berasal dari input pengguna.
        if ($extension === null) {
            throw ValidationException::withMessages([
                'photo' => 'Format berkas tidak didukung.',
            ]);
        }

        $directory = 'inspection-evidence/' . $inspection->id . '/' . $item->id;
        $filename = Str::uuid()->toString() . '.' . $extension;
        $path = $file->storeAs($directory, $filename, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'photo' => 'Foto gagal disimpan. Periksa konfigurasi Storage.',
            ]);
        }

        try {
            DB::transaction(function () use ($request, $inspection, $item, $file, $mime, $path): void {
                // Kunci item agar dua upload bersamaan tidak melampaui batas foto.
                $lockedItem = InspectionItem::query()
                    ->whereKey($item->id)
                    ->where('inspection_id', $inspection->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedItem->photos()->count() >= self::MAX_PHOTOS_PER_ITEM) {
                    throw ValidationException::withMessages([
                        'photo' => 'Maksimal ' . self::MAX_PHOTOS_PER_ITEM . ' foto untuk satu item.',
                    ]);
                }

                $lockedItem->photos()->create([
                    'uploaded_by' => $request->user()->id,
                    'disk' => 'local',
                    'path' => $path,
                    // Nama asli tidak disimpan untuk meminimalkan data sensitif.
                    'original_name' => null,
                    'mime_type' => $mime,
                    'file_size' => (int) $file->getSize(),
                ]);
            }, 3);
        } catch (Throwable $error) {
            // Mencegah file yatim saat transaksi MySQL gagal/validasi ditolak.
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return redirect()
            ->route('inspeksi.evidence.show', ['inspection' => $inspection->id])
            ->with('evidence_success', 'Foto bukti untuk ' . $item->item_name_snapshot . ' berhasil ditambahkan.');
    }

    public function image(
        Request $request,
        Inspection $inspection,
        InspectionPhoto $photo
    ): StreamedResponse {
        $this->assertOwnerAccess($request, $inspection);
        $this->assertCompletedCheckIn($inspection);

        // Jangan izinkan pemanggil memakai photo ID milik inspeksi lainnya.
        $item = $photo->item;
        abort_unless($item && (int) $item->inspection_id === (int) $inspection->id, 404);
        abort_unless($photo->disk === 'local', 404);

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        abort_unless(in_array($photo->mime_type, $allowedMimes, true), 404);

        $prefix = 'inspection-evidence/' . $inspection->id . '/' . $item->id . '/';
        $path = $photo->getRawOriginal('path');
        abort_unless(is_string($path) && str_starts_with($path, $prefix), 404);
        abort_unless(! str_contains($path, '..') && ! str_contains($path, '\\'), 404);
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

    private function assertOwnerAccess(Request $request, Inspection $inspection): void
    {
        abort_unless($request->user()?->isOwner() ?? false, 403);

        // Pemilik kontrak lain tidak boleh melihat atau mengunggah foto.
        $ownerId = $inspection->rental()->value('owner_id');
        abort_unless($ownerId !== null && (int) $ownerId === (int) $request->user()->id, 403);
    }

    private function assertCompletedCheckIn(Inspection $inspection): void
    {
        abort_unless(
            $inspection->type === 'check_in' && $inspection->status === 'completed',
            404
        );
    }
}
