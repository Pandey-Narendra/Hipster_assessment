<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Models\Upload;
use App\Models\Image;
use Intervention\Image\Facades\Image as ImageFacade;

class ProcessImageFromUrlJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $productId;
    protected $url;

    public function __construct(int $productId, string $url)
    {
        $this->productId = $productId;
        $this->url = $url;
    }

    public function handle()
    {
        // Download image
        $response = Http::get($this->url);
        if ($response->failed()) {
            // Log error
            return;
        }

        $fileContent = $response->body();
        $filename = basename($this->url);
        $path = 'uploads/' . $filename;
        Storage::put($path, $fileContent);

        // Create Upload record (simulate no chunks for URL)
        $upload = Upload::create([
            'filename' => $filename,
            'chunks_completed' => 1,
            'checksum' => hash('sha256', $fileContent),
            'path' => $path,
        ]);

        // Generate variants
        $sizes = [256, 512, 1024];
        foreach ($sizes as $size) {
            $img = ImageFacade::make(Storage::get($path));
            $img->resize($size, null, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            });
            $variantPath = "images/{$size}/{$filename}";
            Storage::put($variantPath, $img->encode());

            Image::create([
                'upload_id' => $upload->id,
                'size' => "{$size}px",
                'path' => $variantPath,
                'product_id' => $this->productId,
            ]);
        }

    }
}