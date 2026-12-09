<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppSettings;
use App\Services\DepositAuditService;
use App\Support\DepositDeadlines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class DepositTenantController extends Controller
{
    /**
     * Menampilkan daftar deposit milik penghuni.
     *
     * Hanya deposit yang sudah pernah dikirim
     * Owner yang ditampilkan.
     */
    public function index(Request $request): View
    {
        $tenant = $request->user();

        abort_unless($tenant?->isTenant() ?? false, 403);

        DepositDeadlines::sweepIfDue();

        $cases = DB::table('deposit_cases as dc')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->where('dc.tenant_id', $tenant->id)
            ->where('dc.revision_no', '>', 0)
            ->select(
                'dc.*',
                'r.rental_code'
            )
            ->orderByDesc('dc.id')
            ->paginate(15);

        return view('deposit.tenant.index', [
            'cases' => $cases,
        ]);
    }

    /**
     * Menampilkan rincian deposit.
     *
     * Data keputusan, estimasi biaya, potongan,
     * alasan, dan foto berasal dari snapshot
     * revisi resmi yang dikirim Owner.
     *
     * Snapshot historis tidak diubah.
     */
    public function show(
        Request $request,
        int $case,
        DepositAuditService $service
    ): View {
        $tenant = $request->user();

        // Hanya akun penghuni yang boleh mengakses.
        abort_unless($tenant?->isTenant() ?? false, 403);

        DepositDeadlines::sweepIfDue();

        // Service tetap bertanggung jawab memverifikasi
        // kepemilikan kasus deposit.
        $audit = $service->viewCase($tenant, $case);

        // Ambil kontrak yang terkait dengan audit.
        $rental = DB::table('rentals')
            ->where('id', $audit->rental_id)
            ->first();

        abort_if($rental === null, 404);

        // Ambil revisi resmi terakhir.
        $version = DB::table('deposit_versions')
            ->where('deposit_case_id', $audit->id)
            ->orderByDesc('revision_no')
            ->first();

        abort_if($version === null, 404);

        // Snapshot sudah memuat estimated_replacement_cost
        // untuk revisi yang dibuat setelah fitur estimasi
        // diterapkan pada DepositAuditService.
        //
        // Tidak perlu melakukan mapping ulang karena
        // Blade membaca langsung nilai dari array ini.
        $items = json_decode(
            $version->snapshot,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // Ambil keberatan terakhir jika tersedia.
        $dispute = DB::table('deposit_disputes')
            ->where('deposit_case_id', $audit->id)
            ->orderByDesc('revision_no')
            ->first();

        // Foto keberatan disimpan secara privat.
        $disputePhoto = $dispute
            ? DB::table('deposit_dispute_photos')
                ->where('dispute_id', $dispute->id)
                ->first()
            : null;

        // Riwayat seluruh revisi resmi + seluruh keberatan untuk transparansi.
        $versions = DB::table('deposit_versions')->where('deposit_case_id', $audit->id)
            ->orderBy('revision_no')->get();
        $disputes = DB::table('deposit_disputes')->where('deposit_case_id', $audit->id)
            ->orderBy('revision_no')->get();
        $comments = DB::table('deposit_finding_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.deposit_case_id', $audit->id)->orderBy('c.id')
            ->get(['c.*', 'u.name as author', 'u.role as author_role'])->groupBy('sort_order');
        $settings = app(AppSettings::class);
        $findingOrders = DB::table('deposit_findings')->where('deposit_case_id', $audit->id)
            ->get(['id', 'sort_order', 'item_name_snapshot']);

        return view('deposit.tenant.show', [
            'findingOrders' => $findingOrders,
            'versions' => $versions,
            'disputes' => $disputes,
            'comments' => $comments,
            'settings' => $settings,
            'audit' => $audit,
            'rental' => $rental,
            'version' => $version,
            'items' => $items,
            'dispute' => $dispute,
            'disputePhoto' => $disputePhoto,
        ]);
    }

    /**
     * Penghuni menyetujui nominal pengembalian.
     *
     * Persetujuan hanya diproses oleh service
     * sesuai status audit dan aturan bisnis.
     */
    public function approve(
        Request $request,
        int $case,
        DepositAuditService $service
    ): RedirectResponse {
        $tenant = $request->user();

        abort_unless($tenant?->isTenant() ?? false, 403);

        $request->validate([
            'confirm' => ['accepted'],
        ]);

        $service->approve($tenant, $case);

        return redirect()
            ->route('deposit.tenant.show', [
                'case' => $case,
            ])
            ->with(
                'success',
                'Persetujuan nominal deposit berhasil direkam.'
            );
    }

    /**
     * Penghuni mengajukan keberatan terhadap
     * keputusan deposit dari Owner.
     *
     * Foto bersifat opsional.
     */
    public function dispute(
        Request $request,
        int $case,
        DepositAuditService $service
    ): RedirectResponse {
        $tenant = $request->user();

        abort_unless($tenant?->isTenant() ?? false, 403);

        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:10',
                'max:3000',
            ],
            'photo' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:3072',
                'dimensions:max_width=6000,max_height=6000',
            ],
            'finding_ids' => ['nullable', 'array', 'max:100'],
            'finding_ids.*' => ['integer'],
        ]);

        $service->dispute(
            $tenant,
            $case,
            $data['reason'],
            $request->file('photo'),
            array_map('intval', $data['finding_ids'] ?? [])
        );

        return redirect()
            ->route('deposit.tenant.show', [
                'case' => $case,
            ])
            ->with(
                'success',
                'Keberatan diterima dan menunggu tanggapan Owner.'
            );
    }

    /** Penghuni mengonfirmasi dana deposit sudah diterima. */
    public function received(Request $request, int $case, DepositAuditService $service): RedirectResponse
    {
        abort_unless($request->user()?->isTenant() ?? false, 403);
        $service->confirmReceived($request->user(), $case);

        return redirect()->route('deposit.tenant.show', ['case' => $case])
            ->with('success', 'Terima kasih. Penerimaan dana deposit telah dikonfirmasi.');
    }

    /** Penghuni melaporkan dana belum diterima. */
    public function notReceived(Request $request, int $case, DepositAuditService $service): RedirectResponse
    {
        abort_unless($request->user()?->isTenant() ?? false, 403);
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:1000']]);
        $service->reportNotReceived($request->user(), $case, $data['note']);

        return redirect()->route('deposit.tenant.show', ['case' => $case])
            ->with('success', 'Laporan dikirim ke pengelola untuk dicek ulang.');
    }
}
