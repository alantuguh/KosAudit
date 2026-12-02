<?php

namespace App\Http\Requests\Rental;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembatalan kontrak Terjadwal. Alasan bersifat opsional.
 */
class CancelRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ];
    }
}
