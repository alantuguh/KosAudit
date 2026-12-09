<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Services\DepositAuditService;
use App\Support\Notify;
use App\Support\StatusLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Koreksi hasil inspeksi yang sudah final.
 * Nilai lama tidak hilang: setiap koreksi tercatat (kondisi lama/baru, alasan, pelaku, waktu).
 * Koreksi hanya diizinkan selama rincian deposit belum diterbitkan atau sedang direvisi (draft).
 */
final class InspectionCorrectionController extends Controller
{
    private function authorizeInspection(Request $request, Inspection $inspection): object
    {
        $rental = DB::table('rentals')->where('id', $inspection->rental_id)->first();
        abort_if($rental === null, 404);
        abort_unless((int) $rental->owner_id === (int) $request->user()->id, 403);
        abort_unless($inspection->status === 'completed', 404);

        return $rental;
    }

    /** @return array{0:bool,1:string} */
    private function lockState(object $rental): array
    {
        $case = DB::table('deposit_cases')->where('rental_id', $rental->id)->first();
        if ($case === null || $case->status === 'draft') {
            return [true, $case === null ? 'Koreksi diizinkan karena audit deposit belum dimulai.'
                : 'Koreksi diizinkan karena audit deposit masih draft. Temuan akan disinkronkan otomatis.'];
        }

        return [false, 'Rincian deposit sudah diterbitkan (' . StatusLabel::depositDetailed($case) . '). '
            . 'Koreksi hanya dapat dilakukan setelah keberatan Penghuni ditanggapi (audit kembali ke draft).'];
    }

    public function show(Request $request, Inspection $inspection): View
    {
        $rental = $this->authorizeInspection($request, $inspection);
        [$allowed, $lockMessage] = $this->lockState($rental);
        $inspection->load(['items.photos']);
        $room = DB::table('rooms')->where('id', $rental->room_id)->first();
        $tenant = DB::table('users')->where('id', $rental->tenant_id)->first(['name']);
        $corrections = DB::table('inspection_corrections as c')->join('users as u', 'u.id', '=', 'c.corrected_by')
            ->where('c.inspection_id', $inspection->id)->orderByDesc('c.id')->get(['c.*', 'u.name as author']);

        $other = DB::table('inspections')->where('rental_id', $rental->id)->where('status', 'completed')
            ->where('id', '!=', $inspection->id)->first(['id', 'type']);

        return view('inspeksi.koreksi', compact('inspection', 'rental', 'room', 'tenant', 'corrections', 'allowed', 'lockMessage', 'other'));
    }

    public function store(Request $request, Inspection $inspection, DepositAuditService $deposit): RedirectResponse
    {
        $rental = $this->authorizeInspection($request, $inspection);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'condition' => ['required', 'in:baik,lecet,rusak,tidak_ada'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [], ['reason' => 'alasan koreksi', 'condition' => 'kondisi baru']);

        [$allowed, $lockMessage] = $this->lockState($rental);
        if (! $allowed) {
            throw ValidationException::withMessages(['item_id' => $lockMessage]);
        }

        $item = InspectionItem::query()->whereKey($data['item_id'])->where('inspection_id', $inspection->id)->first();
        abort_if($item === null, 404);

        $newNotes = trim((string) ($data['notes'] ?? '')) ?: $item->notes;
        if ($item->condition === $data['condition'] && $newNotes === $item->notes && ! $request->hasFile('photo')) {
            throw ValidationException::withMessages(['condition' => 'Tidak ada perubahan yang dikoreksi.']);
        }
        if (in_array($data['condition'], ['rusak', 'tidak_ada'], true) && trim((string) $newNotes) === '') {
            throw ValidationException::withMessages(['notes' => 'Kondisi Rusak/Hilang wajib disertai catatan.']);
        }
        if ($data['condition'] !== 'baik' && $item->photos()->count() === 0 && ! $request->hasFile('photo')) {
            throw ValidationException::withMessages(['photo' => 'Kondisi selain Baik wajib memiliki foto bukti. Unggah foto pada formulir koreksi.']);
        }

        $path = null;
        try {
            DB::transaction(function () use ($request, $inspection, $item, $data, $newNotes, &$path): void {
                if ($request->hasFile('photo')) {
                    $file = $request->file('photo');
                    $mime = $file->getMimeType();
                    $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
                    if ($ext === null) {
                        throw ValidationException::withMessages(['photo' => 'Format foto tidak didukung.']);
                    }
                    $folder = ($inspection->type === 'check_out' ? 'checkout-evidence/' : 'inspection-evidence/') . $inspection->id . '/' . $item->id;
                    $path = $file->storeAs($folder, Str::uuid() . '.' . $ext, 'local');
                    $item->photos()->create([
                        'uploaded_by' => $request->user()->id, 'disk' => 'local', 'path' => $path,
                        'original_name' => null, 'mime_type' => $mime, 'file_size' => (int) $file->getSize(),
                    ]);
                }
                DB::table('inspection_corrections')->insert([
                    'inspection_id' => $inspection->id,
                    'inspection_item_id' => $item->id,
                    'item_name' => $item->item_name_snapshot,
                    'old_condition' => $item->condition,
                    'new_condition' => $data['condition'],
                    'old_notes' => $item->notes,
                    'new_notes' => $newNotes,
                    'reason' => trim($data['reason']),
                    'corrected_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('inspection_items')->where('id', $item->id)->update([
                    'condition' => $data['condition'], 'notes' => $newNotes, 'updated_at' => now(),
                ]);
            }, 3);
        } catch (Throwable $e) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        $case = DB::table('deposit_cases')->where('rental_id', $rental->id)->first();
        if ($case !== null && $case->status === 'draft') {
            $deposit->syncFindings((int) $case->id);
        }

        $label = $inspection->type === 'check_out' ? 'Check-out' : 'Check-in';
        Notify::user((int) $rental->tenant_id, "Hasil inspeksi {$label} dikoreksi",
            "{$item->item_name_snapshot}: " . StatusLabel::condition($item->condition) . ' → ' . StatusLabel::condition($data['condition'])
                . '. Alasan: ' . mb_strimwidth(trim($data['reason']), 0, 100, '…'),
            route('portal.dashboard'), 'edit_note', 'info', 'inspeksi.koreksi');

        return redirect()->route('inspeksi.koreksi', ['inspection' => $inspection->id])
            ->with('success', "Koreksi {$item->item_name_snapshot} tersimpan dan tercatat di riwayat koreksi.");
    }
}
