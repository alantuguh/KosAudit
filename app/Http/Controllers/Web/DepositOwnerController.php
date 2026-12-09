<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use App\Services\AppSettings;
use App\Services\DepositAuditService;
use App\Support\DepositDeadlines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class DepositOwnerController extends Controller
{
    /**
     * Menampilkan daftar kontrak yang siap
     * menjalani proses audit deposit.
     */
    public function index(Request $request): View
    {
        $owner = $request->user();

        abort_unless(
            $owner?->isOwner() ?? false,
            403
        );

        DepositDeadlines::sweepIfDue();

        $rentals = DB::table('rentals as r')
            ->join(
                'rooms as room',
                'room.id',
                '=',
                'r.room_id'
            )
            ->join(
                'users as tenant',
                'tenant.id',
                '=',
                'r.tenant_id'
            )
            ->join('inspections as ci', function ($q): void {
                $q->on('ci.rental_id', '=', 'r.id')
                    ->where('ci.type', 'check_in')
                    ->where('ci.status', 'completed');
            })
            ->join('inspections as co', function ($q): void {
                $q->on('co.rental_id', '=', 'r.id')
                    ->where('co.type', 'check_out')
                    ->where('co.status', 'completed');
            })
            ->leftJoin(
                'deposit_cases as dc',
                'dc.rental_id',
                '=',
                'r.id'
            )
            ->where('r.owner_id', $owner->id)
            ->where('r.status', 'checkout_done')
            ->select(
                'r.id',
                'r.rental_code',
                'r.deposit_amount',
                'tenant.name as tenant_name',
                'room.room_number',
                'dc.id as case_id',
                'dc.status as case_status',
                'dc.revision_no',
                'dc.refund_amount',
                'dc.deduction_total',
                'dc.paid_amount',
                'dc.response_due_at',
                'dc.approval_source',
                'dc.tenant_received_at',
                'r.actual_checkout_at'
            )
            ->orderByDesc('r.id')
            ->limit(500)
            ->get();

        return view('deposit.owner.index', compact('rentals'));
    }

    /**
     * Menampilkan rincian audit untuk kontrak
     * milik Owner yang sedang login.
     */
    public function show(
        Request $request,
        Rental $rental
    ): View {
        $owner = $request->user();

        abort_unless(
            $owner?->isOwner() ?? false,
            403
        );

        abort_unless(
            (int) $rental->owner_id === (int) $owner->id,
            403
        );

        DepositDeadlines::sweepIfDue();

        $case = DB::table('deposit_cases')
            ->where('rental_id', $rental->id)
            ->first();

        $tenant = DB::table('users')
            ->where('id', $rental->tenant_id)
            ->first();

        $room = DB::table('rooms')
            ->where('id', $rental->room_id)
            ->first();

        $findings = $case
            ? DB::table('deposit_findings')
                ->where('deposit_case_id', $case->id)
                ->orderBy('sort_order')
                ->get()
            : collect();

        $versions = $case
            ? DB::table('deposit_versions')
                ->where('deposit_case_id', $case->id)
                ->orderByDesc('revision_no')
                ->get()
            : collect();

        $dispute = $case
            ? DB::table('deposit_disputes')
                ->where('deposit_case_id', $case->id)
                ->orderByDesc('id')
                ->first()
            : null;

        $disputePhoto = $dispute
            ? DB::table('deposit_dispute_photos')
                ->where('dispute_id', $dispute->id)
                ->first()
            : null;

        // Catatan & foto inspeksi per temuan (awal dan akhir) untuk tampilan potongan.
        $itemIds = $findings->flatMap(fn ($f) => [$f->checkin_item_id, $f->checkout_item_id])->unique()->values();
        $itemNotes = $itemIds->isEmpty() ? collect() : DB::table('inspection_items')
            ->whereIn('id', $itemIds)->pluck('notes', 'id');
        $itemPhotos = $itemIds->isEmpty() ? collect() : DB::table('inspection_photos')
            ->whereIn('inspection_item_id', $itemIds)->orderBy('id')
            ->get(['id', 'inspection_item_id'])->groupBy('inspection_item_id');
        $tenantUser = \App\Models\User::find($rental->tenant_id);
        $disputes = $case
            ? DB::table('deposit_disputes')->where('deposit_case_id', $case->id)->orderBy('revision_no')->get()
            : collect();
        $comments = $case
            ? DB::table('deposit_finding_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
                ->where('c.deposit_case_id', $case->id)->orderBy('c.id')
                ->get(['c.*', 'u.name as author', 'u.role as author_role'])->groupBy('sort_order')
            : collect();
        $corrections = DB::table('inspection_corrections as ic')
            ->join('inspections as i', 'i.id', '=', 'ic.inspection_id')
            ->join('users as u', 'u.id', '=', 'ic.corrected_by')
            ->where('i.rental_id', $rental->id)->orderByDesc('ic.id')
            ->get(['ic.*', 'i.type as inspection_type', 'u.name as author']);
        $settings = app(AppSettings::class);

        return view('deposit.owner.show', compact(
            'itemNotes',
            'itemPhotos',
            'tenantUser',
            'rental',
            'case',
            'tenant',
            'room',
            'findings',
            'versions',
            'dispute',
            'disputePhoto',
            'disputes',
            'comments',
            'corrections',
            'settings'
        ));
    }

    /**
     * Memulai audit deposit manual.
     *
     * Perhitungan dan pemeriksaan kepemilikan
     * ditangani oleh DepositAuditService.
     */
    public function start(
        Request $request,
        Rental $rental,
        DepositAuditService $service
    ): RedirectResponse {
        $caseId = $service->start(
            $request->user(),
            (int) $rental->id
        );

        return redirect()
            ->route('deposit.audit.show', [
                'rental' => $rental->id,
            ])
            ->with(
                'success',
                'Audit deposit #' . $caseId .
                ' berhasil disiapkan tanpa potongan otomatis.'
            );
    }

    /**
     * Menyimpan keputusan satu temuan kondisi.
     *
     * REVISI:
     * - Menerima estimated_replacement_cost.
     * - Estimasi terpisah dari amount.
     * - Validasi batas potongan tetap pada service.
     * - Kompatibel dengan request lama tanpa estimasi.
     */
    public function finding(
        Request $request,
        int $case,
        int $finding,
        DepositAuditService $service
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => [
                'required',
                'in:pending,waived,charged,wear',
            ],

            'missing_verification' => [
                'nullable',
                'in:confirmed,found',
            ],

            'missing_note' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'estimated_replacement_cost' => [
                'sometimes',
                'nullable',
                'integer',
                'min:0',
            ],

            'amount' => [
                'nullable',
                'integer',
                'min:0',
            ],

            'reason' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        // Semua nilai tervalidasi, termasuk estimasi,
        // diteruskan ke service.
        //
        // Service bertanggung jawab memastikan:
        // - Potongan tidak melebihi estimasi.
        // - Keputusan sesuai status audit.
        // - Nominal deposit tetap konsisten.
        $service->decide(
            $request->user(),
            $case,
            $finding,
            $data
        );

        $rentalId = (int) DB::table('deposit_cases')
            ->where('id', $case)
            ->value('rental_id');

        return redirect()
            ->route('deposit.audit.show', [
                'rental' => $rentalId,
            ])
            ->with(
                'success',
                'Keputusan temuan tersimpan pada draft.'
            );
    }

    /**
     * Mengirim rincian deposit kepada Penghuni.
     *
     * Snapshot revisi disimpan melalui service,
     * termasuk nilai estimasi dan nominal potongan.
     */
    public function publish(
        Request $request,
        int $case,
        DepositAuditService $service
    ): RedirectResponse {
        $service->publish(
            $request->user(),
            $case
        );

        $rentalId = (int) DB::table('deposit_cases')
            ->where('id', $case)
            ->value('rental_id');

        return redirect()
            ->route('deposit.audit.show', [
                'rental' => $rentalId,
            ])
            ->with(
                'success',
                'Rincian deposit berhasil dikirim ke portal Penghuni.'
            );
    }

    /**
     * Menanggapi keberatan Penghuni dan
     * membuka kembali audit untuk revisi.
     *
     * Versi lama tidak ditimpa.
     */
    public function respond(
        Request $request,
        int $case,
        DepositAuditService $service
    ): RedirectResponse {
        $data = $request->validate([
            'response' => [
                'required',
                'string',
                'min:10',
                'max:3000',
            ],
        ]);

        $service->reopen(
            $request->user(),
            $case,
            $data['response']
        );

        $rentalId = (int) DB::table('deposit_cases')
            ->where('id', $case)
            ->value('rental_id');

        return redirect()
            ->route('deposit.audit.show', [
                'rental' => $rentalId,
            ])
            ->with(
                'success',
                'Keberatan ditanggapi; audit dibuka kembali ' .
                'untuk revisi. Versi lama tetap tersimpan.'
            );
    }

    /**
     * Mencatat pengembalian deposit eksternal.
     *
     * KosAudit hanya menyimpan catatan transfer.
     * Sistem tidak memindahkan uang secara otomatis.
     */
    public function transfer(
        Request $request,
        int $case,
        DepositAuditService $service
    ): RedirectResponse {
        $refund = DB::table('deposit_cases')->where('id', $case)->value('refund_amount');
        $zero = $refund !== null && (int) $refund === 0;

        $data = $request->validate([
            'amount' => [
                'required',
                'integer',
                'min:0',
            ],

            // Deposit Rp0 diselesaikan tanpa transfer sehingga referensi & bukti tidak wajib.
            'reference' => $zero
                ? ['nullable', 'string', 'max:120']
                : ['required', 'string', 'min:6', 'max:120'],

            'proof' => $zero
                ? ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096']
                : ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],

            'transferred_on' => [
                'required',
                'date_format:Y-m-d',
                // "Hari ini" mengikuti tanggal operasional WIB, bukan UTC server.
                'before_or_equal:' . now('Asia/Jakarta')->toDateString(),
            ],
        ]);

        $service->recordTransfer(
            $request->user(),
            $case,
            (int) $data['amount'],
            (string) ($data['reference'] ?? ''),
            $data['transferred_on'],
            $request->file('proof')
        );

        $rentalId = (int) DB::table('deposit_cases')
            ->where('id', $case)
            ->value('rental_id');

        return redirect()
            ->route('deposit.audit.show', [
                'rental' => $rentalId,
            ])
            ->with(
                'success',
                $zero
                    ? 'Proses deposit diselesaikan tanpa transfer karena sisa deposit Rp0.'
                    : 'Pengembalian eksternal dan bukti transfer dicatat. ' .
                      'KosAudit tidak melakukan transfer uang otomatis.'
            );
    }

    /** Memperpanjang batas waktu respons Penghuni. */
    public function extend(Request $request, int $case, DepositAuditService $service): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:14']]);
        $service->extendDeadline($request->user(), $case, (int) $data['days']);
        $rentalId = (int) DB::table('deposit_cases')->where('id', $case)->value('rental_id');

        return redirect()->route('deposit.audit.show', ['rental' => $rentalId])
            ->with('success', 'Batas waktu respons Penghuni diperpanjang ' . $data['days'] . ' hari.');
    }
}
