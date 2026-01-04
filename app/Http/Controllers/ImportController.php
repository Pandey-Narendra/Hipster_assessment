<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Jobs\ImportCsvJob;
use App\Models\ImportLog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ImportController extends Controller
{
    public function import(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt'
        ]);

        $uploadedFile = $request->file('csv_file');

        // Generate a unique filename
        $filename = $uploadedFile->hashName(); // e.g., AvMLE0bkJuZ2wfgukDhqWj64DHOsHDBTWpNnhELk.csv
        $relativePath = "csv_uploads/{$filename}";

        // Full path where we will permanently store it
        $fullPath = storage_path('app/' . $relativePath);

        // Ensure directory exists
        File::ensureDirectoryExists(dirname($fullPath));

        // Manually copy from PHP's temporary location to permanent storage
        if (!copy($uploadedFile->getRealPath(), $fullPath)) {
            Log::error('Failed to copy uploaded CSV to permanent storage', [
                'temp' => $uploadedFile->getRealPath(),
                'dest' => $fullPath
            ]);
            return response()->json(['error' => 'Failed to save file'], 500);
        }

        Log::info('CSV uploaded and saved permanently', [
            'relative' => $relativePath,
            'full' => $fullPath,
            'size' => filesize($fullPath)
        ]);

        // Now safely dispatch the job
        ImportCsvJob::dispatch($relativePath);

        return response()->json(['message' => 'Import queued successfully']);
    }

    public function summary($id)
    {
        $log = ImportLog::findOrFail($id);
        return response()->json($log);
    }
}