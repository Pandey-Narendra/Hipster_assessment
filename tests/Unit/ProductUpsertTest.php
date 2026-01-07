<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductUpsertTest extends TestCase
{
    use RefreshDatabase;

   #[Test]
    public function it_can_create_new_products_and_update_existing_ones_via_upsert()
    {
        // Data with 2 new SKUs and 1 existing
        $data = [
            ['sku' => 'SKU001', 'name' => 'Product One', 'created_at' => now(), 'updated_at' => now()],
            ['sku' => 'SKU002', 'name' => 'Product Two', 'created_at' => now(), 'updated_at' => now()],
            ['sku' => 'SKU003', 'name' => 'Product Three', 'created_at' => now(), 'updated_at' => now()],
        ];

        Product::upsert($data, ['sku'], ['name', 'updated_at']);

        $this->assertDatabaseCount('products', 3);
        $this->assertDatabaseHas('products', ['sku' => 'SKU001', 'name' => 'Product One']);

        // Modify one existing name
        $data[1]['name'] = 'Updated Product Two';

        // Second upsert → updates SKU002, leaves others unchanged
        Product::upsert($data, ['sku'], ['name', 'updated_at']);

        $this->assertDatabaseCount('products', 3); // No new rows
        $this->assertDatabaseHas('products', ['sku' => 'SKU002', 'name' => 'Updated Product Two']);
        $this->assertDatabaseHas('products', ['sku' => 'SKU001', 'name' => 'Product One']); 
    }
}