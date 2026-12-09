<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\Owner\MasterItemController as ApiMasterItemController;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterItem\MasterItemRequest;
use App\Models\MasterItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Kelola daftar barang inventaris (master item) yang diperiksa saat inspeksi.
 * Aturan bisnis memakai controller API master item yang sudah ada.
 */
final class MasterItemManageController extends Controller
{
    public function index(): View
    {
        $items = MasterItem::query()->withCount('rooms')->orderBy('name')->get();
        $inspected = DB::table('inspection_items')->whereNotNull('master_item_id')
            ->select('master_item_id', DB::raw('COUNT(*) as total'))
            ->groupBy('master_item_id')->pluck('total', 'master_item_id');

        return view('barang.index', compact('items', 'inspected'));
    }

    public function store(MasterItemRequest $request, ApiMasterItemController $api): RedirectResponse
    {
        $api->store($request);

        return redirect()->route('barang.index')
            ->with('success', 'Barang "' . $request->validated('name') . '" berhasil ditambahkan.');
    }

    public function update(MasterItemRequest $request, MasterItem $masterItem, ApiMasterItemController $api): RedirectResponse
    {
        $api->update($request, $masterItem);

        return redirect()->route('barang.index')
            ->with('success', 'Barang "' . $request->validated('name') . '" berhasil diperbarui.');
    }

    public function destroy(MasterItem $masterItem, ApiMasterItemController $api): RedirectResponse
    {
        $name = $masterItem->name;
        $api->destroy($masterItem);

        return redirect()->route('barang.index')
            ->with('success', 'Barang "' . $name . '" diarsipkan. Riwayat inspeksi yang memakai barang ini tetap tersimpan.');
    }
}
