<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterItem\MasterItemRequest;
use App\Http\Resources\MasterItemResource;
use App\Models\MasterItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MasterItemController extends Controller
{
    use ResolvesPerPage;

    /**
     * GET /api/owner/master-items
     *
     * Menampilkan daftar item kondisi.
     * Mendukung pencarian dan pagination.
     */
    public function index(
        Request $request
    ): AnonymousResourceCollection {
        $query = MasterItem::query()
            ->withCount('rooms')
            ->when(
                $request->filled('search'),
                fn ($q) => $q->where(
                    'name',
                    'like',
                    '%' . $request->input('search') . '%'
                )
            )
            ->orderBy('name');

        $items = $request->boolean('all')
            ? $query->get()
            : $query->paginate(
                $this->perPage($request)
            )->withQueryString();

        return MasterItemResource::collection($items);
    }

    /**
     * POST /api/owner/master-items
     */
    public function store(
        MasterItemRequest $request
    ): JsonResponse {
        $item = MasterItem::create(
            $request->validated()
        );

        return (new MasterItemResource($item))
            ->additional([
                'message' =>
                    'Item kondisi berhasil ditambahkan.',
            ])
            ->response()
            ->setStatusCode(
                JsonResponse::HTTP_CREATED
            );
    }

    /**
     * GET /api/owner/master-items/{master_item}
     */
    public function show(
        MasterItem $masterItem
    ): MasterItemResource {
        return new MasterItemResource(
            $masterItem->loadCount('rooms')
        );
    }

    /**
     * PUT/PATCH /api/owner/master-items/{master_item}
     *
     * Mengubah data master item.
     * Tidak melakukan perubahan langsung
     * terhadap data inspeksi final.
     */
    public function update(
        MasterItemRequest $request,
        MasterItem $masterItem
    ): MasterItemResource {
        $masterItem->update(
            $request->validated()
        );

        return (new MasterItemResource(
            $masterItem->refresh()->loadCount('rooms')
        ))->additional([
            'message' =>
                'Item kondisi berhasil diperbarui.',
        ]);
    }

    /**
     * DELETE /api/owner/master-items/{master_item}
     *
     * Kebijakan:
     * - Item terhubung dengan kamar tidak
     *   boleh diarsipkan.
     * - Item tanpa hubungan kamar dapat
     *   diarsipkan menggunakan SoftDeletes.
     * - Tidak menggunakan forceDelete().
     */

/**
 * DELETE /api/owner/master-items/{master_item}
 *
 * Mengarsipkan Master Item menggunakan SoftDeletes.
 *
 * Item yang diarsipkan:
 * - Tetap tersimpan di database.
 * - Tidak muncul pada daftar master item aktif.
 * - Tidak muncul pada relasi masterItems kamar normal.
 * - Tidak menghapus pivot secara langsung.
 *
 * Bukti inspeksi final harus tetap menggunakan
 * snapshot historis yang tersimpan.
 */
public function destroy(
    MasterItem $masterItem
): JsonResponse {
    DB::transaction(function () use ($masterItem): void {

        // Kunci data sebelum pengarsipan.
        $lockedItem = MasterItem::query()
            ->lockForUpdate()
            ->findOrFail($masterItem->getKey());

        // Soft Delete.
        // Model MasterItem menggunakan SoftDeletes.
        $lockedItem->delete();

        // Jangan melakukan detach() pada relasi kamar.
        // Jangan menghapus inspection_items.
        // Jangan menggunakan forceDelete().

    }, attempts: 3);

    return response()->json([
        'message' => 'Item kondisi berhasil diarsipkan.',
    ], 200);
}
}
