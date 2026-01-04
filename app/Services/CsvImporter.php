<?php

namespace App\Services;

use League\Csv\Reader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class CsvImporter
{
    protected $requiredColumns = ['sku', 'name']; // Add more if needed later (e.g. 'image_url')

    public function import(string $filePath): array
    {
        $reader = Reader::createFromPath($filePath, 'r');
        $reader->setHeaderOffset(0); // First row is header

        $totalRows = 0;
        $invalid = 0;
        $duplicates = 0;
        $seenSkus = new Collection();
        $validData = new Collection();
        $errors = [];

        $chunkSize = 1000;
        $chunk = [];

        foreach ($reader->getRecords() as $offset => $record) {
            $totalRows++;
            $chunk[] = ['data' => $record, 'row_number' => $offset + 2]; // +2 because header + 1-based

            if (count($chunk) >= $chunkSize) {
                [$processedChunk, $chunkInvalid, $chunkDuplicates, $chunkErrors] = $this->processChunk($chunk, $seenSkus);
                $validData = $validData->merge($processedChunk);
                $invalid += $chunkInvalid;
                $duplicates += $chunkDuplicates;
                $errors = array_merge($errors, $chunkErrors);
                $chunk = [];
            }
        }

        // Process any remaining rows
        if (!empty($chunk)) {
            [$processedChunk, $chunkInvalid, $chunkDuplicates, $chunkErrors] = $this->processChunk($chunk, $seenSkus);
            $validData = $validData->merge($processedChunk);
            $invalid += $chunkInvalid;
            $duplicates += $chunkDuplicates;
            $errors = array_merge($errors, $chunkErrors);
        }

        return [
            'validData' => $validData,
            'summary' => [
                'total_rows' => $totalRows,
                'invalid' => $invalid,
                'duplicates' => $duplicates,
                'errors' => $errors,
            ],
        ];
    }

    protected function processChunk(array $chunk, Collection &$seenSkus): array
    {
        $processed = [];
        $invalidCount = 0;
        $duplicatesCount = 0;
        $errors = [];

        foreach ($chunk as $item) {
            $row = $item['data'];
            $rowNumber = $item['row_number'];

            // Check for missing required columns
            $missing = array_diff($this->requiredColumns, array_keys($row));
            if (!empty($missing)) {
                $invalidCount++;
                $errors[] = "Row {$rowNumber}: Missing required columns: " . implode(', ', $missing);
                continue;
            }

            $sku = trim($row['sku'] ?? '');
            if ($sku === '') {
                $invalidCount++;
                $errors[] = "Row {$rowNumber}: SKU is empty";
                continue;
            }

            // Check for duplicate SKU
            if ($seenSkus->contains($sku)) {
                $duplicatesCount++;
                $errors[] = "Row {$rowNumber}: Duplicate SKU: {$sku}";
                continue;
            }

            // Valid row
            $seenSkus->push($sku);
            $processed[] = $row;
        }

        return [$processed, $invalidCount, $duplicatesCount, $errors];
    }
}