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

        // Set (assuming one primary; update product_id on the image)
        // If multiple images allowed, add 'is_primary' column to images table
        $this->images()->update(['product_id' => null]); // Clear existing
        $image->update(['product_id' => $this->id]);

        // Or if using hasOne, set a 'primary_image_id' column on products
        // Migration: $table->foreignId('primary_image_id')->nullable();
        // Then: $this->update(['primary_image_id' => $image->id]);
    }

    public function images()
    {
        return $this->hasMany(Image::class);
    }

    public function primaryImage()
    {
        return $this->hasOne(Image::class)->where('size', '1024px'); // Assuming 1024px as primary; adjust as needed
    }
}