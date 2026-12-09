<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DepositAuditService;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Diskusi/klarifikasi per item temuan deposit antara Owner dan Penghuni.
 */
final class DepositCommentController extends Controller
{
    public function store(Request $request, int $case, DepositAuditService $service): RedirectResponse
    {
        $user = $request->user();
        $audit = $service->viewCase($user, $case);

        $data = $request->validate([
            'sort_order' => ['required', 'integer', 'min:0'],
            'body' => ['required', 'string', 'min:3', 'max:1500'],
        ], [], ['body' => 'pesan']);

        if ($audit->status === 'paid' && $audit->tenant_received_at !== null) {
            throw ValidationException::withMessages(['body' => 'Proses deposit sudah selesai; diskusi ditutup.']);
        }

        $item = $this->itemName($audit, (int) $data['sort_order'], $user->isTenant());
        abort_if($item === null, 404);

        DB::table('deposit_finding_comments')->insert([
            'deposit_case_id' => $audit->id,
            'sort_order' => (int) $data['sort_order'],
            'item_name' => $item,
            'user_id' => $user->id,
            'body' => trim($data['body']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($user->isTenant()) {
            Notify::user((int) $audit->owner_id, "Pertanyaan {$user->name} tentang {$item}",
                mb_strimwidth(trim($data['body']), 0, 140, '…'),
                route('deposit.audit.show', ['rental' => $audit->rental_id]) . '#diskusi-' . $data['sort_order'],
                'chat', 'info', 'deposit.diskusi');
            $back = route('deposit.tenant.show', ['case' => $audit->id]);
        } else {
            Notify::user((int) $audit->tenant_id, "Pengelola membalas diskusi {$item}",
                mb_strimwidth(trim($data['body']), 0, 140, '…'),
                route('deposit.tenant.show', ['case' => $audit->id]) . '#diskusi-' . $data['sort_order'],
                'chat', 'info', 'deposit.diskusi');
            $back = route('deposit.audit.show', ['rental' => $audit->rental_id]);
        }

        return redirect()->to($back . '#diskusi-' . $data['sort_order'])
            ->with('success', 'Pesan diskusi untuk ' . $item . ' terkirim.');
    }

    /** Penghuni hanya boleh berdiskusi atas item yang tercantum di revisi resmi. */
    private function itemName(object $audit, int $sortOrder, bool $tenant): ?string
    {
        if ($tenant) {
            $version = DB::table('deposit_versions')->where('deposit_case_id', $audit->id)
                ->orderByDesc('revision_no')->first();
            if ($version === null) {
                return null;
            }
            $findingIds = collect(json_decode($version->snapshot, true) ?: [])->pluck('finding_id')->all();
            $name = DB::table('deposit_findings')->where('deposit_case_id', $audit->id)
                ->where('sort_order', $sortOrder)->whereIn('id', $findingIds)->value('item_name_snapshot');
            if ($name !== null) {
                return (string) $name;
            }
            $snap = collect(json_decode($version->snapshot, true) ?: []);
            $match = DB::table('deposit_findings')->where('deposit_case_id', $audit->id)->where('sort_order', $sortOrder)->first();

            return $match && $snap->contains('item', $match->item_name_snapshot) ? (string) $match->item_name_snapshot : null;
        }

        $name = DB::table('deposit_findings')->where('deposit_case_id', $audit->id)
            ->where('sort_order', $sortOrder)->value('item_name_snapshot');

        return $name === null ? null : (string) $name;
    }
}
