<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Upload;
use App\Models\Image;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver; // Or Imagick\Driver if preferred
use Illuminate\Support\Facades\Storage;

class ProcessImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected Upload $upload)
    {
    }

    public function handle()
    {
        $manager = new ImageManager(new Driver()); // GD driver (ensure php-gd extension enabled)

        $sizes = [256, 512, 1024];

        foreach ($sizes as $size) {
            $img = $manager->read(Storage::path($this->upload->path));

            $img->resize($size, null, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            });

            $variantPath = "images/{$size}/{$this->upload->filename}";
            Storage::put($variantPath, $img->toJpeg(90));

            Image::create([
                'upload_id' => $this->upload->id,
                'size' => "{$size}px",
                'path' => $variantPath,
                // 'product_id' => null, // Set later
            ]);
        }
    }
}