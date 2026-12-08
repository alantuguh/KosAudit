<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\InspectionComparisonService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Read-only; route wajib berada pada grup auth + role:owner. */
final class InspectionComparisonController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);

        // Tidak mengasumsikan relasi Eloquent tambahan pada model Rental.
        $rentals = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('inspections as ci', function ($join): void {
                $join->on('ci.rental_id', '=', 'r.id')
                    ->where('ci.type', '=', 'check_in')
                    ->where('ci.status', '=', 'completed');
            })
            ->leftJoin('inspections as co', function ($join): void {
                $join->on('co.rental_id', '=', 'r.id')
                    ->where('co.type', '=', 'check_out');
            })
            ->where('r.owner_id', $owner->id)
            ->select([
                'r.id', 'r.rental_code', 'r.end_date',
                'k.room_number', 'u.name as tenant_name',
                'ci.id as checkin_id',
                'co.id as checkout_id',
                'co.status as checkout_status',
            ])
            ->addSelect(['dc.status as deposit_status', 'dc.deduction_total'])
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
            ->orderByDesc('r.id')
            ->limit(500)
            ->get();

        return view('inspeksi.komparasi.index', compact('rentals'));
    }

    public function show(
        Request $request,
        Rental $rental,
        InspectionComparisonService $comparisonService
    ): View {
        $owner = $request->user();
        abort_unless($owner?->isOwner() ?? false, 403);
        abort_unless((int) $rental->owner_id === (int) $owner->id, 403);

        $comparison = $comparisonService->compare($rental);

        // Biaya per temuan (bila audit deposit sudah dimulai) untuk "Estimasi Beban".
        $case = \Illuminate\Support\Facades\DB::table('deposit_cases')
            ->where('rental_id', $rental->id)->where('owner_id', $owner->id)->first();
        $findings = $case
            ? \Illuminate\Support\Facades\DB::table('deposit_findings')
                ->where('deposit_case_id', $case->id)->get()->keyBy('sort_order')
            : collect();

        return view('inspeksi.komparasi.show', [
            'case' => $case,
            'findings' => $findings,
            'rental' => $rental,
            'room' => Room::findOrFail($rental->room_id),
            'tenant' => User::findOrFail($rental->tenant_id),
            'checkIn' => $comparison['checkIn'],
            'checkOut' => $comparison['checkOut'],
            'rows' => $comparison['rows'],
            'totals' => $comparison['totals'],
        ]);
    }
}
