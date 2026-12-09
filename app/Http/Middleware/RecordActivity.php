<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mencatat setiap perubahan penting yang berhasil (POST/PUT/PATCH/DELETE)
 * ke tabel activity_logs, sehingga riwayat aktivitas lengkap tanpa
 * harus menambahkan pencatatan di setiap controller.
 */
final class RecordActivity
{
    /** Nama route => [aksi, deskripsi]. */
    private const ACTIONS = [
        'login.post' => ['auth.login', 'Masuk ke aplikasi'],
        'logout' => ['auth.logout', 'Keluar dari aplikasi'],
        'kamar.store' => ['kamar.tambah', 'Menambahkan data kamar'],
        'kamar.update' => ['kamar.ubah', 'Mengubah data kamar'],
        'kamar.destroy' => ['kamar.hapus', 'Menghapus (mengarsipkan) kamar'],
        'barang.store' => ['barang.tambah', 'Menambahkan barang inventaris'],
        'barang.update' => ['barang.ubah', 'Mengubah barang inventaris'],
        'barang.destroy' => ['barang.arsip', 'Mengarsipkan barang inventaris'],
        'penghuni.store' => ['penghuni.undang', 'Mengundang penghuni baru'],
        'penghuni.invitation.resend' => ['penghuni.undangan_ulang', 'Mengirim ulang undangan aktivasi'],
        'penghuni.bank.update' => ['penghuni.rekening', 'Memperbarui rekening pengembalian penghuni'],
        'penghuni.update' => ['penghuni.ubah', 'Mengubah data penghuni'],
        'penghuni.destroy' => ['penghuni.arsip', 'Mengarsipkan akun penghuni'],
        'sewa.store' => ['sewa.buat', 'Membuat kontrak sewa'],
        'sewa.update' => ['sewa.ubah', 'Mengubah kontrak sewa'],
        'sewa.cancel' => ['sewa.batal', 'Membatalkan kontrak sewa'],
        'inspeksi.checkin.store' => ['inspeksi.checkin', 'Menyimpan inspeksi Check-in'],
        'inspeksi.evidence.upload' => ['inspeksi.foto', 'Mengunggah foto bukti Check-in'],
        'inspeksi.checkout.start' => ['inspeksi.checkout_mulai', 'Memulai draft Check-out'],
        'inspeksi.checkout.draft' => ['inspeksi.checkout_draft', 'Menyimpan draft Check-out'],
        'inspeksi.checkout.store' => ['inspeksi.checkout', 'Memfinalkan inspeksi Check-out'],
        'inspeksi.checkout.photo.upload' => ['inspeksi.foto', 'Mengunggah foto bukti Check-out'],
        'inspeksi.koreksi.store' => ['inspeksi.koreksi', 'Mengoreksi hasil inspeksi final'],
        'deposit.audit.start' => ['deposit.mulai', 'Memulai audit deposit'],
        'deposit.audit.finding' => ['deposit.keputusan', 'Menyimpan keputusan temuan deposit'],
        'deposit.audit.publish' => ['deposit.terbit', 'Menerbitkan rincian deposit ke penghuni'],
        'deposit.audit.respond' => ['deposit.tanggapan', 'Menanggapi keberatan penghuni'],
        'deposit.audit.transfer' => ['deposit.transfer', 'Mencatat transfer pengembalian deposit'],
        'deposit.audit.extend' => ['deposit.perpanjang', 'Memperpanjang batas waktu respons penghuni'],
        'deposit.comment.store' => ['deposit.diskusi', 'Mengirim pesan diskusi item deposit'],
        'deposit.tenant.approve' => ['deposit.setuju', 'Menyetujui rincian deposit'],
        'deposit.tenant.dispute' => ['deposit.keberatan', 'Mengajukan keberatan deposit'],
        'deposit.tenant.received' => ['deposit.diterima', 'Mengonfirmasi dana deposit diterima'],
        'deposit.tenant.not_received' => ['deposit.belum_diterima', 'Melaporkan dana deposit belum diterima'],
        'portal.bank.update' => ['penghuni.rekening', 'Memperbarui rekening pengembalian'],
        'portal.policy.accept' => ['sewa.kebijakan', 'Menyetujui kebijakan deposit kontrak'],
        'pengaturan.update' => ['pengaturan.ubah', 'Mengubah pengaturan kebijakan deposit'],
        'tenant.activation.store' => ['penghuni.aktivasi', 'Mengaktifkan akun penghuni'],
        'profil.update' => ['akun.profil', 'Memperbarui profil akun'],
        'profil.password' => ['akun.password', 'Mengganti password akun'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $userBefore = $request->user();
        $response = $next($request);

        try {
            $this->record($request, $response, $userBefore);
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function record(Request $request, Response $response, $userBefore): void
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $name = $request->route()?->getName();
        if ($name === null || ! isset(self::ACTIONS[$name])) {
            return;
        }
        if ($response->getStatusCode() >= 400) {
            return;
        }
        // Validasi gagal: Laravel mengalihkan kembali dengan bag "errors".
        if ($request->hasSession() && $request->session()->has('errors')) {
            return;
        }
        // Simpan otomatis via fetch yang gagal tetap 2xx/JSON; hindari banjir log draft.
        if ($name === 'inspeksi.checkout.draft' && $request->expectsJson()) {
            return;
        }

        $user = $request->user() ?? $userBefore;
        [$action, $label] = self::ACTIONS[$name];
        [$detail, $type, $id] = $this->subject($request);

        ActivityLog::record($user, $action, trim($label . ($detail !== '' ? ' — ' . $detail : '')), $type, $id);
    }

    /** @return array{0:string,1:?string,2:?int} */
    private function subject(Request $request): array
    {
        $params = $request->route()?->parameters() ?? [];

        $rentalId = $this->id($params['rental'] ?? null);
        if ($rentalId === null && isset($params['case'])) {
            $rentalId = (int) DB::table('deposit_cases')->where('id', $this->id($params['case']))->value('rental_id') ?: null;
        }
        if ($rentalId === null && isset($params['inspection'])) {
            $rentalId = (int) DB::table('inspections')->where('id', $this->id($params['inspection']))->value('rental_id') ?: null;
        }
        if ($rentalId !== null) {
            $row = DB::table('rentals as r')->join('rooms as k', 'k.id', '=', 'r.room_id')
                ->join('users as u', 'u.id', '=', 'r.tenant_id')
                ->where('r.id', $rentalId)->first(['r.rental_code', 'k.room_number', 'u.name']);
            if ($row) {
                return ["{$row->rental_code} • Kamar {$row->room_number} • {$row->name}", 'rental', $rentalId];
            }
        }

        $tenantId = $this->id($params['tenant'] ?? null);
        if ($tenantId !== null) {
            $name = DB::table('users')->where('id', $tenantId)->value('name');

            return [(string) $name, 'user', $tenantId];
        }

        if (isset($params['room'])) {
            $roomId = $this->id($params['room']);
            $number = is_object($params['room']) ? $params['room']->room_number
                : DB::table('rooms')->where('id', $roomId)->value('room_number');
            if ($request->routeIs('kamar.update')) {
                $number = DB::table('rooms')->where('id', $roomId)->value('room_number') ?? $number;
            }

            return ['Kamar ' . (string) $number, 'room', $roomId];
        }
        if (isset($params['master_item'])) {
            $itemId = $this->id($params['master_item']);
            $itemName = DB::table('master_items')->where('id', $itemId)->value('name');

            return [(string) $itemName, 'master_item', $itemId];
        }
        if ($request->routeIs('barang.store')) {
            return [(string) $request->input('name', ''), 'master_item', null];
        }
        if ($request->routeIs('sewa.store')) {
            $row = DB::table('rentals')->orderByDesc('id')->first(['id', 'rental_code']);

            return [(string) ($row->rental_code ?? ''), 'rental', $row ? (int) $row->id : null];
        }
        if ($request->routeIs('kamar.store')) {
            return ['Kamar ' . (string) $request->input('room_number', $request->input('nomor', '')), 'room', null];
        }
        if ($request->routeIs('penghuni.store')) {
            return [(string) $request->input('name', ''), 'user', null];
        }

        return ['', null, null];
    }

    private function id(mixed $value): ?int
    {
        if (is_object($value) && method_exists($value, 'getKey')) {
            return (int) $value->getKey();
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
