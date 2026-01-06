<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'sku',
        'name',
    ];

    public function setPrimaryImage($imageId)
    {
        $image = Image::findOrFail($imageId);

        // Check if already primary (idempotent)
        if ($this->primaryImage && $this->primaryImage->id === $image->id) {
            return; 
        }

        // Clear existing primaries
        $this->images()->update(['product_id' => null]);
        $image->update(['product_id' => $this->id]);
    }

    public function images()
    {
        return $this->hasMany(Image::class);
    }

    public function primaryImage()
    {
        return $this->hasOne(Image::class)->where('size', '1024px');
    }
}