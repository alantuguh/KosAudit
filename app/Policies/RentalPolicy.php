<?php

namespace App\Policies;

use App\Enums\RentalStatus;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RentalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isTenant();
    }


public function view(
    User $user,
    Rental $rental
): Response {
    $isOwner = $user->isOwner()
        && (int) $rental->owner_id === (int) $user->id;

    $isTenant = $user->isTenant()
        && (int) $rental->tenant_id === (int) $user->id;

    return ($isOwner || $isTenant)
        ? Response::allow()
        : Response::denyAsNotFound();
}

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Rental $rental): bool
    {
        return $user->isOwner()
            && (int) $rental->owner_id === (int) $user->id
            && $rental->status === RentalStatus::Draft;
    }

    public function checkIn(User $user, Rental $rental): bool
    {
        return $user->isOwner()
            && (int) $rental->owner_id === (int) $user->id
            && $rental->status === RentalStatus::Scheduled;
    }

    public function checkOut(User $user, Rental $rental): bool
    {
        return $user->isOwner()
            && (int) $rental->owner_id === (int) $user->id
            && $rental->status === RentalStatus::Active;
    }

    public function respond(User $user, Rental $rental): bool
    {
        return $user->isTenant()
            && (int) $rental->tenant_id === (int) $user->id
            && $rental->tenant_accepted_at !== null
            && $rental->status === RentalStatus::Settling;
    }
}
