<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Menampilkan foto inspeksi final secara privat.
 *
 * Ketentuan:
 * - Hanya penghuni pemilik kontrak.
 * - Inspeksi harus berstatus completed.
 * - Foto berasal dari disk local.
 * - Path wajib berada di dalam root disk.
 * - Respons tidak boleh menggunakan public cache.
 */
final class FinalTenantInspectionPhotoController extends Controller
{
    public function show(
        Request $request,
        int $photo
    ): BinaryFileResponse {
        // 1. Pastikan pengguna adalah penghuni.
        $tenant = $request->user();

        abort_unless(
            $tenant?->isTenant() ?? false,
            403
        );

        // 2. Cari foto milik kontrak penghuni.
        $record = DB::table('inspection_photos as p')
            ->join(
                'inspection_items as ii',
                'ii.id',
                '=',
                'p.inspection_item_id'
            )
            ->join(
                'inspections as i',
                'i.id',
                '=',
                'ii.inspection_id'
            )
            ->join(
                'rentals as r',
                'r.id',
                '=',
                'i.rental_id'
            )
            ->where('p.id', $photo)
            ->where('r.tenant_id', $tenant->id)
            ->where('i.status', 'completed')
            ->select(
                'p.path',
                'p.disk',
                'p.mime_type'
            )
            ->first();

        // 3. Tolak foto yang tidak berhak diakses.
        abort_if($record === null, 404);

        // 4. Hanya disk privat local.
        abort_unless(
            $record->disk === 'local',
            404
        );

        $path = (string) $record->path;

        // 5. Validasi path.
        abort_if(
            $path === ''
            || str_contains($path, '..')
            || str_contains($path, "\0")
            || str_starts_with($path, '/')
            || str_starts_with($path, '\\'),
            404
        );

        // 6. Validasi jenis gambar.
        $allowedMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
        ];

        abort_unless(
            in_array(
                $record->mime_type,
                $allowedMimeTypes,
                true
            ),
            404
        );

        // 7. Pastikan file tersedia.
        $disk = Storage::disk('local');

        abort_unless(
            $disk->exists($path),
            404
        );

        // 8. Ubah path disk menjadi path filesystem.
        $diskRoot = realpath($disk->path(''));
        $filePath = realpath($disk->path($path));

        abort_unless(
            $diskRoot !== false
            && $filePath !== false
            && is_file($filePath),
            404
        );

        // Cegah akses file di luar root disk,
        // termasuk melalui symbolic link.
        $rootPrefix = rtrim(
            $diskRoot,
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR;

        abort_unless(
            str_starts_with($filePath, $rootPrefix),
            404
        );

        // 9. Buat respons foto.
        $response = response()->file(
            $filePath,
            [
                'Content-Type' => (string) $record->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]
        );

        // 10. Larang penyimpanan oleh shared cache.
        $response->setPrivate();

        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        $response->headers->set(
            'Pragma',
            'no-cache'
        );

        $response->headers->set(
            'Expires',
            '0'
        );

        return $response;
    }
}
