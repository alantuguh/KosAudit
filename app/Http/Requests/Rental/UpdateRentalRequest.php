<?php

namespace App\Http\Requests\Rental;

use App\Enums\UserRole;
use App\Models\Rental;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi perubahan kontrak Terjadwal.
 * Status kontrak dan status kamar tidak dapat diisi dari form.
 */
class UpdateRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        $rental = $this->route('rental');
        $currentStart = $rental instanceof Rental
            ? $rental->start_date?->toDateString()
            : null;

        // Tanggal mulai lama boleh dipertahankan walaupun sudah lewat,
        // tetapi tanggal mulai baru tidak boleh sebelum hari ini.
        $startRules = ['required', 'date_format:Y-m-d'];
        if ($this->input('start_date') !== $currentStart) {
            $startRules[] = 'after_or_equal:today';
        }

        return [
            'tenant_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Tenant->value)
                    ->whereNull('deleted_at'),
            ],

            'room_id' => [
                'required',
                'integer',
                Rule::exists('rooms', 'id')
                    ->whereNull('deleted_at'),
            ],

            'start_date' => $startRules,

            'end_date' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],

            'deposit_amount' => [
                'required',
                'integer',
                'min:0',
                'max:999999999999',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'tenant_id.required' => 'Pilih penghuni terlebih dahulu.',
            'tenant_id.exists' => 'Data penghuni tidak valid.',

            'room_id.required' => 'Pilih kamar terlebih dahulu.',
            'room_id.exists' => 'Data kamar tidak ditemukan.',

            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Format tanggal mulai tidak valid.',
            'start_date.after_or_equal' => 'Tanggal mulai baru tidak boleh sebelum hari ini.',

            'end_date.date_format' => 'Format tanggal selesai tidak valid.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',

            'deposit_amount.required' => 'Nominal deposit wajib diisi.',
            'deposit_amount.integer' => 'Nominal deposit harus berupa angka bulat.',
            'deposit_amount.min' => 'Nominal deposit tidak boleh negatif.',
            'deposit_amount.max' => 'Nominal deposit terlalu besar.',

            'notes.max' => 'Catatan maksimal 2000 karakter.',
        ];
    }
}
