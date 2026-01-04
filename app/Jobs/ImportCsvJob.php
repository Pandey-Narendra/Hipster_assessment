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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
        // THIS IS THE KEY LINE
        $fullPath = storage_path('app/' . $this->relativePath);

        Log::info('ImportCsvJob started', ['relative' => $this->relativePath, 'full' => $fullPath]);

        if (!file_exists($fullPath)) {
            Log::error('CSV file not found during import', [
                'relative' => $this->relativePath,
                'full' => $fullPath
            ]);
            return; // or throw exception
        }

        $importer = new CsvImporter();
        $result = $importer->import($fullPath); // ← Pass full path here

        $validData = $result['validData'];
        $summary = $result['summary'];

        $imported = 0;
        $updated = 0;

        DB::transaction(function () use ($validData, &$imported, &$updated) {
            $upsertData = $validData->map(function ($row) {
                return [
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            });

            $upsertData->chunk(1000)->each(function ($batch) use (&$imported, &$updated) {
                $batchArray = $batch->toArray(); // ← This fixes it

                $skus = array_column($batchArray, 'sku');
                $existingCount = Product::whereIn('sku', $skus)->count();

                $updated += $existingCount;
                $imported += count($batchArray) - $existingCount;

                Product::upsert($batchArray, ['sku'], ['name', 'updated_at']);
            });
        });

        $summary['imported'] = $imported;
        $summary['updated'] = $updated;

        ImportLog::create($summary);

        Log::info('ImportCsvJob completed', $summary);
    }
}