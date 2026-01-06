<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request; // Add this line
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ImageUploadController;
use App\Models\Product;


Route::get('/', function () { 
    return view('upload'); 
});

// Latest 10 products
Route::get('/api/products/latest', function () {
    return Product::select('id', 'sku', 'name')
        ->orderByDesc('id')
        ->limit(10)
        ->get();
});

// Search products
Route::get('/api/products/search', function (Request $request) {
    $query = $request->query('q');
    if (strlen($query) < 2) return [];
    return Product::select('id', 'sku', 'name')
        ->where('sku', 'LIKE', "%{$query}%")
        ->orWhere('name', 'LIKE', "%{$query}%")
        ->limit(20)
        ->get();
});

Route::post('/import', [ImportController::class, 'import']);
Route::get('/import/summary/{id}', [ImportController::class, 'summary']);

Route::post('/upload/initiate', [ImageUploadController::class, 'initiate']);
Route::post('/upload/chunk', [ImageUploadController::class, 'uploadChunk']);
Route::post('/upload/complete', [ImageUploadController::class, 'complete']);
Route::post('/product/{id}/set-primary-image', [ImageUploadController::class, 'setPrimaryImage']);