<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data ringan untuk header & sidebar (notifikasi, SLA deposit, ringkasan properti).
 * Hanya membaca. Hasil disimpan per-request agar tidak dihitung berulang.
 */
final class ShellData
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function propertyName(): string
    {
        return (string) config('kosaudit.property_name', 'Kost Putri Griya Asri');
    }

    public function slaHours(): int
    {
        return max(1, (int) config('kosaudit.deposit_sla_hours', 24));
    }

    /** Jumlah notifikasi belum dibaca (badge sidebar). */
    public function unreadCount(User $user): int
    {
        try {
            return $this->memo['unread.' . $user->id] ??= (int) $user->unreadNotifications()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    public function totalRooms(): int
    {
        return $this->memo['rooms'] ??= (int) DB::table('rooms')->whereNull('deleted_at')->count();
    }

    /**
     * Notifikasi yang bisa ditindaklanjuti, terbaru di atas.
     *
     * @return Collection<int, array{icon:string,tone:string,title:string,body:string,url:string,at:?string}>
     */
    public function notifications(User $user): Collection
    {
        $key = 'notif.' . $user->id;

        return $this->memo[$key] ??= $user->isOwner()
            ? $this->ownerNotifications((int) $user->id)
            : $this->tenantNotifications($user);
    }

    /**
     * Ringkasan SLA deposit untuk kartu "Audit Terlindungi" di sidebar.
     *
     * @return array{overdue:int,caption:string,tone:string}
     */
    public function sla(User $user): array
    {
        $hours = $this->slaHours();

        if (! $user->isOwner()) {
            return ['overdue' => 0, 'caption' => "SLA Deposit {$hours} Jam", 'tone' => 'brand'];
        }

        $overdue = $this->memo['sla.' . $user->id] ??= $this->overdueDepositSteps((int) $user->id);

        return $overdue > 0
            ? ['overdue' => $overdue, 'caption' => "Lewat SLA: {$overdue} kasus", 'tone' => 'warning']
            : ['overdue' => 0, 'caption' => "SLA Deposit {$hours} Jam", 'tone' => 'brand'];
    }

    /** Jumlah langkah deposit milik Owner yang melewati batas SLA. */
    public function overdueDepositSteps(int $ownerId): int
    {
        $limit = now()->subHours($this->slaHours());

        // Check-out final tetapi rincian deposit belum pernah diterbitkan.
        $unpublished = DB::table('rentals as r')
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
            ->where('r.owner_id', $ownerId)
            ->where('r.status', 'checkout_done')
            ->where('r.actual_checkout_at', '<', $limit)
            ->where(fn ($q) => $q->whereNull('dc.id')->orWhere('dc.revision_no', 0))
            ->count();

        // Keberatan penghuni belum ditanggapi.
        $disputes = DB::table('deposit_disputes as dd')
            ->join('deposit_cases as dc', 'dc.id', '=', 'dd.deposit_case_id')
            ->where('dc.owner_id', $ownerId)
            ->where('dd.status', 'open')
            ->where('dd.created_at', '<', $limit)
            ->count();

        // Sudah disetujui penghuni tetapi transfer belum dicatat.
        $unpaid = DB::table('deposit_cases')
            ->where('owner_id', $ownerId)
            ->where('status', 'approved')
            ->where('approved_at', '<', $limit)
            ->count();

        return $unpublished + $disputes + $unpaid;
    }

    private function ownerNotifications(int $ownerId): Collection
    {
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $items = collect();

        $cases = DB::table('deposit_cases as dc')
            ->join('users as u', 'u.id', '=', 'dc.tenant_id')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.owner_id', $ownerId)
            ->where(fn ($q) => $q->whereIn('dc.status', ['disputed', 'draft', 'approved'])
                ->orWhere(fn ($p) => $p->where('dc.status', 'paid')->whereNull('dc.tenant_received_at')->whereNotNull('dc.tenant_receipt_issue')))
            ->select('dc.status', 'dc.rental_id', 'dc.updated_at', 'dc.refund_amount', 'dc.approval_source', 'dc.tenant_receipt_issue', 'u.name', 'k.room_number')
            ->orderByDesc('dc.updated_at')
            ->limit(20)
            ->get();

        foreach ($cases as $c) {
            $url = route('deposit.audit.show', ['rental' => $c->rental_id]);
            $items->push(match ($c->status) {
                'disputed' => ['icon' => 'report_problem', 'tone' => 'danger',
                    'title' => "Keberatan dari {$c->name}",
                    'body' => "Kamar {$c->room_number} menunggu tanggapan Anda.", 'url' => $url, 'at' => $c->updated_at],
                'approved' => ['icon' => 'payments', 'tone' => 'success',
                    'title' => $c->approval_source === 'timeout'
                        ? "Deposit Kamar {$c->room_number} disetujui otomatis • Menunggu transfer"
                        : "{$c->name} menyetujui rincian • Menunggu transfer",
                    'body' => 'Transfer ' . $this->rupiah((int) $c->refund_amount) . ' lalu catat beserta bukti transfernya.', 'url' => $url, 'at' => $c->updated_at],
                'paid' => ['icon' => 'error', 'tone' => 'danger',
                    'title' => "{$c->name}: dana deposit belum diterima",
                    'body' => "Kamar {$c->room_number} • cek ulang transfer Anda.", 'url' => $url, 'at' => $c->updated_at],
                default => ['icon' => 'edit_note', 'tone' => 'warning',
                    'title' => "Audit deposit Kamar {$c->room_number} masih draft",
                    'body' => "Verifikasi temuan lalu kirim rincian ke {$c->name}.", 'url' => $url, 'at' => $c->updated_at],
            });
        }

        $rentals = DB::table('rentals as r')
            ->join('users as u', 'u.id', '=', 'r.tenant_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->leftJoin('deposit_cases as dc', 'dc.rental_id', '=', 'r.id')
            ->where('r.owner_id', $ownerId)
            ->where(fn ($q) => $q
                ->where(fn ($s) => $s->where('r.status', 'scheduled')->where('r.start_date', '<=', $today))
                ->orWhere(fn ($s) => $s->where('r.status', 'active')->whereNotNull('r.end_date')->where('r.end_date', '<=', $today))
                ->orWhere(fn ($s) => $s->where('r.status', 'checkout_done')->whereNull('dc.id')))
            ->select('r.id', 'r.status', 'r.start_date', 'r.end_date', 'r.updated_at', 'u.name', 'k.room_number')
            ->orderByDesc('r.updated_at')
            ->limit(20)
            ->get();

        foreach ($rentals as $r) {
            $items->push(match ($r->status) {
                'scheduled' => ['icon' => 'login', 'tone' => 'info',
                    'title' => "Check-in Kamar {$r->room_number} siap dilakukan",
                    'body' => "Kontrak {$r->name} sudah memasuki tanggal mulai.",
                    'url' => route('inspeksi.checkin.create', ['rental' => $r->id]), 'at' => $r->updated_at],
                'active' => ['icon' => 'logout', 'tone' => 'warning',
                    'title' => "Jadwal check-out Kamar {$r->room_number}",
                    'body' => "Masa sewa {$r->name} telah berakhir.",
                    'url' => route('inspeksi.checkout.create', ['rental' => $r->id]), 'at' => $r->updated_at],
                default => ['icon' => 'account_balance_wallet', 'tone' => 'brand',
                    'title' => "Kamar {$r->room_number} siap diaudit deposit",
                    'body' => "Check-out {$r->name} sudah final.",
                    'url' => route('deposit.audit.show', ['rental' => $r->id]), 'at' => $r->updated_at],
            });
        }

        $pending = User::tenants()->notActivated()->count();
        if ($pending > 0) {
            $items->push(['icon' => 'mark_email_unread', 'tone' => 'neutral',
                'title' => "{$pending} penghuni belum aktivasi akun",
                'body' => 'Kirim ulang undangan dari halaman Penghuni bila perlu.',
                'url' => route('penghuni.index'), 'at' => null]);
        }

        return $items->sortByDesc(fn ($i) => (string) $i['at'])->values();
    }

    private function tenantNotifications(User $tenant): Collection
    {
        $items = collect();

        $cases = DB::table('deposit_cases as dc')
            ->join('rentals as r', 'r.id', '=', 'dc.rental_id')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('dc.tenant_id', $tenant->id)
            ->where('dc.revision_no', '>', 0)
            ->whereIn('dc.status', ['awaiting_tenant', 'paid', 'disputed', 'approved'])
            ->select('dc.id', 'dc.status', 'dc.refund_amount', 'dc.paid_amount', 'dc.updated_at', 'dc.approval_source', 'dc.tenant_received_at', 'k.room_number')
            ->orderByDesc('dc.updated_at')
            ->limit(10)
            ->get();

        foreach ($cases as $c) {
            $url = route('deposit.tenant.show', ['case' => $c->id]);
            $items->push(match ($c->status) {
                'awaiting_tenant' => ['icon' => 'fact_check', 'tone' => 'warning',
                    'title' => 'Rincian deposit menunggu persetujuan Anda',
                    'body' => 'Nominal kembali ' . $this->rupiah((int) $c->refund_amount) . " untuk Kamar {$c->room_number}.", 'url' => $url, 'at' => $c->updated_at],
                'paid' => $c->tenant_received_at
                    ? ['icon' => 'task_alt', 'tone' => 'success',
                        'title' => 'Proses deposit selesai',
                        'body' => $this->rupiah((int) ($c->paid_amount ?? $c->refund_amount)) . ' sudah Anda konfirmasi diterima.', 'url' => $url, 'at' => $c->updated_at]
                    : ['icon' => 'payments', 'tone' => 'warning',
                        'title' => 'Deposit ditransfer • Konfirmasi penerimaan',
                        'body' => $this->rupiah((int) ($c->paid_amount ?? $c->refund_amount)) . ' sudah ditransfer. Cek bukti transfer lalu konfirmasi.', 'url' => $url, 'at' => $c->updated_at],
                'approved' => ['icon' => 'schedule', 'tone' => 'info',
                    'title' => $c->approval_source === 'timeout' ? 'Disetujui otomatis • Menunggu transfer' : 'Disetujui • Menunggu transfer',
                    'body' => 'Dana belum ditransfer. Pengelola akan mentransfer dan mengunggah bukti.', 'url' => $url, 'at' => $c->updated_at],
                default => ['icon' => 'forum', 'tone' => 'neutral',
                    'title' => 'Keberatan Anda sedang ditinjau',
                    'body' => "Pengelola akan menanggapi keberatan Kamar {$c->room_number}.", 'url' => $url, 'at' => $c->updated_at],
            });
        }

        $scheduled = DB::table('rentals as r')
            ->join('rooms as k', 'k.id', '=', 'r.room_id')
            ->where('r.tenant_id', $tenant->id)
            ->where('r.status', 'scheduled')
            ->select('r.start_date', 'r.updated_at', 'k.room_number')
            ->orderBy('r.start_date')
            ->limit(3)
            ->get();

        foreach ($scheduled as $r) {
            $items->push(['icon' => 'event', 'tone' => 'info',
                'title' => "Kontrak Kamar {$r->room_number} terjadwal",
                'body' => 'Mulai ' . CarbonImmutable::parse($r->start_date)->locale('id')->translatedFormat('d F Y') . '.',
                'url' => route('portal.dashboard'), 'at' => $r->updated_at]);
        }

        $policyPending = DB::table('rentals')->where('tenant_id', $tenant->id)
            ->whereIn('status', ['draft', 'scheduled', 'active'])->whereNull('policy_accepted_at')->exists();
        if ($policyPending) {
            $items->push(['icon' => 'gavel', 'tone' => 'warning',
                'title' => 'Setujui kebijakan deposit & kerusakan',
                'body' => 'Kebijakan kontrak perlu Anda setujui sebelum masa sewa.',
                'url' => route('portal.dashboard') . '#kebijakan', 'at' => null]);
        }

        if ($tenant->maskedBankAccount() === null && DB::table('rentals')->where('tenant_id', $tenant->id)->exists()) {
            $items->push(['icon' => 'account_balance', 'tone' => 'warning',
                'title' => 'Lengkapi rekening pengembalian deposit',
                'body' => 'Rekening dipakai pengelola saat mentransfer deposit Anda.',
                'url' => route('deposit.tenant.index') . '#rekening', 'at' => null]);
        }

        return $items->sortByDesc(fn ($i) => (string) $i['at'])->values();
    }

    private function rupiah(int $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
