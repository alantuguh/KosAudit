<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Berita Acara Serah Terima (BAST) dari inspeksi Check-in final.
 * Halaman siap cetak; penghuni/owner dapat "Simpan sebagai PDF" dari browser.
 */
final class BastController extends Controller
{
    /** Owner: BAST untuk inspeksi milik kontraknya sendiri. */
    public function owner(Request $request, Inspection $inspection): View
    {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);

        $rental = DB::table('rentals')->where('id', $inspection->rental_id)->first();
        abort_unless($rental !== null && (int) $rental->owner_id === (int) $owner->id, 403);
        abort_unless($inspection->type === 'check_in' && $inspection->status === 'completed', 404);

        return view('bast.show', $this->payload((int) $inspection->id) + [
            'backUrl' => route('inspeksi.evidence.show', ['inspection' => $inspection->id]),
        ]);
    }

    /** Penghuni: BAST Check-in kontrak miliknya (kontrak terbaru yang sudah Check-in). */
    public function tenant(Request $request): View
    {
        $tenant = $request->user();
        abort_unless($tenant?->isTenant() ?? false, 403);

        $inspectionId = DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->where('r.tenant_id', $tenant->id)
            ->where('i.type', 'check_in')
            ->where('i.status', 'completed')
            ->orderByDesc('i.completed_at')
            ->value('i.id');

        abort_if($inspectionId === null, 404, 'BAST tersedia setelah inspeksi Check-in selesai.');

        return view('bast.show', $this->payload((int) $inspectionId) + [
            'backUrl' => route('portal.dashboard'),
        ]);
    }

    private function payload(int $inspectionId): array
    {
        $inspection = DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->join('users as t', 't.id', '=', 'r.tenant_id')
            ->join('users as o', 'o.id', '=', 'r.owner_id')
            ->leftJoin('users as ins', 'ins.id', '=', 'i.inspected_by')
            ->where('i.id', $inspectionId)
            ->select('i.id', 'i.notes', 'i.completed_at', 'r.rental_code', 'r.start_date', 'r.end_date',
                'r.deposit_amount', 'k.room_number', 'k.type as room_type', 't.name as tenant_name',
                't.email as tenant_email', 't.phone as tenant_phone', 'o.name as owner_name',
                'ins.name as inspector_name')
            ->first();

        abort_if($inspection === null, 404);

        $items = DB::table('inspection_items as ii')
            ->leftJoin('inspection_photos as p', 'p.inspection_item_id', '=', 'ii.id')
            ->where('ii.inspection_id', $inspectionId)
            ->groupBy('ii.id', 'ii.sort_order', 'ii.item_name_snapshot', 'ii.quantity_snapshot', 'ii.condition', 'ii.notes')
            ->select('ii.id', 'ii.sort_order', 'ii.item_name_snapshot', 'ii.quantity_snapshot', 'ii.condition', 'ii.notes')
            ->selectRaw('COUNT(p.id) AS photo_count')
            ->orderBy('ii.sort_order')
            ->get();

        return compact('inspection', 'items') + [
            'propertyName' => config('kosaudit.property_name'),
            'propertyAddress' => config('kosaudit.property_address'),
            'documentNo' => 'BAST/' . \Carbon\Carbon::parse($inspection->completed_at)->format('Ym') . '/' . str_pad((string) $inspection->id, 4, '0', STR_PAD_LEFT),
        ];
    }
}
