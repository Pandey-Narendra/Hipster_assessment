<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Faker\Factory as Faker;
use Bezhanov\Faker\Provider\Commerce;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class GenerateMockData extends Command
{
    protected $signature = 'generate:mock-data {--rows=10000} {--images=100}';
    protected $description = 'Generate mock CSV and images';

    public function handle()
    {
        $rows = $this->option('rows');
        $images = $this->option('images');

        // Generate CSV with commerce data (sku and name)
        $faker = Faker::create();
        $faker->addProvider(new Commerce($faker));
        $csvPath = storage_path('app/mock_products.csv');
        $file = fopen($csvPath, 'w');
        // Headers: only sku and name
        fputcsv($file, ['sku', 'name']); 

        for ($i = 0; $i < $rows; $i++) {
            fputcsv($file, [
                'SKU' . str_pad($i + 1, 5, '0', STR_PAD_LEFT), // Unique SKU
                $faker->productName, 
            ]);
        }
        fclose($file);
        $this->info("Generated CSV with {$rows} rows at {$csvPath}");

        // Generate placeholder images with debugging
        $mockDir = 'public/mock_images';
        $dirMade = Storage::makeDirectory($mockDir);
        if (!$dirMade) {
            $this->error("Failed to create directory: {$mockDir}. Check permissions on storage/app/public/");
            return 1;
        }
        $this->info("Directory created/verified: storage/app/{$mockDir}");


        
        $manager = new ImageManager(new Driver()); // Using GD driver
        $savedCount = 0;
        for ($i = 0; $i < $images; $i++) {
            try {
                $color = $faker->hexColor;
                $image = $manager->create(800, 600)->fill($color);

                // Add text (with safe numbering)
                try {
                    $image->text('Mock Image ' . ($i + 1), 400, 300, function ($font) {
                        $font->size(48);
                        $font->color('#ffffff');
                        $font->align('center');
                        $font->valign('middle');
                    });
                } catch (\Exception $fontError) {
                    $this->warn("Font skip for image " . ($i + 1) . ": " . $fontError->getMessage());
                }

                $imgPath = "{$mockDir}/image_" . ($i + 1) . '.jpg';
                $imageData = (string) $image->toJpeg(90);

                // $this->info("imagPath: {$imgPath}");

                if (Storage::put($imgPath, $imageData)) {
                    $savedCount++;
                } else {
                    $fullPath = storage_path("app/{$imgPath}");
                    // $this->info("imagPath fullPath: {$fullPath}");

                    if (file_put_contents($fullPath, $imageData)) {
                        $savedCount++;
                        $this->info("Fallback saved: {$imgPath}");
                    } else {
                        $this->error("Save failed for image " . ($i + 1) . " at {$fullPath}");
                    }
                }
            } catch (\Exception $e) {
                $this->error("Image gen error " . ($i + 1) . ": " . $e->getMessage());
            }
        }
        $this->info("Generated {$savedCount}/{$images} images in storage/app/{$mockDir}");
        if ($savedCount < $images) {
            $this->warn("Check above for failures.");
        }

        // Web access reminder
        if (!file_exists(public_path('storage'))) {
            $this->warn("Run 'php artisan storage:link' for http://localhost/hipster/public/storage/mock_images/");
        }
    }
}