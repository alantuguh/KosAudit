<?php

namespace App\Enums;

enum RentalStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Active = 'active';
    case CheckoutDone = 'checkout_done';
    case Settling = 'settling';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Scheduled => 'Terjadwal',
            self::Active => 'Aktif',
            self::CheckoutDone => 'Check-out Selesai',
            self::Settling => 'Penyelesaian Deposit',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Draft => in_array($next, [
                self::Scheduled,
                self::Cancelled,
            ], true),

            self::Scheduled => in_array($next, [
                self::Active,
                self::Cancelled,
            ], true),

            self::Active =>
                $next === self::CheckoutDone,

            self::CheckoutDone =>
                $next === self::Settling,

            self::Settling =>
                $next === self::Completed,

            self::Completed,
            self::Cancelled => false,
        };
    }
}
