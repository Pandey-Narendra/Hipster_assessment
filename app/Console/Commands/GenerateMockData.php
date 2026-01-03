<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Faker\Factory as Faker;
use Bezhanov\Faker\Provider\Commerce;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver; // Use GdDriver; assuming now enabled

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

        // Generate placeholder images (fixed for Intervention Image v3 API)
        // Storage::makeDirectory('public/mock_images');
        // $manager = new ImageManager(new Driver()); // Using GD driver
        // for ($i = 0; $i < $images; $i++) {
        //     $color = $faker->hexColor;
        //     $image = $manager->create(800, 600)->fill($color);
        //     // Add text without specifying a font file (uses system default if available)
        //     $image->text('Mock Image ' . ($i + 1), 400, 300, function ($font) {
        //         $font->size(48);
        //         $font->color('#ffffff');
        //         $font->align('center');
        //         $font->valign('middle');
        //     });
        //     $imgPath = 'public/mock_images/image_' . ($i + 1) . '.jpg';
        //     Storage::put($imgPath, (string) $image->toJpeg());
        // }
        // $this->info("Generated {$images} mock images in storage/app/public/mock_images");
    }
}