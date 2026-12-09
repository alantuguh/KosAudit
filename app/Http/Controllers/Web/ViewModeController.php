<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;

/**
 * Pilihan tampilan portal Penghuni (desktop / mobile).
 * Pilihan disimpan di cookie agar tidak dialihkan otomatis lagi.
 */
final class ViewModeController extends Controller
{
    public const COOKIE = 'kosaudit_view';

    public function __invoke(string $mode): RedirectResponse
    {
        Cookie::queue(self::COOKIE, $mode, 60 * 24 * 365);

        return redirect()->route($mode === 'desktop' ? 'portal.dashboard' : 'mobile.beranda');
    }
}
