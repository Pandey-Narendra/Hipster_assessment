<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'total_rows',
        'imported', 
        'updated',
        'invalid',
        'duplicates',
        'errors'
    ];

    protected $casts = [
        'errors' => 'array',
    ];
}
