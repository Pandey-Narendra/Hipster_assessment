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
    protected $description = 'Generate mock CSV with image_url and placeholder images';

    public function handle()
    {
        $rows = max(1, $this->option('rows'));
        $images = max(1, $this->option('images'));

        $faker = Faker::create();
        $faker->addProvider(new Commerce($faker));

        // === Generate CSV with image_url ===
        $csvPath = storage_path('app/mock_products.csv');
        $file = fopen($csvPath, 'w');

        // Headers
        fputcsv($file, ['sku', 'name', 'image_url']);

        // Generate rows
        for ($i = 0; $i < $rows; $i++) {
            $sku = 'SKU' . str_pad($i + 1, 6, '0', STR_PAD_LEFT);
            $name = $faker->productName;

            // Cycle through available images (if fewer images than rows)
            $imageIndex = ($i % $images) + 1;
            $imageUrl = asset('storage/mock_images/image_' . $imageIndex . '.jpg');

            fputcsv($file, [$sku, $name, $imageUrl]);
        }

        fclose($file);
        $this->info("Generated CSV with {$rows} rows (including image_url) at {$csvPath}");

        // === Generate mock images ===
        $mockDir = 'public/mock_images';
        Storage::deleteDirectory($mockDir); // Clean previous
        Storage::makeDirectory($mockDir);

        $manager = new ImageManager(new Driver());
        $savedCount = 0;

        for ($i = 0; $i < $images; $i++) {
            try {
                // Random background color
                $color = $faker->hexColor;

                // Create 1024x1024 image (good for variants)
                $image = $manager->create(1024, 1024)->fill($color);

                // Add centered text
                $image->text('Mock Image #' . ($i + 1), 512, 512, function ($font) {
                    $font->size(72);
                    $font->color('#ffffff');
                    $font->align('center');
                    $font->valign('middle');
                    $font->stroke('#000000', 3); // Outline for visibility
                });

                // Optional: add SKU-like text
                $image->text('Product Sample', 512, 600, function ($font) {
                    $font->size(48);
                    $font->color('#ffffff');
                    $font->align('center');
                    $font->valign('top');
                });

                $imgPath = "{$mockDir}/image_" . ($i + 1) . '.jpg';
                $encoded = $image->toJpeg(90);

                if (Storage::put($imgPath, $encoded)) {
                    $savedCount++;
                } else {
                    $this->error("Failed to save image: {$imgPath}");
                }
            } catch (\Exception $e) {
                $this->error("Image generation failed for #{$i}: " . $e->getMessage());
            }
        }

        $this->info("Generated {$savedCount}/{$images} mock images in storage/app/{$mockDir}");

        // === Final instructions ===
        $this->newLine();
        $this->line('<options=bold>Important:</> Run the following to make images publicly accessible:');
        $this->line('    <info>php artisan storage:link</info>');
        $this->newLine();
        $this->line('After linking, images will be available at:');
        $this->line('    <comment>storage/mock_images/image_1.jpg</comment>');
        $this->newLine();
        $this->info('Mock data ready! Use the generated CSV for import testing.');
        $this->info("Total products: {$rows} | Unique images: {$images} (cycled if rows > images)");

        return 0;
    }
}