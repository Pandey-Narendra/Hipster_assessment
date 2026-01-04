<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ImportController;
use App\Http\Controllers\ImageUploadController;


// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', function () { return view('upload'); });

Route::post('/import', [ImportController::class, 'import']);
Route::get('/import/summary/{id}', [ImportController::class, 'summary']);


Route::post('/upload/initiate', [ImageUploadController::class, 'initiate']);
Route::post('/upload/chunk', [ImageUploadController::class, 'uploadChunk']);
Route::post('/upload/complete', [ImageUploadController::class, 'complete']);
Route::post('/product/{id}/set-primary-image', [ImageUploadController::class, 'setPrimaryImage']);


// Route::get('/upload', function () { return view('upload'); });