<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use Illuminate\Foundation\Http\FormRequest;

/** Finalisasi sekarang membaca snapshot draft DB, bukan input kondisi baru dari browser. */
final class StoreCheckOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return ['confirm' => ['required', 'accepted']];
    }
}
