<?php

declare(strict_types=1);

namespace App\Support;

/** Validasi & normalisasi rekening pengembalian deposit penghuni. */
final class BankAccountRules
{
    public static function rules(bool $required = true): array
    {
        $presence = $required ? 'required' : 'nullable';

        return [
            'bank_name' => [$presence, 'string', 'max:50', 'regex:/^[\pL0-9 .\-&]+$/u'],
            'bank_account_number' => [$presence, 'required_with:bank_name', 'string', 'regex:/^[0-9 \-]{6,30}$/'],
            'bank_account_holder' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function messages(): array
    {
        return [
            'bank_name.required' => 'Nama bank wajib diisi.',
            'bank_name.regex' => 'Nama bank hanya boleh berisi huruf, angka, dan spasi.',
            'bank_account_number.required' => 'Nomor rekening wajib diisi.',
            'bank_account_number.required_with' => 'Nomor rekening wajib diisi bila nama bank diisi.',
            'bank_account_number.regex' => 'Nomor rekening berisi 6–30 digit angka.',
        ];
    }

    /** @return array{bank_name:?string,bank_account_number:?string,bank_account_holder:?string} */
    public static function normalize(array $data): array
    {
        $bank = trim((string) ($data['bank_name'] ?? ''));
        $number = preg_replace('/\D+/', '', (string) ($data['bank_account_number'] ?? ''));
        $holder = trim((string) ($data['bank_account_holder'] ?? ''));

        return [
            'bank_name' => $bank !== '' ? $bank : null,
            'bank_account_number' => $number !== '' ? $number : null,
            'bank_account_holder' => $holder !== '' ? $holder : null,
        ];
    }
}
