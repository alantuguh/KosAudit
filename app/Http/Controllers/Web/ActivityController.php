<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Riwayat aktivitas: setiap perubahan penting oleh Owner, Penghuni, dan sistem. */
final class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $ownerId = (int) $request->user()->id;
        $tenantIds = DB::table('rentals')->where('owner_id', $ownerId)->pluck('tenant_id')->unique()->all();

        // Hanya aktivitas yang berkaitan dengan Owner ini (bukan milik Owner lain).
        $logs = DB::table('activity_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('rentals as r', function ($join): void {
                $join->on('r.id', '=', 'a.subject_id')->where('a.subject_type', '=', 'rental');
            })
            ->leftJoin('deposit_cases as dc', function ($join): void {
                $join->on('dc.id', '=', 'a.subject_id')->where('a.subject_type', '=', 'deposit_case');
            })
            ->where(function ($q) use ($ownerId, $tenantIds): void {
                $q->where('a.user_id', $ownerId)
                    ->orWhere('r.owner_id', $ownerId)
                    ->orWhere('dc.owner_id', $ownerId)
                    ->orWhere(fn ($t) => $t->where('a.actor_role', 'tenant')->whereIn('a.user_id', $tenantIds ?: [0]));
            })
            ->select('a.*', 'u.name as user_name')
            ->orderByDesc('a.id')
            ->limit(500)
            ->get();

        return view('aktivitas.index', compact('logs'));
    }
}
