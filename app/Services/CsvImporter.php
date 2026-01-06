<?php

namespace App\Services;

use League\Csv\Reader;
use League\Csv\Exception as CsvException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Exception;

class CsvImporter
{
    protected $requiredColumns = ['sku', 'name'];

    public function import(string $filePath): array
    {
        $summary = [
            'total_rows' => 0,
            'invalid' => 0,
            'duplicates' => 0,
            'errors' => [],
        ];

        $validData = new Collection();
        $seenSkus = new Collection();

        try {
            // === 1. Basic file validation ===
            if (!file_exists($filePath)) {
                Log::error('CSV file not found for import', ['path' => $filePath]);
                $summary['errors'][] = 'CSV file not found on server.';
                return ['validData' => $validData, 'summary' => $summary];
            }

            if (!is_readable($filePath)) {
                Log::error('CSV file not readable', ['path' => $filePath]);
                $summary['errors'][] = 'CSV file is not readable (permission issue).';
                return ['validData' => $validData, 'summary' => $summary];
            }

            if (filesize($filePath) === 0) {
                Log::warning('Empty CSV file uploaded', ['path' => $filePath]);
                $summary['errors'][] = 'Uploaded CSV file is empty.';
                return ['validData' => $validData, 'summary' => $summary];
            }

            // === 2. Create CSV reader with robust settings ===
            try {
                $reader = Reader::createFromPath($filePath, 'r');

                // Handle BOM and encoding issues
                $reader->setHeaderOffset(0);

                // Optional: detect delimiter if needed (comma is default)
                // $reader->detectDelimiter(3); // Uncomment if CSVs may use ; or \t

            } catch (CsvException $e) {
                Log::error('Failed to create CSV reader', [
                    'path' => $filePath,
                    'exception' => $e->getMessage()
                ]);
                $summary['errors'][] = 'Invalid or corrupted CSV file format.';
                return ['validData' => $validData, 'summary' => $summary];
            }

            // === 3. Validate headers ===
            $headers = $reader->getHeader();
            if (empty($headers)) {
                $summary['errors'][] = 'CSV has no header row or is malformed.';
                return ['validData' => $validData, 'summary' => $summary];
            }

            // Optional: normalize headers (lowercase, trim) if needed
            // $headers = array_map('trim', array_map('strtolower', $headers));

            // === 4. Process records in chunks ===
            $chunkSize = 1000;
            $chunk = [];
            $rowOffset = 0; // For accurate row numbering (header = row 1)

            try {
                foreach ($reader->getRecords() as $record) {
                    $rowOffset++;
                    $summary['total_rows']++;

                    $chunk[] = [
                        'data' => $record,
                        'row_number' => $rowOffset + 1, // +1 because header is row 1, data starts at row 2
                    ];

                    if (count($chunk) >= $chunkSize) {
                        $this->processAndMergeChunk($chunk, $seenSkus, $validData, $summary);
                        $chunk = [];
                    }
                }

                // Process remaining rows
                if (!empty($chunk)) {
                    $this->processAndMergeChunk($chunk, $seenSkus, $validData, $summary);
                }

            } catch (CsvException $e) {
                Log::error('Error reading CSV records', [
                    'path' => $filePath,
                    'exception' => $e->getMessage()
                ]);
                $summary['errors'][] = 'Error reading CSV content: ' . $e->getMessage();
            } catch (Exception $e) {
                Log::error('Unexpected error during CSV iteration', [
                    'path' => $filePath,
                    'exception' => $e->getMessage()
                ]);
                $summary['errors'][] = 'Unexpected error processing CSV rows.';
            }

        } catch (Exception $e) {
            Log::critical('Critical failure in CsvImporter', [
                'path' => $filePath,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            $summary['errors'][] = 'Critical error processing CSV file.';
        }

        // Final summary
        $summary['invalid'] = $summary['invalid'] ?? 0;
        $summary['duplicates'] = $summary['duplicates'] ?? 0;

        Log::info('CsvImporter completed', [
            'file' => $filePath,
            'total_rows' => $summary['total_rows'],
            'valid' => $validData->count(),
            'invalid' => $summary['invalid'],
            'duplicates' => $summary['duplicates'],
            'errors_count' => count($summary['errors'])
        ]);

        return [
            'validData' => $validData,
            'summary' => $summary,
        ];
    }

    /**
     * Process a chunk and merge results into main collections
     */
    private function processAndMergeChunk(array $chunk, Collection &$seenSkus, Collection &$validData, array &$summary): void
    {
        [
            $processedChunk,
            $chunkInvalid,
            $chunkDuplicates,
            $chunkErrors
        ] = $this->processChunk($chunk, $seenSkus);

        $validData = $validData->merge($processedChunk);

        $summary['invalid'] += $chunkInvalid;
        $summary['duplicates'] += $chunkDuplicates;
        $summary['errors'] = array_merge($summary['errors'], $chunkErrors);
    }

    /**
     * Process a single chunk — isolated for safety
     */
    protected function processChunk(array $chunk, Collection &$seenSkus): array
    {
        $processed = [];
        $invalidCount = 0;
        $duplicatesCount = 0;
        $errors = [];

        foreach ($chunk as $item) {
            $row = $item['data'] ?? [];
            $rowNumber = $item['row_number'] ?? 'unknown';

            // Ensure row is array
            if (!is_array($row)) {
                $invalidCount++;
                $errors[] = "Row {$rowNumber}: Invalid row data (not an array)";
                continue;
            }

            // Check required columns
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

            // Duplicate check (within this import only)
            if ($seenSkus->contains($sku)) {
                $duplicatesCount++;
                $errors[] = "Row {$rowNumber}: Duplicate SKU in file: {$sku}";
                continue;
            }

            $seenSkus->push($sku);

            // Handle optional image_url safely
            $row['image_url'] = trim($row['image_url'] ?? '');
            if (!empty($row['image_url']) && !filter_var($row['image_url'], FILTER_VALIDATE_URL)) {
                $errors[] = "Row {$rowNumber}: Invalid image_url (not a valid URL): {$row['image_url']}";
                $row['image_url'] = ''; // Normalize to empty
            }

            $processed[] = $row;
        }

        return [$processed, $invalidCount, $duplicatesCount, $errors];
    }
}