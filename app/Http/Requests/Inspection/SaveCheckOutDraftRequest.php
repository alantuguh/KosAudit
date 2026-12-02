<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveCheckOutDraftRequest extends FormRequest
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
            'items.*' => ['required', 'array:inspection_item_id,condition,notes'],
            'items.*.inspection_item_id' => ['required', 'integer', 'distinct'],
            'items.*.condition' => ['nullable', Rule::in(['baik', 'lecet', 'rusak', 'tidak_ada'])],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
