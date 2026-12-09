<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\Web\ViewModeController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penghuni yang membuka portal dari HP otomatis diarahkan ke tampilan mobile.
 * Deteksi memakai jenis perangkat (User-Agent), bukan lebar jendela, sehingga
 * jendela laptop yang dikecilkan/di-zoom tidak ikut berpindah.
 * Jika Penghuni memilih "Tampilan Desktop", pilihan itu dihormati.
 */
final class PreferMobileView
{
    private const MOBILE_UA = '/Android.+Mobile|iPhone|iPod|Windows Phone|webOS|BlackBerry|Opera Mini|IEMobile|Mobile Safari/i';

    /** Halaman desktop => padanan tampilan mobile. */
    private const TARGETS = [
        'portal.dashboard' => 'mobile.beranda',
        'deposit.tenant.index' => 'mobile.deposit',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $target = self::TARGETS[$request->route()?->getName() ?? ''] ?? null;

        if ($target !== null
            && $request->isMethod('GET')
            && $request->cookie(ViewModeController::COOKIE) !== 'desktop'
            && preg_match(self::MOBILE_UA, (string) $request->userAgent()) === 1) {
            return redirect()->route($target);
        }

        return $next($request);
    }
}
