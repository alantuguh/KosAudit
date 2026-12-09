<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Pencatat riwayat aktivitas. Kegagalan pencatatan tidak menggagalkan proses utama. */
final class ActivityLog
{
    /** @param array<string, mixed> $properties */
    public static function record(?User $user, string $action, string $description, ?string $subjectType = null, ?int $subjectId = null, array $properties = []): void
    {
        try {
            DB::table('activity_logs')->insert([
                'user_id' => $user?->id,
                'actor_role' => $user === null ? 'sistem' : ($user->isOwner() ? 'owner' : 'tenant'),
                'action' => $action,
                'description' => mb_substr($description, 0, 500),
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'properties' => $properties === [] ? null : json_encode($properties, JSON_UNESCAPED_UNICODE),
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
