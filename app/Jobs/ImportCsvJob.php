<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Services\CsvImporter;
use App\Models\Product;
use App\Models\ImportLog;
use App\Models\Upload;
use App\Jobs\ProcessImageJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Storage;
use Exception;

class ImportCsvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $relativePath;

    public function __construct(string $relativePath)
    {
        $this->relativePath = $relativePath;
    }

    public function handle()
    {
        $fullPath = storage_path('app/' . $this->relativePath);

        Log::info('ImportCsvJob started', [
            'relative_path' => $this->relativePath,
            'full_path' => $fullPath
        ]);

        // === 1. Verify CSV file exists ===
        if (!file_exists($fullPath) || !is_readable($fullPath)) {
            Log::error('CSV file not found or not readable', [
                'path' => $fullPath
            ]);
            return;
        }

        // === 2. Parse CSV safely ===
        try {
            $importer = new CsvImporter();
            $result = $importer->import($fullPath);
        } catch (Exception $e) {
            Log::error('Failed to parse CSV file', [
                'path' => $fullPath,
                'exception' => $e->getMessage()
            ]);
            return;
        }

        $validData = $result['validData'];
        $summary = $result['summary'];

        $imported = 0;
        $updated = 0;

        // === 3. Process in DB transaction with full rollback on failure ===
        try {
            DB::transaction(function () use ($validData, &$imported, &$updated, &$summary) {
                $upsertData = $validData->map(function ($row) {
                    return [
                        'sku' => $row['sku'],
                        'name' => $row['name'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                })->toArray();

                $validDataIndexed = $validData->keyBy('sku');

                // Process in chunks of 1000
                collect($upsertData)->chunk(1000)->each(function ($batch) use (&$imported, &$updated, $validDataIndexed, &$summary) {
                    $batchArray = $batch->toArray();
                    $skus = array_column($batchArray, 'sku');

                    try {
                        $existingCount = Product::whereIn('sku', $skus)->count();
                    } catch (Exception $e) {
                        Log::error('Failed to count existing products', ['exception' => $e]);
                        $existingCount = 0; // Assume none to avoid wrong counts
                    }

                    $updated += $existingCount;
                    $imported += count($batchArray) - $existingCount;

                    try {
                        Product::upsert($batchArray, ['sku'], ['name', 'updated_at']);
                    } catch (Exception $e) {
                        Log::error('Product upsert failed', ['exception' => $e]);
                        $summary['errors'][] = 'Database error during product upsert.';
                        throw $e; // Rollback transaction
                    }

                    // === Process images for this batch ===
                    foreach ($batchArray as $item) {
                        $row = $validDataIndexed[$item['sku']] ?? null;
                        if (!$row || empty($row['image_url'])) {
                            continue;
                        }

                        $product = null;
                        try {
                            $product = Product::where('sku', $row['sku'])->first();
                            if (!$product) {
                                $summary['errors'][] = "Product not found after upsert for SKU: {$row['sku']}";
                                continue;
                            }
                        } catch (Exception $e) {
                            $summary['errors'][] = "Failed to fetch product for SKU {$row['sku']}";
                            continue;
                        }

                        $this->processImageFromUrl($row['image_url'], $product, $summary);
                    }
                });
            });
        } catch (Exception $e) {
            Log::critical('ImportCsvJob transaction failed - rolled back', [
                'path' => $fullPath,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Transaction already rolled back — summary will reflect partial state
        }

        // === Finalize summary ===
        $summary['imported'] = $imported;
        $summary['updated'] = $updated;

        try {
            ImportLog::create($summary);
            Log::info('ImportCsvJob completed successfully', $summary);
        } catch (Exception $e) {
            Log::error('Failed to save ImportLog', ['exception' => $e]);
        }
    }

    /**
     * Process a single image from URL — isolated for clean error handling
     */
    private function processImageFromUrl(string $imageUrl, Product $product, array &$summary): void
    {
        try {
            $baseStorageUrl = url('storage/');
            $imageContent = null;
            $filename = null;

            if (strpos($imageUrl, $baseStorageUrl) === 0) {
                // Local file - read directly from storage
                $localPath = 'public/' . substr($imageUrl, strlen($baseStorageUrl));

                if (!Storage::exists($localPath)) {
                    $summary['errors'][] = "Local image file not found for SKU {$product->sku}: {$localPath}";
                    return;
                }

                $imageContent = Storage::get($localPath);
                $filename = basename($localPath);

                Log::info('Loaded local image for CSV import', [
                    'sku' => $product->sku,
                    'path' => $localPath
                ]);

            } else {
                // Remote download
                $client = new Client([
                    'timeout' => 30,
                    'connect_timeout' => 10,
                    'allow_redirects' => true,
                    'verify' => true, // Change to false in dev if needed
                ]);

                $response = $client->get($imageUrl);

                if ($response->getStatusCode() !== 200) {
                    $summary['errors'][] = "Image HTTP {$response->getStatusCode()} for SKU {$product->sku}";
                    return;
                }

                $imageContent = $response->getBody()->getContents();
                $parsedUrl = parse_url($imageUrl);
                $filename = basename($parsedUrl['path'] ?? '');
                if (empty(pathinfo($filename, PATHINFO_EXTENSION))) {
                    $filename .= '.jpg'; // Default fallback
                }
                if ($filename === '' || $filename === '/') {
                    $filename = 'image_' . uniqid() . '.jpg';
                }
            }

            if (empty($imageContent)) {
                $summary['errors'][] = "Empty image content for SKU {$product->sku}";
                return;
            }

            $checksum = hash('sha256', $imageContent);

            // Check for existing identical image
            $existingUpload = Upload::where('checksum', $checksum)->first();

            // Idempotency: if same image already primary → skip
            if ($existingUpload && $product->primaryImage && $product->primaryImage->upload_id === $existingUpload->id) {
                return;
            }

            $upload = $existingUpload;

            if (!$existingUpload) {
                $uploadPath = "uploads/{$filename}";

                // Save original image
                if (!Storage::put($uploadPath, $imageContent)) {
                    $summary['errors'][] = "Failed to save image file for SKU {$product->sku}";
                    return;
                }

                $upload = Upload::create([
                    'filename' => $filename,
                    'chunks_completed' => 1,
                    'total_chunks' => 1,
                    'checksum' => $checksum,
                    'path' => $uploadPath,
                    'product_id' => $product->id,
                ]);
            } else {
                // Reuse existing — just link to product
                $upload->update(['product_id' => $product->id]);
            }

            // Dispatch variant generation
            try {
                ProcessImageJob::dispatch($upload);
            } catch (Exception $e) {
                Log::error('Failed to dispatch ProcessImageJob from CSV import', [
                    'upload_id' => $upload->id,
                    'exception' => $e->getMessage()
                ]);
                $summary['errors'][] = "Image queued but processing failed for SKU {$product->sku}";
            }

        } catch (ConnectException $e) {
            $summary['errors'][] = "Network error downloading image for SKU {$product->sku}: Connection failed";
            Log::warning('Image download connection failed', ['url' => $imageUrl, 'sku' => $product->sku]);
        } catch (RequestException $e) {
            $msg = $e->getResponse() ? $e->getResponse()->getStatusCode() : 'Unknown';
            $summary['errors'][] = "Image download failed (HTTP {$msg}) for SKU {$product->sku}";
            Log::warning('Image download request failed', ['url' => $imageUrl, 'sku' => $product->sku]);
        } catch (Exception $e) {
            $summary['errors'][] = "Unexpected error processing image for SKU {$product->sku}: " . $e->getMessage();
            Log::error('Unexpected image processing error', [
                'url' => $imageUrl,
                'sku' => $product->sku,
                'exception' => $e
            ]);
        }
    }
}