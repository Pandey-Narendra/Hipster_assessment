<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Hipster Import Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/dropzone@5/dist/min/dropzone.min.css" />
    <style>
        body { background-color: #f8f9fa; }
        .card { border-radius: 15px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .dropzone { border: 2px dashed #007bff; border-radius: 10px; background: #fff; padding: 20px; min-height: 200px; }
        .progress { height: 25px; font-size: 14px; }
        .alert { margin-top: 20px; }
    </style>
</head>
<body>
    <div class="container my-5">
        <h1 class="text-center mb-4">Hipster Import Dashboard</h1>

        <!-- CSV Import Section (unchanged, works perfectly) -->
        <div class="card mb-5">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0">Import CSV File</h4>
            </div>
            <div class="card-body">
                <form id="csv-form" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label for="csv_file" class="form-label">Select CSV File (Products: SKU, Name)</label>
                        <input type="file" class="form-control" id="csv_file" name="csv_file" accept=".csv,.txt" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Import CSV</button>
                </form>
                <div class="progress mt-3" id="csv-progress" style="display: none;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%;">0%</div>
                </div>
                <div id="csv-status" class="alert mt-3" style="display: none;"></div>
            </div>
        </div>

        <!-- Image Upload Section -->
        <div class="card">
            <div class="card-header bg-success text-white">
                <h4 class="mb-0">Upload Images (Chunked & Resumable)</h4>
            </div>
            <div class="card-body">
                <form action="/upload/chunk" class="dropzone" id="image-dropzone"></form>
                <div id="image-status" class="alert mt-3" style="display: none;"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/dropzone@5/dist/min/dropzone.min.js"></script>
    <script>
        // CSV Import (unchanged - working)
        document.getElementById('csv-form').addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const progressBar = document.getElementById('csv-progress');
            const progressFill = progressBar.querySelector('.progress-bar');
            const status = document.getElementById('csv-status');

            progressBar.style.display = 'block';
            status.style.display = 'none';
            progressFill.style.width = '0%';
            progressFill.textContent = '0%';

            try {
                const response = await fetch('/import', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                let progress = 0;
                const interval = setInterval(() => {
                    progress += 20;
                    progressFill.style.width = `${progress}%`;
                    progressFill.textContent = `${progress}%`;
                    if (progress >= 100) clearInterval(interval);
                }, 500);

                if (!response.ok) throw new Error('Import failed');
                const data = await response.json();

                status.classList.add('alert-success');
                status.textContent = data.message + ' - Check summary later.';
            } catch (error) {
                status.classList.add('alert-danger');
                status.textContent = error.message || 'Upload failed';
            } finally {
                status.style.display = 'block';
                setTimeout(() => progressBar.style.display = 'none', 2000);
            }
        });

      Dropzone.options.imageDropzone = {
        url: '/upload/chunk',
        method: 'post',
        chunking: true,
        forceChunking: true,
        chunkSize: 2000000,
        retryChunks: true,
        retryChunksLimit: 5,
        parallelChunkUploads: false,
        acceptedFiles: 'image/*',
        autoProcessQueue: false, // ← THIS IS THE KEY FIX
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        dictDefaultMessage: 'Drag & Drop Images Here or Click<br><small>Chunked & resumable upload</small>',

        params: function(files, xhr, chunk) {
            if (chunk && files[0].upload && files[0].upload.uploadUUID) {
                return {
                    upload_id: files[0].upload.uploadUUID,
                    dzchunkindex: chunk.index
                };
            }
            return {};
        },

        init: function() {
            const myDropzone = this;

            this.on("addedfile", async function(file) {
                try {
                    const checksum = await calculateChecksum(file);
                    const totalChunks = Math.ceil(file.size / myDropzone.options.chunkSize);

                    const response = await fetch('/upload/initiate', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({
                            filename: file.name,
                            total_chunks: totalChunks,
                            checksum: checksum
                        })
                    });

                    if (!response.ok) {
                        const err = await response.json().catch(() => ({ message: 'Server error' }));
                        throw new Error(err.message || 'Failed to initialize');
                    }

                    const data = await response.json();
                    file.upload.uploadUUID = data.upload_id;

                    // NOW start processing this file's chunks
                    myDropzone.processFile(file);

                } catch (error) {
                    console.error('Initiate failed:', error);
                    myDropzone.removeFile(file);
                    showImageStatus('error', 'Upload failed to start: ' + error.message);
                }
            });

            this.on("queuecomplete", async function() {
                const files = this.getAcceptedFiles();
                if (files.length === 0) return;

                const file = files[0];
                const totalChunks = Math.ceil(file.size / this.options.chunkSize);

                console.log('queuecomplete');

                try {
                    const response = await fetch('/upload/complete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({
                            upload_id: file.upload.uploadUUID,
                            total_chunks: totalChunks
                        })
                    });

                    console.log('queuecomplete response'); 

                    const result = await response.json();

                    console.log('queuecomplete response result', result);
                    
                    if (response.ok) {
                        showImageStatus('success', result.message || 'Upload complete! Processing variants...');
                    } else {
                        showImageStatus('error', result.error || 'Failed to finalize');
                    }
                } catch (err) {
                    showImageStatus('error', 'Network error during completion');
                }
            });

            this.on("error", function(file, message, xhr) {
                let msg = typeof message === 'string' ? message : JSON.stringify(message);
                if (xhr?.status === 422) msg = 'Missing upload_id — initiation failed';
                if (xhr?.status === 419) msg = 'CSRF token expired — refresh page';
                showImageStatus('error', 'Upload error: ' + msg);
            });
        }
    };

    function showImageStatus(type, message) {
        const el = document.getElementById('image-status');
        el.style.display = 'block';
        el.className = 'alert alert-' + (type === 'success' ? 'success' : 'danger');
        el.textContent = message;
    }

    async function calculateChecksum(file) {
        const buffer = await file.arrayBuffer();
        const hash = await crypto.subtle.digest('SHA-256', buffer);
        return Array.from(new Uint8Array(hash))
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');
    }
    </script>
</body>
</html>