<?php

namespace App\Http\Requests\Rental;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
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

            'start_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],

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
            'start_date.after_or_equal' =>
                'Tanggal mulai tidak boleh sebelum hari ini.',

            'end_date.after_or_equal' =>
                'Tanggal selesai tidak boleh sebelum tanggal mulai.',

            'deposit_amount.required' =>
                'Nominal deposit wajib diisi.',
            'deposit_amount.min' =>
                'Nominal deposit tidak boleh negatif.',
        ];
    }
}
