<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use App\Jobs\ProcessImageJob;
use Illuminate\Support\Facades\Log;
use App\Models\Image;
use App\Models\Product;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ImageUploadController extends Controller
{
    public function initiate(Request $request)
    {
        try {
            $request->validate([
                'filename' => 'required|string|max:255',
                'total_chunks' => 'required|integer|min:1',
                'checksum' => 'required|string|size:64',
                'product_id' => 'nullable|exists:products,id',
            ]);

            $existing = Upload::where('filename', $request->filename)
                ->where('checksum', $request->checksum)
                ->whereNull('path') // Incomplete upload
                ->first();

            if ($existing) {
                // Resume existing upload
                if ($request->filled('product_id')) {
                    $existing->update(['product_id' => $request->product_id]);
                }
                return response()->json(['upload_id' => $existing->id]);
            }

            $upload = Upload::create([
                'filename' => $request->filename,
                'total_chunks' => $request->total_chunks,
                'chunks_completed' => 0,
                'checksum' => $request->checksum,
                'product_id' => $request->product_id ?? null,
            ]);

            // Create chunks directory - handle failure
            if (!Storage::makeDirectory("chunks/{$upload->id}")) {
                // If failed, delete the upload record to avoid orphan
                $upload->delete();
                Log::error('Failed to create chunks directory', ['upload_id' => $upload->id]);
                return response()->json(['error' => 'Server storage error. Please try again.'], 500);
            }

            return response()->json(['upload_id' => $upload->id]);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Invalid request data.', 'details' => $e->errors()], 422);
        } catch (QueryException $e) {
            Log::error('Database error in upload initiate', ['exception' => $e->getMessage()]);
            return response()->json(['error' => 'Database error. Please try again later.'], 500);
        } catch (Exception $e) {
            Log::error('Unexpected error in upload initiate', ['exception' => $e]);
            return response()->json(['error' => 'An unexpected error occurred.'], 500);
        }
    }

    public function uploadChunk(Request $request)
    {
        try {
            $request->validate([
                'upload_id' => 'required|integer|exists:uploads,id',
                'dzchunkindex' => 'required|integer|min:0',
                // 'file' => 'required|file|mimes:jpeg,jpg,png,gif,webp,svg|max:51200', // 50MB max per chunk
            ]);

            $upload = Upload::findOrFail($request->upload_id);
            $chunkIndex = $request->dzchunkindex;
            $chunkPath = "chunks/{$upload->id}/chunk_{$chunkIndex}";

            // Store chunk
            $stored = $request->file('file')->storeAs('', $chunkPath);

            if (!$stored) {
                return response()->json(['error' => 'Failed to save chunk. Disk full or permission issue.'], 500);
            }

            // Update progress only if this is a new highest chunk
            if ($upload->chunks_completed < $chunkIndex + 1) {
                $upload->chunks_completed = $chunkIndex + 1;
                $upload->save();
            }

            return response()->json(['message' => 'Chunk uploaded successfully']);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Invalid chunk data.', 'details' => $e->errors()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Upload session not found or expired.'], 404);
        } catch (Exception $e) {
            Log::error('Error uploading chunk', ['upload_id' => $request->upload_id, 'exception' => $e]);
            return response()->json(['error' => 'Failed to process chunk.'], 500);
        }
    }

    public function complete(Request $request)
    {
        try {
            $request->validate([
                'upload_id' => 'required|integer|exists:uploads,id',
                'total_chunks' => 'required|integer|min:1',
                'product_id' => 'nullable|exists:products,id',
            ]);

            $upload = Upload::lockForUpdate()->findOrFail($request->upload_id);

            // Critical check: are all chunks present?
            if ($upload->chunks_completed < $request->total_chunks) {
                return response()->json([
                    'error' => 'Upload incomplete',
                    'missing_chunks' => $request->total_chunks - $upload->chunks_completed,
                    'completed' => $upload->chunks_completed,
                    'expected' => $request->total_chunks
                ], 400);
            }

            $mergedPath = "uploads/{$upload->filename}";
            $mergedFilePath = Storage::path($mergedPath);

            // Ensure uploads directory exists
            if (!Storage::exists('uploads')) {
                Storage::makeDirectory('uploads');
            }

            $handle = fopen($mergedFilePath, 'wb');
            if (!$handle) {
                return response()->json(['error' => 'Cannot create file on server. Permission or disk issue.'], 500);
            }

            $allChunksExist = true;
            for ($i = 0; $i < $request->total_chunks; $i++) {
                $chunkPath = "chunks/{$upload->id}/chunk_{$i}";
                if (!Storage::exists($chunkPath)) {
                    $allChunksExist = false;
                    Log::warning('Missing chunk during merge', ['upload_id' => $upload->id, 'chunk' => $i]);
                    break;
                }
                fwrite($handle, Storage::get($chunkPath));
            }
            fclose($handle);

            if (!$allChunksExist) {
                Storage::delete($mergedPath);
                return response()->json(['error' => 'One or more chunks are missing. Please re-upload.'], 400);
            }

            // Validate checksum
            $calculatedChecksum = hash_file('sha256', $mergedFilePath);
            if ($calculatedChecksum !== $upload->checksum) {
                Storage::delete($mergedPath);
                Storage::deleteDirectory("chunks/{$upload->id}");
                Log::warning('Checksum mismatch on upload completion', [
                    'upload_id' => $upload->id,
                    'expected' => $upload->checksum,
                    'got' => $calculatedChecksum
                ]);
                return response()->json(['error' => 'File corrupted during upload. Please try again.'], 400);
            }

            // All good — finalize
            $upload->update([
                'path' => $mergedPath,
                'product_id' => $request->product_id ?? $upload->product_id,
            ]);

            // Clean up chunks
            Storage::deleteDirectory("chunks/{$upload->id}");

            // Dispatch image processing job
            try {
                ProcessImageJob::dispatch($upload);
            } catch (Exception $e) {
                Log::error('Failed to dispatch ProcessImageJob', [
                    'upload_id' => $upload->id,
                    'exception' => $e->getMessage()
                ]);
                // Don't fail the upload — job can be retried via queue
            }

            return response()->json([
                'message' => 'Upload successful! Generating image variants in background...',
                'upload_id' => $upload->id
            ]);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Invalid completion data.', 'details' => $e->errors()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Upload session not found.'], 404);
        } catch (Exception $e) {
            Log::critical('Critical error in upload complete', [
                'upload_id' => $request->upload_id ?? 'unknown',
                'exception' => $e
            ]);
            return response()->json(['error' => 'Upload failed due to server error. Please try again.'], 500);
        }
    }

    public function setPrimaryImage(Request $request, $productId)
    {
        try {
            $request->validate([
                'image_id' => 'required|integer|exists:images,id',
            ]);

            $product = Product::findOrFail($productId);
            $image = Image::findOrFail($request->image_id);

            // Optional: ensure image belongs to this product or is unattached
            // Remove if you allow any image to be set

            $product->setPrimaryImage($request->image_id);

            return response()->json(['message' => 'Primary image set successfully']);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Invalid image ID.'], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Product or image not found.'], 404);
        } catch (Exception $e) {
            Log::error('Error setting primary image', ['exception' => $e]);
            return response()->json(['error' => 'Failed to set primary image.'], 500);
        }
    }
}