<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pengaturan kebijakan deposit, keausan wajar, dan batas waktu respons Penghuni. */
final class SettingsController extends Controller
{
    public function edit(AppSettings $settings): View
    {
        return view('pengaturan.index', ['settings' => $settings]);
    }

    public function update(Request $request, AppSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'tenant_response_days' => ['required', 'integer', 'min:1', 'max:30'],
            'reminder_hours_before' => ['required', 'integer', 'min:1', 'max:240'],
            'auto_approve_on_timeout' => ['nullable', 'boolean'],
            'deposit_policy' => ['required', 'string', 'min:20', 'max:5000'],
            'wear_policy' => ['required', 'string', 'min:20', 'max:3000'],
        ], [], [
            'tenant_response_days' => 'batas waktu respons',
            'reminder_hours_before' => 'waktu pengingat',
            'deposit_policy' => 'kebijakan deposit',
            'wear_policy' => 'aturan keausan wajar',
        ]);

        $settings->put([
            'tenant_response_days' => (int) $data['tenant_response_days'],
            'reminder_hours_before' => (int) $data['reminder_hours_before'],
            'auto_approve_on_timeout' => $request->boolean('auto_approve_on_timeout'),
            'deposit_policy' => trim($data['deposit_policy']),
            'wear_policy' => trim($data['wear_policy']),
        ]);

        return redirect()->route('pengaturan.edit')
            ->with('success', 'Pengaturan disimpan. Kebijakan baru berlaku untuk kontrak & rincian deposit berikutnya.');
    }
}
