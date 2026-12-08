<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pusat bantuan: panduan alur, pedoman hak penghuni, dan kontak pengelola. */
final class HelpController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $manager = null;

        if ($user->isTenant()) {
            // Pengelola = Owner dari kontrak terbaru penghuni.
            $manager = DB::table('rentals as r')
                ->join('users as o', 'o.id', '=', 'r.owner_id')
                ->where('r.tenant_id', $user->id)
                ->orderByDesc('r.id')
                ->select('o.name', 'o.phone', 'o.email')
                ->first();
        }

        return view('help.index', [
            'manager' => $manager,
            'slaHours' => (int) config('kosaudit.deposit_sla_hours', 24),
            'propertyName' => config('kosaudit.property_name'),
        ]);
    }
}
