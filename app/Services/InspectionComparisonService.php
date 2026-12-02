<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inspection;
use App\Models\Rental;
use Illuminate\Support\Collection;

/**
 * Tahap 10: hasil komparasi hanya-baca. Tidak menghitung potongan deposit.
 * Kondisi diurutkan berdasarkan kebutuhan verifikasi fisik, bukan nominal kerugian.
 */
final class InspectionComparisonService
{
    private const SEVERITY = [
        'baik' => 0,
        'lecet' => 1,
        'rusak' => 2,
        'tidak_ada' => 3,
    ];

    private const LABELS = [
        'baik' => 'Baik',
        'lecet' => 'Lecet',
        'rusak' => 'Rusak',
        'tidak_ada' => 'Tidak Ada',
    ];

    /**
     * @return array{checkIn:Inspection, checkOut:Inspection, rows:Collection, totals:array<string,int>}
     */
    public function compare(Rental $rental): array
    {
        $inspections = Inspection::query()
            ->where('rental_id', $rental->id)
            ->where('status', 'completed')
            ->whereIn('type', ['check_in', 'check_out'])
            ->with(['items.photos'])
            ->get()
            ->keyBy('type');

        // Jangan menganggap draft sebagai hasil pemeriksaan final.
        $checkIn = $inspections->get('check_in');
        $checkOut = $inspections->get('check_out');
        abort_unless($checkIn !== null && $checkOut !== null, 404, 'Komparasi hanya tersedia setelah kedua inspeksi final.');

        $before = $checkIn->items->keyBy('sort_order');
        $after = $checkOut->items->keyBy('sort_order');
        $orders = $before->keys()->merge($after->keys())->unique()->sort()->values();

        $rows = $orders->map(function ($order) use ($before, $after): array {
            $start = $before->get($order);
            $end = $after->get($order);

            $sameSnapshot = $start !== null && $end !== null
                && $start->item_name_snapshot === $end->item_name_snapshot
                && (int) $start->quantity_snapshot === (int) $end->quantity_snapshot
                && $start->master_item_id === $end->master_item_id;

            $initial = $start?->condition;
            $final = $end?->condition;
            $validConditions = isset(self::SEVERITY[$initial ?? ''])
                && isset(self::SEVERITY[$final ?? '']);

            if (! $sameSnapshot || ! $validConditions) {
                $result = 'perlu_verifikasi';
            } elseif ($initial === $final) {
                $result = 'tetap';
            } elseif (self::SEVERITY[$final] > self::SEVERITY[$initial]) {
                $result = 'memburuk';
            } else {
                $result = 'membaik';
            }

            return [
                'sort_order' => (int) $order,
                'item_name' => $start?->item_name_snapshot ?? $end?->item_name_snapshot ?? 'Item tidak diketahui',
                'quantity' => $start?->quantity_snapshot ?? $end?->quantity_snapshot,
                'initial_condition' => self::LABELS[$initial ?? ''] ?? 'Tidak valid',
                'final_condition' => self::LABELS[$final ?? ''] ?? 'Tidak valid',
                'initial_notes' => $start?->notes,
                'final_notes' => $end?->notes,
                'initial_photos' => $start?->photos ?? collect(),
                'final_photos' => $end?->photos ?? collect(),
                'result' => $result,
                'snapshot_valid' => $sameSnapshot,
            ];
        });

        $totals = [
            'total' => $rows->count(),
            'tetap' => $rows->where('result', 'tetap')->count(),
            'membaik' => $rows->where('result', 'membaik')->count(),
            'memburuk' => $rows->where('result', 'memburuk')->count(),
            'perlu_verifikasi' => $rows->where('result', 'perlu_verifikasi')->count(),
        ];

        return compact('checkIn', 'checkOut', 'rows', 'totals');
    }
}
