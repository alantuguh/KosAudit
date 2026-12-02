<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:master_item_id,condition,notes'],
            'items.*.master_item_id' => ['required', 'integer', 'distinct'],
            'items.*.condition' => ['required', Rule::in(['baik', 'lecet', 'rusak', 'tidak_ada'])],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Daftar kondisi barang wajib diisi.',
            'items.*.condition.required' => 'Pilih kondisi setiap barang.',
            'items.*.condition.in' => 'Kondisi barang tidak valid.',
            'items.*.master_item_id.distinct' => 'Barang yang sama tidak boleh dikirim dua kali.',
        ];
    }
}
