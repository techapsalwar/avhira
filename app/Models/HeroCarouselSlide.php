<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeroCarouselSlide extends Model
{
    protected $fillable = [
        'desktop_image_path',
        'mobile_image_path',
        'redirect_url',
        'alt_text',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
