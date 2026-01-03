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

    public function primaryImage()
    {
        return $this->hasOne(Image::class)->where('size', '1024px'); // Assuming 1024px as primary; adjust as needed
    }
}