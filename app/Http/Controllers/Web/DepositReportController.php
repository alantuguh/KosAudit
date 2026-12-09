<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppSettings;
use App\Services\DepositAuditService;
use App\Support\StatusLabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan rekap deposit per periode (berdasarkan tanggal Check-out),
 * ekspor CSV, serta versi cetak/PDF untuk laporan dan audit per kasus.
 */
final class DepositReportController extends Controller
{
    /** @return array{0:CarbonImmutable,1:CarbonImmutable,2:string,3:string} */
    private function period(Request $request): array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $from = (string) $request->query('dari', $now->startOfYear()->format('Y-m'));
        $to = (string) $request->query('sampai', $now->format('Y-m'));
        $valid = fn (string $v): bool => (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
        if (! $valid($from)) {
            $from = $now->startOfYear()->format('Y-m');
        }
        if (! $valid($to)) {
            $to = $now->format('Y-m');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $from . '-01 00:00:00', 'Asia/Jakarta');
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $to . '-01 00:00:00', 'Asia/Jakarta')->endOfMonth();

        return [$start, $end, $from, $to];
    }

    private function rows(int $ownerId, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
            ->where('r.owner_id', $ownerId)
            ->whereNotNull('r.actual_checkout_at')
            ->whereBetween('r.actual_checkout_at', [$start->utc(), $end->utc()])
            ->orderBy('r.actual_checkout_at')
            ->get([
                'r.id', 'r.rental_code', 'r.deposit_amount', 'r.actual_checkout_at', 'k.room_number', 'u.name as tenant_name',
                'dc.id as case_id', 'dc.status as case_status', 'dc.revision_no', 'dc.deduction_total', 'dc.refund_amount',
                'dc.paid_amount', 'dc.transferred_on', 'dc.approval_source', 'dc.tenant_received_at', 'dc.payment_reference',
            ])
            ->map(function (object $row): object {
                $row->month = CarbonImmutable::parse($row->actual_checkout_at)->setTimezone('Asia/Jakarta')->format('Y-m');
                $row->status_label = $row->case_id === null || (int) $row->revision_no === 0
                    ? 'Belum Diterbitkan'
                    : StatusLabel::deposit((string) $row->case_status);
                if ($row->case_status === 'approved' && $row->approval_source === 'timeout') {
                    $row->status_label = 'Disetujui Otomatis • Menunggu Transfer';
                }
                $row->deduction = (int) ($row->deduction_total ?? 0);
                $row->refund = (int) ($row->refund_amount ?? $row->deposit_amount);

                return $row;
            });
    }

    /** @return array<string, int> */
    private function totals(Collection $rows): array
    {
        return [
            'kasus' => $rows->count(),
            'deposit' => (int) $rows->sum('deposit_amount'),
            'potongan' => (int) $rows->sum('deduction'),
            'kembali' => (int) $rows->sum('refund'),
            'dibayar' => (int) $rows->where('case_status', 'paid')->sum('paid_amount'),
            'menunggu' => $rows->whereIn('case_status', ['awaiting_tenant'])->count(),
            'sengketa' => $rows->where('case_status', 'disputed')->count(),
            'selesai' => $rows->where('case_status', 'paid')->count(),
        ];
    }

    public function index(Request $request): View
    {
        [$start, $end, $from, $to] = $this->period($request);
        $rows = $this->rows((int) $request->user()->id, $start, $end);
        $totals = $this->totals($rows);
        $months = $rows->groupBy('month')->map(fn (Collection $g, string $m) => (object) [
            'label' => CarbonImmutable::createFromFormat('Y-m-d', $m . '-01')->locale('id')->translatedFormat('F Y'),
            'kasus' => $g->count(), 'deposit' => (int) $g->sum('deposit_amount'),
            'potongan' => (int) $g->sum('deduction'), 'kembali' => (int) $g->sum('refund'),
        ])->values();

        return view('laporan.deposit', compact('rows', 'totals', 'months', 'from', 'to', 'start', 'end'));
    }

    public function print(Request $request): View
    {
        [$start, $end, $from, $to] = $this->period($request);
        $rows = $this->rows((int) $request->user()->id, $start, $end);
        $totals = $this->totals($rows);
        $owner = $request->user();

        return view('laporan.deposit-print', compact('rows', 'totals', 'from', 'to', 'start', 'end', 'owner'));
    }

    public function csv(Request $request): StreamedResponse
    {
        [$start, $end, $from, $to] = $this->period($request);
        $rows = $this->rows((int) $request->user()->id, $start, $end);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode Kontrak', 'Kamar', 'Penghuni', 'Tanggal Check-out', 'Deposit', 'Potongan', 'Dikembalikan', 'Status', 'Tanggal Transfer', 'Referensi'], ';');
            // Cegah formula injection di Excel: teks yang diawali = + - @ diberi tanda kutip.
            $safe = static fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
            foreach ($rows as $r) {
                fputcsv($out, array_map($safe, [
                    $r->rental_code, $r->room_number, $r->tenant_name,
                    CarbonImmutable::parse($r->actual_checkout_at)->setTimezone('Asia/Jakarta')->format('Y-m-d'),
                    (int) $r->deposit_amount, $r->deduction, $r->refund, $r->status_label,
                    $r->transferred_on ?? '', $r->payment_reference ?? '',
                ]), ';');
            }
            fclose($out);
        }, "laporan-deposit-{$from}-sd-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Laporan audit deposit per kasus siap cetak/simpan PDF (Owner & Penghuni pemilik). */
    public function audit(Request $request, int $case, DepositAuditService $service, AppSettings $settings): View
    {
        $user = $request->user();
        $audit = $service->viewCase($user, $case);
        $rental = DB::table('rentals as r')->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->join('users as t', 't.id', '=', 'r.tenant_id')->join('users as o', 'o.id', '=', 'r.owner_id')
            ->where('r.id', $audit->rental_id)
            ->first(['r.*', 'k.room_number', 'k.type as room_type', 't.name as tenant_name', 't.email as tenant_email',
                't.bank_name', 't.bank_account_number', 't.bank_account_holder', 'o.name as owner_name']);
        abort_if($rental === null, 404);

        $versions = DB::table('deposit_versions')->where('deposit_case_id', $audit->id)->orderBy('revision_no')->get();
        abort_if($versions->isEmpty(), 404, 'Rincian deposit belum pernah diterbitkan.');
        $latest = $versions->last();
        $items = collect(json_decode($latest->snapshot, true) ?: []);
        $disputes = DB::table('deposit_disputes')->where('deposit_case_id', $audit->id)->orderBy('revision_no')->get();

        return view('laporan.audit-print', compact('audit', 'rental', 'versions', 'latest', 'items', 'disputes', 'settings'));
    }
}
