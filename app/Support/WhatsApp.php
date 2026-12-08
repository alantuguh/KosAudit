<?php

declare(strict_types=1);

namespace App\Support;

/** Nomor HP lokal (08xx / 628xx / +628xx) -> tautan wa.me. */
final class WhatsApp
{
    public static function link(?string $phone, ?string $text = null): ?string
    {
        $phone = preg_replace('/[\s\-]+/', '', (string) $phone);

        if ($phone === '' || ! preg_match('/^(\+62|62|0)8[0-9]{7,12}$/', $phone)) {
            return null;
        }

        $url = 'https://wa.me/' . preg_replace('/^(\+62|0)/', '62', $phone);

        return $text ? $url . '?text=' . rawurlencode($text) : $url;
    }
}
