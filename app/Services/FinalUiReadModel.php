<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

/**
 * Hanya membaca data sumber. Semua operasi sensitif tetap pada service Tahap 8-11.
 * Tidak memanggil query yang mengubah database.
 */
final class FinalUiReadModel
{
    public function ownerSummary(int $ownerId): array
    {
        $roomsQuery = DB::table('rooms');
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $roomsQuery->where('owner_id', $ownerId);
        }
        $rooms = $roomsQuery
            ->select('status')
            ->selectRaw('COUNT(*) AS jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $statusCounts = [
            'terisi' => (int) ($rooms['terisi'] ?? 0),
            'kosong' => (int) ($rooms['kosong'] ?? 0),
            'perawatan' => (int) ($rooms['butuh_perbaikan'] ?? 0)
                + (int) ($rooms['perawatan'] ?? 0) + (int) ($rooms['perbaikan'] ?? 0),
        ];

        $activities = DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.owner_id', $ownerId)
            ->select('i.id', 'i.rental_id', 'i.type', 'i.status',
                'i.created_at', 'i.completed_at', 'r.rental_code',
                'u.name AS tenant_name', 'k.room_number')
            ->orderByDesc('i.updated_at')
            ->limit(15)
            ->get();

        $disputes = DB::table('deposit_cases as dc')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('users as u', 'u.id', '=', 'dc.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.owner_id', $ownerId)
            ->whereIn('dc.status', ['disputed', 'draft'])
            ->select('dc.id', 'dc.status', 'dc.rental_id', 'u.name AS tenant_name',
                'k.room_number', 'r.rental_code')
            ->orderByDesc('dc.updated_at')
            ->limit(10)
            ->get();

        return [
            'totalRooms' => (int) $rooms->sum(),
            'roomStatuses' => $statusCounts,
            'totalTenants' => User::tenants()->count(),
            'activities' => $activities,
            'attention' => $disputes,
        ];
    }

    public function ownerTenantRentals(int $ownerId, Collection $tenantIds): Collection
    {
        if ($tenantIds->isEmpty()) {
            return collect();
        }

        // Hanya kontrak milik Owner yang login, bukan kontrak lintas Owner.
        $rentals = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.owner_id', $ownerId)
            ->whereIn('r.tenant_id', $tenantIds->all())
            ->select('r.id', 'r.tenant_id', 'r.status', 'r.start_date',
                'r.end_date', 'k.room_number', 'r.rental_code')
            ->orderByDesc('r.id')
            ->get();

        return $rentals->groupBy('tenant_id')->map(function ($contracts) {
            foreach (['active', 'scheduled', 'checkout_done'] as $preferred) {
                $found = $contracts->first(fn ($r) => $r->status === $preferred);
                if ($found) {
                    return $found;
                }
            }
            return $contracts->first();
        });
    }

    /** Status kontrak per tab daftar sewa. */
    public const RENTAL_TABS = [
        'aktif' => ['draft', 'scheduled', 'active', 'checkout_done', 'settling'],
        'riwayat' => ['completed', 'cancelled'],
    ];

    public function ownerRentals(int $ownerId, ?string $search = null, ?string $tab = null)
    {
        $inspectionSummary = DB::table('inspections')
            ->select('rental_id')
            ->selectRaw("MAX(CASE WHEN type='check_in' AND status='completed' THEN id END) as checkin_id")
            ->selectRaw("MAX(CASE WHEN type='check_out' THEN id END) as checkout_id")
            ->selectRaw("MAX(CASE WHEN type='check_out' AND status='completed' THEN id END) as checkout_final_id")
            ->groupBy('rental_id');

        return DB::table('rentals as r')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->leftJoinSub($inspectionSummary, 'ins', fn ($q) => $q->on('ins.rental_id', '=', 'r.id'))
            ->where('r.owner_id', $ownerId)
            ->when(isset(self::RENTAL_TABS[$tab ?? '']), fn ($q) =>
                $q->whereIn('r.status', self::RENTAL_TABS[$tab]))
            ->when($search !== null && $search !== '', fn ($q) =>
                $q->where(fn ($sub) => $sub
                    ->where('r.rental_code', 'like', '%' . $search . '%')
                    ->orWhere('u.name', 'like', '%' . $search . '%')
                    ->orWhere('k.room_number', 'like', '%' . $search . '%')))
            ->select('r.id', 'r.rental_code', 'r.start_date', 'r.end_date',
                'r.status', 'r.deposit_amount', 'u.name AS tenant_name',
                'k.room_number', 'ins.checkin_id', 'ins.checkout_id', 'ins.checkout_final_id')
            ->orderByDesc('r.id')
            ->paginate(15)->withQueryString();
    }

    /**
     * Ambil hanya kontrak milik penghuni yang login. Tidak memuat draft deposit Owner.
     */
    public function tenantSnapshot(int $tenantId): array
    {
        $rental = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.tenant_id', $tenantId)
            ->select('r.id', 'r.rental_code', 'r.status', 'r.start_date', 'r.end_date',
                'r.deposit_amount', 'k.room_number', 'k.type AS room_type')
            ->orderByRaw("CASE r.status WHEN 'active' THEN 0 WHEN 'checkout_done' THEN 1 WHEN 'scheduled' THEN 2 ELSE 3 END")
            ->orderByDesc('r.start_date')
            ->orderByDesc('r.id')
            ->first();

        // Semua kontrak milik penghuni tetap tersedia sebagai riwayat;
        // kartu utama memilih kontrak aktif atau yang paling relevan.
        $allRentals = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.tenant_id', $tenantId)
            ->select('r.rental_code', 'r.status', 'r.start_date', 'r.end_date',
                'k.room_number')
            ->orderByDesc('r.start_date')->orderByDesc('r.id')->limit(100)->get();

        $checkIn = null;
        $checkOut = null;
        $items = collect();
        $photos = collect();
        $deposit = null;

        if ($rental !== null) {
            $inspections = DB::table('inspections')
                ->where('rental_id', $rental->id)
                ->where('status', 'completed')
                ->whereIn('type', ['check_in', 'check_out'])
                ->get()->keyBy('type');
            $checkIn = $inspections->get('check_in');
            $checkOut = $inspections->get('check_out');

            if ($checkIn || $checkOut) {
                $ids = $inspections->pluck('id')->all();
                $items = DB::table('inspection_items')
                    ->whereIn('inspection_id', $ids)
                    ->orderBy('sort_order')->get()
                    ->groupBy('inspection_id');
                $photos = DB::table('inspection_photos as p')
                    ->join('inspection_items as ii', 'ii.id', '=', 'p.inspection_item_id')
                    ->whereIn('ii.inspection_id', $ids)
                    ->select('p.id', 'p.mime_type', 'p.inspection_item_id',
                        'ii.inspection_id', 'ii.item_name_snapshot')
                    ->orderBy('p.id')->limit(60)->get();
            }

            // Hanya kasus yang sudah diterbitkan sedikitnya satu kali.
            $deposit = DB::table('deposit_cases as dc')
                ->join('deposit_versions as dv', function ($join) {
                    $join->on('dv.deposit_case_id', '=', 'dc.id')
                        ->on('dv.revision_no', '=', 'dc.revision_no');
                })
                ->where('dc.rental_id', $rental->id)
                ->where('dc.tenant_id', $tenantId)
                ->where('dc.revision_no', '>', 0)
                ->select('dc.id', 'dc.status', 'dc.revision_no',
                    'dv.deposit_amount', 'dv.deduction_total', 'dv.refund_amount')
                ->first();
        }

        return compact('rental', 'allRentals', 'checkIn', 'checkOut', 'items', 'photos', 'deposit');
    }
}
