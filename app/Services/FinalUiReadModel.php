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

    /**
     * Data dashboard Owner bergaya klasik: ringkasan kamar, aktivitas inspeksi
     * lengkap dengan status audit deposit, keberatan penghuni, dan statistik foto.
     */
    public function ownerDashboard(int $ownerId): array
    {
        $summary = $this->ownerSummary($ownerId);
        $now = \Carbon\CarbonImmutable::now('Asia/Jakarta');

        $activities = DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
            ->where('r.owner_id', $ownerId)
            ->select('i.id', 'i.rental_id', 'i.type', 'i.status', 'i.created_at', 'i.completed_at',
                'r.rental_code', 'u.name AS tenant_name', 'u.phone AS tenant_phone',
                'k.room_number', 'k.type AS room_type',
                'dc.status AS deposit_status', 'dc.refund_amount', 'dc.paid_amount')
            ->orderByDesc('i.updated_at')
            ->limit(30)
            ->get()
            ->map(fn ($a) => $this->activityRow($a));

        $disputes = DB::table('deposit_disputes as dd')
            ->join('deposit_cases as dc', function ($join) {
                $join->on('dc.id', '=', 'dd.deposit_case_id');
            })
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('users as u', 'u.id', '=', 'dc.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.owner_id', $ownerId)
            ->where(fn ($q) => $q->where('dd.status', 'open')
                ->orWhere(fn ($s) => $s->where('dd.status', 'addressed')->where('dc.status', 'draft')))
            ->select('dd.id', 'dd.reason', 'dd.status', 'dd.created_at', 'dd.revision_no',
                'dc.rental_id', 'u.name AS tenant_name', 'k.room_number')
            ->orderByRaw("CASE dd.status WHEN 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('dd.created_at')
            ->limit(5)
            ->get();

        $photoCount = (int) DB::table('inspection_photos as p')
            ->join('inspection_items as ii', 'ii.id', '=', 'p.inspection_item_id')
            ->join('inspections as i', 'i.id', '=', 'ii.inspection_id')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->where('r.owner_id', $ownerId)
            ->count();

        $readyComparisons = (int) DB::table('rentals as r')
            ->where('r.owner_id', $ownerId)
            ->whereExists(fn ($q) => $q->from('inspections')->whereColumn('rental_id', 'r.id')
                ->where('type', 'check_in')->where('status', 'completed'))
            ->whereExists(fn ($q) => $q->from('inspections')->whereColumn('rental_id', 'r.id')
                ->where('type', 'check_out')->where('status', 'completed'))
            ->count();

        $monthInspections = (int) DB::table('inspections as i')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->where('r.owner_id', $ownerId)
            ->where('i.status', 'completed')
            ->whereBetween('i.completed_at', [
                $now->startOfMonth()->setTimezone(config('app.timezone')),
                $now->endOfMonth()->setTimezone(config('app.timezone')),
            ])
            ->count();

        return $summary + [
            'rows' => $activities,
            'disputes' => $disputes,
            'openDisputes' => $disputes->where('status', 'open')->count(),
            'photoCount' => $photoCount,
            'readyComparisons' => $readyComparisons,
            'monthLabel' => $now->locale('id')->translatedFormat('F Y'),
            'monthInspections' => $monthInspections,
        ];
    }

    /** Ubah satu baris inspeksi menjadi baris tabel "Aktivitas Terbaru". */
    private function activityRow(object $a): array
    {
        $checkout = $a->type === 'check_out';
        $deposit = $a->deposit_status;

        if (! $checkout) {
            $status = $a->status === 'completed' ? 'Selesai Inspeksi' : 'Draf';
            $action = ['Lihat Bukti', route('inspeksi.evidence.show', ['inspection' => $a->id]), 'secondary'];
        } elseif ($a->status !== 'completed') {
            $status = 'Draft Check-out';
            $action = ['Lanjutkan Draft', route('inspeksi.checkout.create', ['rental' => $a->rental_id]), 'primary'];
        } else {
            $audit = route('deposit.audit.show', ['rental' => $a->rental_id]);
            [$status, $action] = match ($deposit) {
                null => ['Siap Audit Deposit', ['Periksa Hasil', $audit, 'primary']],
                'draft' => ['Menunggu Verifikasi Deposit', ['Periksa Hasil', $audit, 'primary']],
                'awaiting_tenant' => ['Menunggu Persetujuan', ['Lihat Detail', $audit, 'secondary']],
                'disputed' => ['Ada Keberatan', ['Review Keberatan', $audit, 'danger']],
                'approved' => ['Disetujui • Menunggu Transfer', ['Catat Transfer', $audit, 'primary']],
                'paid' => ['Deposit Dikembalikan (' . \App\Support\StatusLabel::rupiah($a->paid_amount ?? $a->refund_amount) . ')', ['Kuitansi', $audit, 'secondary']],
                default => [\App\Support\StatusLabel::deposit($deposit), ['Lihat Detail', $audit, 'secondary']],
            };
        }

        $needsAction = ($checkout && $a->status !== 'completed')
            || ($checkout && $a->status === 'completed' && in_array($deposit, [null, 'draft', 'disputed', 'approved'], true));

        return [
            'id' => $a->id,
            'nama' => $a->tenant_name,
            'hp' => $a->tenant_phone,
            'kamar' => $a->room_number,
            'tipe' => \App\Support\StatusLabel::roomType($a->room_type),
            'jenis' => $checkout ? 'Check-out' : 'Check-in',
            'tanggal' => \Carbon\Carbon::parse($a->completed_at ?? $a->created_at)
                ->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y'),
            'status' => $status,
            'aksi' => $action[0],
            'url' => $action[1],
            'variant' => $action[2],
            'keberatan' => $deposit === 'disputed',
            'tone' => $deposit === 'disputed' ? 'danger' : ($needsAction ? 'warning' : ($checkout ? 'neutral' : 'brand')),
            'tags' => trim(($checkout ? 'checkout ' : '') . ($needsAction ? 'action' : '')),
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
     * Semua kontrak milik Owner (maks. 500) untuk tabel klasik ber-paging di browser,
     * lengkap dengan status inspeksi dan status kasus deposit.
     */
    public function ownerRentalList(int $ownerId, ?string $search = null, ?string $tab = null): Collection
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
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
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
                'k.room_number', 'k.type AS room_type', 'ins.checkin_id', 'ins.checkout_id', 'ins.checkout_final_id',
                'dc.status AS deposit_status', 'dc.refund_amount', 'dc.paid_amount')
            ->orderByDesc('r.id')
            ->limit(500)
            ->get();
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
                'r.deposit_amount', 'r.owner_id', 'r.actual_checkin_at', 'r.actual_checkout_at',
                'r.policy_snapshot', 'r.policy_accepted_at',
                'k.room_number', 'k.type AS room_type')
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
                ->select('dc.id', 'dc.status', 'dc.revision_no', 'dc.paid_amount', 'dc.transferred_on',
                    'dc.response_due_at', 'dc.approval_source', 'dc.tenant_received_at', 'dc.transfer_proof_path',
                    'dv.deposit_amount', 'dv.deduction_total', 'dv.refund_amount', 'dv.snapshot')
                ->first();

            // Rincian potongan dari revisi resmi terakhir (bukan draft Owner).
            if ($deposit !== null) {
                $depositItems = collect(json_decode((string) $deposit->snapshot, true) ?: []);
                unset($deposit->snapshot);
            }

            $manager = DB::table('users')->where('id', $rental->owner_id)
                ->select('name', 'phone', 'email')->first();
        }

        $depositItems ??= collect();
        $manager ??= null;

        return compact('rental', 'allRentals', 'checkIn', 'checkOut', 'items', 'photos', 'deposit', 'depositItems', 'manager');
    }
}
