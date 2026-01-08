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
        'primary_image_id'
    ];

    public function setPrimaryImage($imageId)
    {
        $this->update(['primary_image_id' => $imageId]);
    }

    public function images()
    {
        return $this->hasMany(Image::class);
    }

    public function primaryImage()
    {
        return $this->belongsTo(Image::class, 'primary_image_id');
    }
}