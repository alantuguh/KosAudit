<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ShellData;
use App\Support\DepositDeadlines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pusat notifikasi Owner & Penghuni: tindakan yang perlu + riwayat notifikasi. */
final class NotificationController extends Controller
{
    public function index(Request $request, ShellData $shell): View
    {
        DepositDeadlines::sweepIfDue();
        $user = $request->user();

        $notifications = $user->notifications()->latest()->limit(100)->get();
        $actions = $shell->notifications($user);

        return view('notifications.index', compact('notifications', 'actions'));
    }

    /** Buka notifikasi: tandai dibaca lalu arahkan ke tautannya. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        $url = (string) ($notification->data['url'] ?? '');

        // Hanya tautan internal aplikasi.
        $base = rtrim((string) config('app.url'), '/');
        $safe = str_starts_with($url, '/') || str_starts_with($url, $base) || str_starts_with($url, $request->getSchemeAndHttpHost());

        return redirect()->to($safe && $url !== '' ? $url : route('notifikasi.index'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifikasi.index')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
