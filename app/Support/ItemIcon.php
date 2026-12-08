<?php

declare(strict_types=1);

namespace App\Support;

/** Ikon Material Symbols untuk item inventaris berdasarkan namanya. */
final class ItemIcon
{
    private const MAP = [
        'kasur' => 'bed', 'bantal' => 'bed', 'sprei' => 'bed', 'guling' => 'bed', 'dipan' => 'bed',
        'lemari' => 'door_sliding', 'ac' => 'mode_fan', 'kipas' => 'mode_fan', 'remote' => 'settings_remote',
        'lampu' => 'lightbulb', 'kran' => 'water_drop', 'wastafel' => 'water_drop', 'shower' => 'shower',
        'kloset' => 'wc', 'toilet' => 'wc', 'kamar mandi' => 'bathtub', 'kunci' => 'key',
        'pintu' => 'door_front', 'dinding' => 'format_paint', 'cat' => 'format_paint', 'lantai' => 'grid_view',
        'meja' => 'table_restaurant', 'kursi' => 'chair', 'jendela' => 'window', 'gorden' => 'curtains',
        'tirai' => 'curtains', 'stop kontak' => 'power', 'colokan' => 'power', 'cermin' => 'crop_portrait',
        'tv' => 'tv', 'televisi' => 'tv', 'kulkas' => 'kitchen', 'wifi' => 'wifi', 'rak' => 'shelves',
        'jemuran' => 'dry_cleaning', 'tempat sampah' => 'delete',
    ];

    public static function for(?string $name): string
    {
        $name = mb_strtolower((string) $name);

        foreach (self::MAP as $keyword => $icon) {
            if (preg_match('/\b' . preg_quote($keyword, '/') . '\b/u', $name)) {
                return $icon;
            }
        }

        return 'inventory_2';
    }

    /** Kode item ala lembar periksa: INV-01, INV-02, ... */
    public static function code(int $order): string
    {
        return 'INV-' . str_pad((string) $order, 2, '0', STR_PAD_LEFT);
    }
}
