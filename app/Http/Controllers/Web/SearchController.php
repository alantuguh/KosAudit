<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pencarian global dari kotak search di header.
 * Owner: kamar, penghuni, kontrak, dan kasus deposit miliknya.
 * Penghuni: hanya kontrak & deposit miliknya sendiri.
 */
final class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $groups = [];

        if (mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $groups = $user->isOwner()
                ? $this->ownerResults((int) $user->id, $like)
                : $this->tenantResults((int) $user->id, $like);
        }

        $total = collect($groups)->sum(fn (Collection $items) => $items->count());

        return view('search.index', compact('q', 'groups', 'total'));
    }

    /** @return array<string, Collection<int, array<string, string>>> */
    private function ownerResults(int $ownerId, string $like): array
    {
        $rooms = DB::table('rooms')
            ->whereNull('deleted_at')
            ->where(fn ($w) => $w->where('room_number', 'like', $like)
                ->orWhere('type', 'like', $like)
                ->orWhere('description', 'like', $like))
            ->orderBy('room_number')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'icon' => 'meeting_room',
                'title' => 'Kamar ' . $r->room_number,
                'meta' => \Illuminate\Support\Str::headline((string) $r->type) . ' • Rp ' . number_format((int) $r->monthly_price, 0, ',', '.') . '/bulan',
                'status' => match ($r->status) { 'terisi' => 'Terisi', 'butuh_perbaikan' => 'Perbaikan', default => 'Kosong' },
                'url' => route('kamar.show', $r->room_number),
            ]);

        $tenants = User::tenants()
            ->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->orderBy('name')
            ->limit(10)
            ->get()
            ->map(fn (User $t) => [
                'icon' => 'person',
                'title' => $t->name,
                'meta' => $t->email . ($t->phone ? ' • ' . $t->phone : ''),
                'status' => $t->isActivated() ? 'Aktif' : 'Menunggu Aktivasi',
                'url' => route('penghuni.index', ['search' => $t->name]),
            ]);

        $rentals = DB::table('rentals as r')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.owner_id', $ownerId)
            ->where(fn ($w) => $w->where('r.rental_code', 'like', $like)
                ->orWhere('u.name', 'like', $like)
                ->orWhere('k.room_number', 'like', $like))
            ->select('r.id', 'r.rental_code', 'r.status', 'r.start_date', 'r.end_date', 'u.name', 'k.room_number')
            ->orderByDesc('r.id')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'icon' => 'receipt_long',
                'title' => $r->rental_code,
                'meta' => $r->name . ' • Kamar ' . $r->room_number,
                'status' => \App\Support\StatusLabel::rental($r->status),
                'url' => route('sewa.index', ['search' => $r->rental_code]),
            ]);

        $cases = DB::table('deposit_cases as dc')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('users as u', 'u.id', '=', 'dc.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.owner_id', $ownerId)
            ->where(fn ($w) => $w->where('r.rental_code', 'like', $like)
                ->orWhere('u.name', 'like', $like)
                ->orWhere('k.room_number', 'like', $like)
                ->orWhere('dc.payment_reference', 'like', $like))
            ->select('dc.status', 'dc.refund_amount', 'r.id as rental_id', 'r.rental_code', 'u.name', 'k.room_number')
            ->orderByDesc('dc.updated_at')
            ->limit(10)
            ->get()
            ->map(fn ($c) => [
                'icon' => 'account_balance_wallet',
                'title' => 'Audit Deposit Kamar ' . $c->room_number,
                'meta' => $c->name . ' • ' . $c->rental_code,
                'status' => \App\Support\StatusLabel::deposit($c->status),
                'url' => route('deposit.audit.show', ['rental' => $c->rental_id]),
            ]);

        return array_filter([
            'Kamar' => $rooms,
            'Penghuni' => $tenants,
            'Kontrak Sewa' => $rentals,
            'Audit Deposit' => $cases,
        ], fn (Collection $items) => $items->isNotEmpty());
    }

    /** @return array<string, Collection<int, array<string, string>>> */
    private function tenantResults(int $tenantId, string $like): array
    {
        $rentals = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.tenant_id', $tenantId)
            ->where(fn ($w) => $w->where('r.rental_code', 'like', $like)
                ->orWhere('k.room_number', 'like', $like)
                ->orWhere('k.type', 'like', $like))
            ->select('r.rental_code', 'r.status', 'k.room_number')
            ->orderByDesc('r.id')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'icon' => 'receipt_long',
                'title' => $r->rental_code,
                'meta' => 'Kamar ' . $r->room_number,
                'status' => \App\Support\StatusLabel::rental($r->status),
                'url' => route('portal.dashboard'),
            ]);

        $cases = DB::table('deposit_cases as dc')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.tenant_id', $tenantId)
            ->where('dc.revision_no', '>', 0)
            // Kata kunci "deposit" menampilkan semua rincian deposit milik penghuni.
            ->when(! str_contains(mb_strtolower($like), 'deposit'), fn ($q) => $q
                ->where(fn ($w) => $w->where('r.rental_code', 'like', $like)
                    ->orWhere('k.room_number', 'like', $like)))
            ->select('dc.id', 'dc.status', 'r.rental_code', 'k.room_number')
            ->limit(10)
            ->get()
            ->map(fn ($c) => [
                'icon' => 'account_balance_wallet',
                'title' => 'Rincian Deposit Kamar ' . $c->room_number,
                'meta' => $c->rental_code,
                'status' => \App\Support\StatusLabel::deposit($c->status),
                'url' => route('deposit.tenant.show', ['case' => $c->id]),
            ]);

        $items = DB::table('inspection_items as ii')
            ->join('inspections as i', 'i.id', '=', 'ii.inspection_id')
            ->join('rentals as r', 'r.id', '=', 'i.rental_id')
            ->where('r.tenant_id', $tenantId)
            ->where('i.status', 'completed')
            ->where(fn ($w) => $w->where('ii.item_name_snapshot', 'like', $like)
                ->orWhere('ii.notes', 'like', $like))
            ->select('ii.item_name_snapshot', 'ii.condition', 'i.type')
            ->limit(10)
            ->get()
            ->map(fn ($it) => [
                'icon' => 'inventory_2',
                'title' => $it->item_name_snapshot,
                'meta' => $it->type === 'check_in' ? 'Hasil Check-in' : 'Hasil Check-out',
                'status' => \App\Support\StatusLabel::condition($it->condition),
                'url' => route('mobile.kondisi'),
            ]);

        return array_filter([
            'Kontrak Saya' => $rentals,
            'Deposit' => $cases,
            'Kondisi Barang' => $items,
        ], fn (Collection $items) => $items->isNotEmpty());
    }
}
