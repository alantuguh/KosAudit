<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use Illuminate\Foundation\Http\FormRequest;

final class StoreInspectionEvidenceRequest extends FormRequest
{


protected function prepareForValidation(): void
{
    $file = $this->file('photo');

    \Illuminate\Support\Facades\Log::warning(
        'PHOTO_UPLOAD_DIAG',
        [
            'php_error_code' =>
                $_FILES['photo']['error'] ?? null,

            'file_received' =>
                array_key_exists('photo', $_FILES),

            'file_valid' =>
                $file?->isValid(),

            'upload_tmp_dir' =>
                ini_get('upload_tmp_dir'),

            'system_tmp_dir' =>
                sys_get_temp_dir(),

            'upload_max_filesize' =>
                ini_get('upload_max_filesize'),

            'post_max_size' =>
                ini_get('post_max_size'),
        ]
    );
}

    public function authorize(): bool
    {
        // Pemeriksaan kepemilikan kontrak dan item dilakukan kembali oleh Controller.
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            // SVG/GIF sengaja ditolak. 3072 KB = 3 MB.
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:3072',
                'dimensions:max_width=6000,max_height=6000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Pilih satu foto bukti terlebih dahulu.',
            'photo.image' => 'File harus berupa gambar yang valid.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'photo.mimetypes' => 'Jenis file gambar tidak didukung.',
            'photo.max' => 'Ukuran foto maksimal 3 MB.',
            'photo.dimensions' => 'Resolusi foto maksimal 6000 × 6000 piksel.',
        ];
    }
}
