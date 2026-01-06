<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Jobs\ImportCsvJob;
use App\Models\ImportLog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Exception;

class ImportController extends Controller
{
    public function import(Request $request)
    {
        try {
            // Validate file type and presence
            $request->validate([
                'csv_file' => 'required|file|mimes:csv,txt|max:51200', // Max 50MB, adjust as needed
            ]);

            $uploadedFile = $request->file('csv_file');

            // Generate unique safe filename
            $filename = $uploadedFile->hashName(); // Random hash + original extension
            $relativePath = "csv_uploads/{$filename}";
            $fullPath = storage_path('app/' . $relativePath);

            // Ensure directory exists
            try {
                File::ensureDirectoryExists(dirname($fullPath), 0755, true);
            } catch (Exception $e) {
                Log::error('Failed to create CSV upload directory', [
                    'path' => dirname($fullPath),
                    'exception' => $e->getMessage()
                ]);
                return response()->json([
                    'error' => 'Server storage error. Cannot create upload directory.'
                ], 500);
            }

            // Move file from temp to permanent storage
            if (!copy($uploadedFile->getRealPath(), $fullPath)) {
                Log::error('Failed to copy uploaded CSV to permanent storage', [
                    'temp' => $uploadedFile->getRealPath(),
                    'dest' => $fullPath,
                    'size' => $uploadedFile->getSize()
                ]);
                return response()->json([
                    'error' => 'Failed to save uploaded file. Please try again.'
                ], 500);
            }

            // Optional: verify file was actually written
            if (!file_exists($fullPath) || filesize($fullPath) === 0) {
                Log::error('CSV file saved but empty or missing', ['path' => $fullPath]);
                @unlink($fullPath); // Clean up
                return response()->json([
                    'error' => 'Uploaded file is empty or corrupted.'
                ], 500);
            }

            Log::info('CSV uploaded and saved successfully', [
                'original_name' => $uploadedFile->getClientOriginalName(),
                'relative_path' => $relativePath,
                'full_path' => $fullPath,
                'size_bytes' => filesize($fullPath)
            ]);

            // Dispatch job to queue
            try {
                ImportCsvJob::dispatch($relativePath);
            } catch (Exception $e) {
                Log::critical('Failed to dispatch ImportCsvJob', [
                    'path' => $relativePath,
                    'exception' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                // Clean up uploaded file to avoid orphan
                @unlink($fullPath);
                return response()->json([
                    'error' => 'Import failed to queue. Please try again later.'
                ], 500);
            }

            return response()->json([
                'message' => 'Import queued successfully. Processing in background...'
            ], 200);

        } catch (ValidationException $e) {
            // Handle file validation errors (wrong type, too big, missing)
            return response()->json([
                'error' => 'Invalid file.',
                'details' => $e->errors()
            ], 422);

        } catch (Exception $e) {
            Log::critical('Unexpected error in CSV import', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);

            return response()->json([
                'error' => 'An unexpected error occurred. Please try again later.'
            ], 500);
        }
    }

    public function summary($id)
    {
        try {
            $log = ImportLog::findOrFail($id);

            return response()->json([
                'id' => $log->id,
                'total_rows' => $log->total_rows,
                'imported' => $log->imported,
                'updated' => $log->updated,
                'invalid' => $log->invalid,
                'duplicates' => $log->duplicates,
                'errors' => $log->errors ?? [],
                'created_at' => $log->created_at->toDateTimeString(),
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Import log not found or processing still in progress.'
            ], 404);

        } catch (Exception $e) {
            Log::error('Error retrieving import summary', [
                'id' => $id,
                'exception' => $e->getMessage()
            ]);

            return response()->json([
                'error' => 'Failed to retrieve import summary.'
            ], 500);
        }
    }
}