<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use Illuminate\Foundation\Http\FormRequest;

final class UploadCheckOutPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'photo' => [
                'bail', 'required', 'file', 'image',
                'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:3072', 'dimensions:max_width=6000,max_height=6000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Pilih foto bukti terlebih dahulu.',
            'photo.max' => 'Ukuran maksimal 3 MB.',
            'photo.image' => 'File harus berupa gambar.',
            'photo.mimes' => 'Hanya JPG, PNG atau WebP yang didukung.',
            'photo.dimensions' => 'Resolusi maksimal 6000 × 6000 piksel.',
        ];
    }
}
