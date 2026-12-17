<?php

namespace App\Models;

use App\Support\PublicListingImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Subcategory extends Model
{

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'display_order', 'is_active', 'image'
    ];

    public function imageUrl(): string
    {
        if (filled($this->image) && Storage::disk('public')->exists($this->image)) {
            return asset('storage/'.$this->image);
        }

        return PublicListingImage::fallbackUrl((int) $this->id);
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function gigs()
    {
        return $this->hasMany(Gig::class);
    }

    public function services()
    {
        return $this->hasMany(Service::class, 'sub_category_id');
    }
}
