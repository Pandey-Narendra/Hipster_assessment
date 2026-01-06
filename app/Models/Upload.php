<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename',
        'chunks_completed',
        'total_chunks',
        'checksum',
        'path',
        'product_id',
    ];

    public function images()
    {
        return $this->hasMany(Image::class);
    }
}