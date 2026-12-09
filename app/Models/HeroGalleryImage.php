<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeroGalleryImage extends Model
{
    protected $fillable = [
        'image_path',
        'alt_text',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
