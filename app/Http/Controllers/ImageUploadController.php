<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use App\Jobs\ProcessImageJob;
use Illuminate\Support\Facades\Log;

class ImageUploadController extends Controller
{
    public function initiate(Request $request)
    {
        $request->validate([
            'filename' => 'required|string|max:255',
            'total_chunks' => 'required|integer|min:1',
            'checksum' => 'required|string|size:64', // SHA-256 hex = 64 chars
        ]);

        $upload = Upload::create([
            'filename' => $request->filename,
            'chunks_completed' => 0,
            'checksum' => $request->checksum,
        ]);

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
        $chunkIndex = $request->dzchunkindex;
        $chunkPath = "chunks/{$upload->id}/chunk_{$chunkIndex}";

        $request->file('file')->storeAs('', $chunkPath);

        if ($upload->chunks_completed < $chunkIndex + 1) {
            $upload->chunks_completed = $chunkIndex + 1;
            $upload->save();
        }

        return response()->json(['message' => 'Chunk uploaded successfully']);
    }

    public function complete(Request $request)
    {

        // return response()->json([
        //     'message' => 'reached controller'
        // ]);


        $request->validate([
            'upload_id' => 'required|exists:uploads,id',
            'total_chunks' => 'required|integer|min:1',
        ]);

        // return response()->json([
        //     'message' => 'reached controller'
        // ]);

        $upload = Upload::findOrFail($request->upload_id);

        // return response()->json([
        //     'message' => 'reached controller',
        //     '$upload' => $upload
        // ]);

        if ($upload->chunks_completed < $request->total_chunks) {
            return response()->json(['error' => 'Missing chunks'], 400);
        }

        $mergedPath = "uploads/{$upload->filename}";
        $mergedFilePath = Storage::path($mergedPath);

        // return response()->json([
        //     'message' => 'reached controller',
        //     '$upload' => $upload,
        //     '$mergedPath'=> $mergedPath,
        //     '$mergedFilePath'=>  $mergedFilePath
        // ]);
        
        $handle = fopen($mergedFilePath, 'wb');
        // return response()->json([
        //     'message' => 'reached controller wb',
        // ]);
        for ($i = 0; $i < $request->total_chunks; $i++) {
            $chunkPath = "chunks/{$upload->id}/chunk_{$i}";
            fwrite($handle, Storage::get($chunkPath));
            
            Log::info('chunk complete', [
                '$chunkPath' => $chunkPath,
                'mergedFilePath' => $mergedFilePath,
                'chunk' => $i
            ]);

        }
        fclose($handle);

        // return response()->json([
        //     'message' => 'reached controller chunks created',
        // ]);
        

        $calculatedChecksum = hash_file('sha256', $mergedFilePath);
        // return response()->json([
        //     'message' => 'reached controller calculatedChecksum',
        //     '$calculatedChecksum' => $calculatedChecksum,
        //     '$upload->checksum' => $upload->checksum
        // ]);

        if ($calculatedChecksum !== $upload->checksum) {
            Storage::delete($mergedPath);
            Storage::deleteDirectory("chunks/{$upload->id}");
            return response()->json(['error' => 'Checksum mismatch — file corrupted'], 400);
        }

        // return response()->json([
        //     'message' => 'reached controller calculatedChecksum',
        // ]);
        

        $upload->update(['path' => $mergedPath]);
        
        // return response()->json([
        //     'message' => 'reached controller upload path update',
        // ]);

        Storage::deleteDirectory("chunks/{$upload->id}");

        // return response()->json([
        //     'message' => 'reached controller chunks deleteDirectory',
        // ]);


        ProcessImageJob::dispatch($upload);

        return response()->json([
            'message' => 'Upload successful! Processing variants...',
            'upload_id' => $upload->id
        ]);
    }

    public function setPrimaryImage(Request $request, $productId)
    {
        // Future: link image to product
        return response()->json(['message' => 'Feature coming soon']);
    }
}