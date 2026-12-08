<?php

declare(strict_types=1);

use App\Http\Controllers\Dev\ThemeTokenController;
use App\Http\Controllers\Web\CheckInController;
use App\Http\Controllers\Web\CheckOutController;
use App\Http\Controllers\Web\CheckOutEvidenceController;
use App\Http\Controllers\Web\DepositEvidenceController;
use App\Http\Controllers\Web\DepositOwnerController;
use App\Http\Controllers\Web\DepositTenantController;
use App\Http\Controllers\Web\InspectionComparisonController;
use App\Http\Controllers\Web\InspectionEvidenceController;
use App\Http\Controllers\Web\RentalController;
use App\Http\Controllers\Web\TenantActivationController;
use App\Http\Controllers\Web\TenantDashboardController;
use App\Http\Controllers\Web\TenantController;
use App\Http\Controllers\Web\TenantInvitationController;
use App\Http\Controllers\Web\WorkspaceController;
use App\Http\Controllers\Web\BastController;
use App\Http\Controllers\Web\SearchController;
use App\Http\Controllers\Web\TenantBankAccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Autentikasi publik
|--------------------------------------------------------------------------
*/
Route::get('/login', fn () => view('auth.login'))->name('login');
Route::post('/login', [WorkspaceController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('login.post');
Route::post('/logout', [WorkspaceController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Playground UI: hanya tersedia di environment local
|--------------------------------------------------------------------------
*/
if (app()->environment('local')) {
    Route::view('/dev/ui-kit', 'dev.ui-kit')->name('dev.ui-kit');
    Route::view('/dev/ui-kit/components', 'dev.components')->name('dev.components');
    Route::post('/dev/ui-kit/apply', [ThemeTokenController::class, 'apply'])
        ->name('dev.apply');
}

/*
|--------------------------------------------------------------------------
| Tahap 11: foto privat deposit
| Autentikasi via route, kepemilikan kasus/foto diverifikasi Controller.
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    // Shell: pencarian global & pusat bantuan (Owner dan Penghuni).
    Route::get('/cari', SearchController::class)->name('search');
    Route::get('/bantuan', \App\Http\Controllers\Web\HelpController::class)->name('help');

    Route::get('/deposit/kasus/{case}/bukti/{photo}',
        [DepositEvidenceController::class, 'inspectionPhoto'])
        ->name('deposit.evidence.photo');

    Route::get('/deposit/kasus/{case}/keberatan/foto/{photo}',
        [DepositEvidenceController::class, 'disputePhoto'])
        ->name('deposit.dispute.photo');
});

/*
|--------------------------------------------------------------------------
| Semua route operasional Owner, Tahap 8–11
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:owner'])->group(function () {
    // Dashboard dan master data.
    Route::get('/', [\App\Http\Controllers\Web\FinalOwnerUiController::class, 'dashboard'])->name('dashboard');
    Route::get('/kamar', [WorkspaceController::class, 'rooms'])->name('kamar.index');
    Route::post('/kamar', [WorkspaceController::class, 'storeRoom'])->name('kamar.store');
    Route::get('/kamar/{nomor}', [WorkspaceController::class, 'room'])->name('kamar.show');

    Route::get('/penghuni', [\App\Http\Controllers\Web\FinalOwnerUiController::class, 'tenants'])->name('penghuni.index');
    Route::post('/penghuni', [WorkspaceController::class, 'storeTenant'])->name('penghuni.store');
    Route::post('/penghuni/{tenant}/kirim-ulang-undangan',
        [TenantInvitationController::class, 'resend'])
        ->middleware('throttle:10,1')
        ->name('penghuni.invitation.resend');
    Route::post('/penghuni/{tenant}/rekening', [TenantBankAccountController::class, 'updateForTenant'])
        ->whereNumber('tenant')
        ->name('penghuni.bank.update');

    // Modul Penghuni: detail, ubah, dan arsip akun.
    Route::get('/penghuni/{tenant}', [TenantController::class, 'show'])
        ->whereNumber('tenant')->name('penghuni.show');
    Route::get('/penghuni/{tenant}/edit', [TenantController::class, 'edit'])
        ->whereNumber('tenant')->name('penghuni.edit');
    Route::put('/penghuni/{tenant}', [TenantController::class, 'update'])
        ->whereNumber('tenant')->name('penghuni.update');
    Route::delete('/penghuni/{tenant}', [TenantController::class, 'destroy'])
        ->whereNumber('tenant')->name('penghuni.destroy');

    // Kontrak sewa.
    Route::get('/sewa', [\App\Http\Controllers\Web\FinalOwnerUiController::class, 'rentals'])->name('sewa.index');
    Route::post('/sewa', [RentalController::class, 'store'])->name('sewa.store');

    // Modul Sewa: detail, ubah, dan batal kontrak Terjadwal.
    Route::get('/sewa/{rental}', [RentalController::class, 'show'])
        ->whereNumber('rental')->name('sewa.show');
    Route::get('/sewa/{rental}/edit', [RentalController::class, 'edit'])
        ->whereNumber('rental')->name('sewa.edit');
    Route::put('/sewa/{rental}', [RentalController::class, 'update'])
        ->whereNumber('rental')->name('sewa.update');
    Route::post('/sewa/{rental}/batal', [RentalController::class, 'cancel'])
        ->whereNumber('rental')->name('sewa.cancel');

    // Form pratinjau lama: dipertahankan agar kompatibel dengan UI yang ada.
    Route::get('/inspeksi/form', fn () => view('inspeksi.legacy-guide'))
        ->name('inspeksi.create');
    Route::post('/inspeksi/form', function (Request $request) {
        return redirect()->route('inspeksi.create')
            ->with('warning', 'Gunakan Daftar Inspeksi untuk pemeriksaan operasional; formulir lama tidak menyimpan data.');
    })->name('inspeksi.store');

    // Tahap 10: Komparasi.
    Route::get('/inspeksi/komparasi', [InspectionComparisonController::class, 'index'])
        ->name('inspeksi.komparasi');
    Route::get('/inspeksi/komparasi/{rental}', [InspectionComparisonController::class, 'show'])
        ->name('inspeksi.komparasi.show');

    // Tahap 8: Check-in.
    Route::get('/inspeksi/check-in/{rental}', [CheckInController::class, 'create'])
        ->name('inspeksi.checkin.create');
    Route::post('/inspeksi/check-in/{rental}', [CheckInController::class, 'store'])
        ->name('inspeksi.checkin.store');

    // Tahap 8E: Foto bukti inspeksi Check-in.
    Route::get('/inspeksi/{inspection}/bukti', [InspectionEvidenceController::class, 'show'])
        ->name('inspeksi.evidence.show');
    Route::post('/inspeksi/{inspection}/bukti/item/{item}', [InspectionEvidenceController::class, 'upload'])
        ->middleware('throttle:10,1')
        ->name('inspeksi.evidence.upload');
    Route::get('/inspeksi/{inspection}/bukti/foto/{photo}', [InspectionEvidenceController::class, 'image'])
        ->name('inspeksi.evidence.image');
    Route::get('/inspeksi/{inspection}/bast', [BastController::class, 'owner'])
        ->name('inspeksi.bast');

    // Tahap 8: Daftar inspeksi (hanya kontrak milik Owner saat ini).

Route::get('/inspeksi', function () {

    /*
     * Ringkasan inspeksi per kontrak.
     *
     * Subquery menjaga agar satu kontrak
     * tetap ditampilkan sebagai satu baris
     * walaupun ada beberapa record inspeksi.
     */
    $inspectionSummary = \Illuminate\Support\Facades\DB::table(
        'inspections'
    )
        ->select('rental_id')

        ->selectRaw("
            MAX(
                CASE
                    WHEN type = 'check_in'
                    THEN id
                END
            ) AS checkin_any_id
        ")

        ->selectRaw("
            MAX(
                CASE
                    WHEN type = 'check_in'
                     AND status = 'completed'
                    THEN id
                END
            ) AS checkin_completed_id
        ")

        ->selectRaw("
            MAX(
                CASE
                    WHEN type = 'check_out'
                    THEN id
                END
            ) AS checkout_any_id
        ")

        ->selectRaw("
            MAX(
                CASE
                    WHEN type = 'check_out'
                     AND status = 'completed'
                    THEN id
                END
            ) AS checkout_completed_id
        ")

        ->groupBy('rental_id');

    $rentals = \Illuminate\Support\Facades\DB::table(
        'rentals as r'
    )
        ->join(
            'rooms as k',
            'k.id',
            '=',
            'r.room_id'
        )

        ->join(
            'users as u',
            'u.id',
            '=',
            'r.tenant_id'
        )

        ->leftJoinSub(
            $inspectionSummary,
            'ins',
            function ($join) {
                $join->on(
                    'ins.rental_id',
                    '=',
                    'r.id'
                );
            }
        )

        ->where(
            'r.owner_id',
            auth()->id()
        )

        ->select([
            'r.id',
            'r.rental_code',
            'r.status as rental_status',
            'r.start_date',
            'r.end_date',

            'k.room_number',
            'k.status as room_status',

            'u.name as tenant_name',

            'ins.checkin_any_id',
            'ins.checkin_completed_id',
            'ins.checkout_any_id',
            'ins.checkout_completed_id',
        ])

        ->orderByDesc('r.id')
        // Tabel klasik: pencarian, filter, dan paging dilakukan di browser.
        ->limit(500)
        ->get();

    return view(
        'inspeksi.index',
        compact('rentals')
    );

})->name('inspeksi.index');


    // Tahap 9A/9B: Check-out, draft, dan foto.
    Route::get('/inspeksi/check-out/{rental}', [CheckOutController::class, 'create'])
        ->name('inspeksi.checkout.create');
    Route::post('/inspeksi/check-out/{rental}', [CheckOutController::class, 'store'])
        ->name('inspeksi.checkout.store');
    Route::post('/inspeksi/check-out/{rental}/start', [CheckOutController::class, 'start'])
        ->name('inspeksi.checkout.start');
    Route::post('/inspeksi/check-out/{rental}/draft', [CheckOutController::class, 'saveDraft'])
        ->name('inspeksi.checkout.draft');
    Route::post('/inspeksi/check-out/{rental}/foto/item/{item}', [CheckOutEvidenceController::class, 'upload'])
        ->middleware('throttle:10,1')
        ->name('inspeksi.checkout.photo.upload');
    Route::get('/inspeksi/check-out/{rental}/foto/{photo}', [CheckOutEvidenceController::class, 'image'])
        ->name('inspeksi.checkout.photo.image');

    // Tahap 11A/11D: Audit dan pengembalian deposit oleh Owner.
    // Route preview 'deposit.perhitungan' yang duplikat telah dihapus.
    Route::get('/deposit/perhitungan', [DepositOwnerController::class, 'index'])
        ->name('deposit.perhitungan');
    Route::get('/deposit/perhitungan/{rental}', [DepositOwnerController::class, 'show'])
        ->name('deposit.audit.show');
    Route::post('/deposit/perhitungan/{rental}/mulai', [DepositOwnerController::class, 'start'])
        ->name('deposit.audit.start');
    Route::post('/deposit/kasus/{case}/temuan/{finding}', [DepositOwnerController::class, 'finding'])
        ->name('deposit.audit.finding');
    Route::post('/deposit/kasus/{case}/kirim', [DepositOwnerController::class, 'publish'])
        ->name('deposit.audit.publish');
    Route::post('/deposit/kasus/{case}/tanggapi', [DepositOwnerController::class, 'respond'])
        ->name('deposit.audit.respond');
    Route::post('/deposit/kasus/{case}/transfer', [DepositOwnerController::class, 'transfer'])
        ->name('deposit.audit.transfer');
});

/*
|--------------------------------------------------------------------------
| Semua route portal Penghuni
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:tenant'])->group(function () {
    // Tahap 12F: foto inspeksi final hanya untuk Penghuni pemilik kontrak.
    Route::get('/portal-penghuni/inspeksi/foto/{photo}', [\App\Http\Controllers\Web\FinalTenantInspectionPhotoController::class, 'show'])
        ->whereNumber('photo')->name('portal.inspection.photo');
    Route::get('/portal-penghuni', [\App\Http\Controllers\Web\FinalTenantPortalController::class, 'dashboard'])
        ->name('portal.dashboard');
    Route::get('/m/beranda', [\App\Http\Controllers\Web\FinalTenantPortalController::class, 'home'])
        ->name('mobile.beranda');
    Route::get('/m/kondisi', [\App\Http\Controllers\Web\FinalTenantPortalController::class, 'condition'])
        ->name('mobile.kondisi');
    Route::get('/m/deposit', [\App\Http\Controllers\Web\FinalTenantPortalController::class, 'deposit'])
        ->name('mobile.deposit');

    // Rekening pengembalian deposit & dokumen BAST milik penghuni.
    Route::post('/portal-penghuni/rekening', [TenantBankAccountController::class, 'updateOwn'])
        ->middleware('throttle:10,1')
        ->name('portal.bank.update');
    Route::get('/portal-penghuni/bast', [BastController::class, 'tenant'])
        ->name('portal.bast');

    // Tahap 11B/11C: rincian, persetujuan, dan keberatan deposit.
    Route::get('/portal-penghuni/deposit', [DepositTenantController::class, 'index'])
        ->name('deposit.tenant.index');
    Route::get('/portal-penghuni/deposit/{case}', [DepositTenantController::class, 'show'])
        ->name('deposit.tenant.show');
    Route::post('/portal-penghuni/deposit/{case}/setuju', [DepositTenantController::class, 'approve'])
        ->name('deposit.tenant.approve');
    Route::post('/portal-penghuni/deposit/{case}/keberatan', [DepositTenantController::class, 'dispute'])
        ->middleware('throttle:5,1')
        ->name('deposit.tenant.dispute');
});

/*
|--------------------------------------------------------------------------
| Undangan aktivasi publik (token 64 karakter, sekali pakai)
|--------------------------------------------------------------------------
*/
Route::get('/aktivasi-penghuni/{token}', [TenantActivationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:10,1')
    ->name('tenant.activation.show');
Route::post('/aktivasi-penghuni/{token}', [TenantActivationController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:5,1')
    ->name('tenant.activation.store');
