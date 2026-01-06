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
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Exception\NotReadableException;
use Illuminate\Support\Facades\Storage;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Exception;

class ProcessImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3; // Retry up to 3 times on failure
    public $backoff = [10, 30, 60]; // Wait 10s, 30s, 60s between retries

    public function __construct(protected Upload $upload)
    {
    }

    public function handle()
    {
        Log::info('ProcessImageJob started', ['upload_id' => $this->upload->id, 'filename' => $this->upload->filename]);

        // === 1. Validate original file exists and is readable ===
        $originalPath = $this->upload->path;
        if (!$originalPath || !Storage::exists($originalPath)) {
            Log::error('Original image file missing', [
                'upload_id' => $this->upload->id,
                'path' => $originalPath
            ]);
            return;
        }

        $fullFilePath = Storage::path($originalPath);

        if (!is_readable($fullFilePath)) {
            Log::error('Original image file not readable', [
                'upload_id' => $this->upload->id,
                'path' => $fullFilePath
            ]);
            return;
        }

        // === 2. Initialize Image Manager safely ===
        try {
            $manager = new ImageManager(new Driver());
        } catch (Exception $e) {
            Log::critical('Failed to initialize Intervention Image manager', ['exception' => $e]);
            return;
        }

        $sizes = [256, 512, 1024];
        $createdVariants = [];

        try {
            // Read original image once
            $img = $manager->read($fullFilePath);

            foreach ($sizes as $size) {
                try {
                    // Clone original to avoid state carry-over
                    $resized = clone $img;

                    $resized->resize($size, null, function ($constraint) {
                        $constraint->aspectRatio();
                        $constraint->upsize(); // Prevent enlargement
                    });

                    $variantPath = "images/{$size}/{$this->upload->filename}";

                    // Ensure directory exists
                    $directory = dirname($variantPath);
                    if (!Storage::exists($directory)) {
                        Storage::makeDirectory($directory);
                    }

                    // Encode and save as JPEG quality 90
                    $encoded = $resized->toJpeg(90);

                    if (!Storage::put($variantPath, $encoded)) {
                        Log::error('Failed to write variant to disk', [
                            'upload_id' => $this->upload->id,
                            'size' => $size,
                            'path' => $variantPath
                        ]);
                        continue; // Skip this size, continue with others
                    }

                    // Create DB record
                    $imageRecord = Image::create([
                        'upload_id' => $this->upload->id,
                        'size' => "{$size}px",
                        'path' => $variantPath,
                    ]);

                    $createdVariants[] = $imageRecord->id;

                    Log::info('Variant created successfully', [
                        'upload_id' => $this->upload->id,
                        'size' => $size,
                        'path' => $variantPath
                    ]);

                } catch (Exception $e) {
                    Log::error('Failed to process variant', [
                        'upload_id' => $this->upload->id,
                        'size' => $size,
                        'exception' => $e->getMessage()
                    ]);
                    // Continue trying other sizes
                }
            }

            // === 3. Set primary image if product is linked ===
            if ($this->upload->product_id && in_array('1024px', array_map(fn($r) => $r->size, Image::where('upload_id', $this->upload->id)->get()->toArray()))) {
                try {
                    $primaryImage = Image::where('upload_id', $this->upload->id)
                                         ->where('size', '1024px')
                                         ->first();

                    if ($primaryImage) {
                        $product = Product::find($this->upload->product_id);

                        if ($product) {
                            $product->setPrimaryImage($primaryImage->id);
                            Log::info('Primary image set successfully', [
                                'product_id' => $product->id,
                                'image_id' => $primaryImage->id
                            ]);
                        } else {
                            Log::warning('Product not found when setting primary image', [
                                'product_id' => $this->upload->product_id
                            ]);
                        }
                    }
                } catch (Exception $e) {
                    Log::error('Failed to set primary image', [
                        'upload_id' => $this->upload->id,
                        'product_id' => $this->upload->product_id,
                        'exception' => $e->getMessage()
                    ]);
                }
            }

            Log::info('ProcessImageJob completed successfully', [
                'upload_id' => $this->upload->id,
                'variants_created' => count($createdVariants)
            ]);

        } catch (NotReadableException $e) {
            Log::error('Image file is corrupted or unsupported format', [
                'upload_id' => $this->upload->id,
                'path' => $fullFilePath,
                'exception' => $e->getMessage()
            ]);
        } catch (Exception $e) {
            Log::critical('Unexpected error in ProcessImageJob', [
                'upload_id' => $this->upload->id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Optional: mark upload as failed or keep for manual retry
        }
    }

    /**
     * Handle job failure (after all retries exhausted)
     */
    public function failed(Exception $exception)
    {
        Log::critical('ProcessImageJob failed permanently after retries', [
            'upload_id' => $this->upload->id ?? 'unknown',
            'filename' => $this->upload->filename ?? 'unknown',
            'exception' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString()
        ]);

        // Optional: notify admin, mark upload as failed, etc.
    }
}