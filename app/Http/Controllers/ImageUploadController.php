<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use App\Jobs\ProcessImageJob;

class ImageUploadController extends Controller
{
    public function initiate(Request $request)
    {
        $request->validate([
            'filename' => 'required|string',
            'total_chunks' => 'required|integer|min:1',
            'checksum' => 'required|string', 
        ]);

        $upload = Upload::create([
            'filename' => $request->filename,
            'chunks_completed' => 0,
            'checksum' => $request->checksum,
        ]);

        // Create temp dir for chunks
        Storage::makeDirectory("chunks/{$upload->id}");

        return response()->json(['upload_id' => $upload->id]);
    }

    public function uploadChunk(Request $request)
    {
        $request->validate([
            'upload_id' => 'required|exists:uploads,id',
            'dzchunkindex' => 'required|integer|min:0',
            'file' => 'required|file',
        ]);


        $upload = Upload::findOrFail($request->upload_id);
        $chunkIndex = $request->input('dzchunkindex');
        $chunkPath = "chunks/{$upload->id}/chunk_{$chunkIndex}";

        // Store chunk
        $request->file('chunk')->storeAs('', $chunkPath);

        // Check if this is a re-send; validate hash if needed (optional for extra safety)
        // For now, just overwrite if exists

        // Increment if all chunks not yet complete
        if ($upload->chunks_completed < $chunkIndex + 1) {
            $upload->increment('chunks_completed');
        }

        return response()->json(['message' => 'Chunk uploaded']);
    }

    public function complete(Request $request)
    {
        $request->validate([
            'upload_id' => 'required|exists:uploads,id',
            'total_chunks' => 'required|integer',
        ]);

        $upload = Upload::findOrFail($request->upload_id);

        // Check if all chunks received
        if ($upload->chunks_completed < $request->total_chunks) {
            return response()->json(['error' => 'Missing chunks'], 400);
        }

        // Merge chunks
        $mergedPath = "uploads/{$upload->filename}";
        $mergedFile = Storage::path($mergedPath);
        $handle = fopen($mergedFile, 'wb');

        for ($i = 0; $i < $request->total_chunks; $i++) {
            $chunkPath = "chunks/{$upload->id}/chunk_{$i}";
            $chunkContent = Storage::get($chunkPath);
            fwrite($handle, $chunkContent);
        }
        fclose($handle);

        // Validate checksum
        $calculatedChecksum = hash_file('sha256', $mergedFile);
        if ($calculatedChecksum !== $upload->checksum) {
            Storage::delete($mergedPath);
            Storage::deleteDirectory("chunks/{$upload->id}");
            return response()->json(['error' => 'Checksum mismatch'], 400);
        }

        // Update upload with merged path
        $upload->update(['path' => $mergedPath]);

        // Clean up chunks
        Storage::deleteDirectory("chunks/{$upload->id}");

        // Dispatch processing job
        ProcessImageJob::dispatch($upload);

        return response()->json(['message' => 'Upload complete', 'upload_id' => $upload->id]);
    }

   public function setPrimaryImage(Request $request, $productId)
    {
        $request->validate(['image_id' => 'required|exists:images,id']);

        $product = Product::findOrFail($productId);
        $product->setPrimaryImage($request->image_id);

        return response()->json(['message' => 'Primary image set']);
    }
}