<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'inspection_item_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'file_size',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['file_size' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InspectionItem::class, 'inspection_item_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
