<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Hipster Import Dashboard</title>
    <!-- Bootstrap CSS for better styling -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Dropzone CSS -->
    <link rel="stylesheet" href="https://unpkg.com/dropzone@5/dist/min/dropzone.min.css" type="text/css" />
    <!-- Custom CSS for enhancements -->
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
        
        <!-- CSV Import Section -->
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
                    <button type="submit" class="btn btn-primary w-100" id="csv-submit">Import CSV</button>
                </form>
                <!-- Progress Bar -->
                <div class="progress mt-3" id="csv-progress" style="display: none;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%;"></div>
                </div>
                <!-- Status Messages -->
                <div id="csv-status" class="alert mt-3" style="display: none;"></div>
            </div>
        </div>
        
        <!-- Image Upload Section -->
        <div class="card">
            <div class="card-header bg-success text-white">
                <h4 class="mb-0">Upload Images (Chunked & Resumable)</h4>
            </div>
            <div class="card-body">
                <form action="#" class="dropzone" id="image-dropzone"></form>
                <!-- Status Messages -->
                <div id="image-status" class="alert mt-3" style="display: none;"></div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/dropzone@5/dist/min/dropzone.min.js"></script>
    <script>
        // CSV Import Handling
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

            // console.log('CSV Import JS');

            try {
                const response = await fetch('/import', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                
                // Simulate progress (since job is queued, actual progress might need polling)
                let progress = 0;
                const interval = setInterval(() => {
                    progress += 20;
                    progressFill.style.width = `${progress}%`;
                    progressFill.textContent = `${progress}%`;
                    if (progress >= 100) clearInterval(interval);
                }, 500);

                if (!response.ok) throw new Error('Import failed');
                
                const data = await response.json();
                // console.log('CSV Import JS data', data);

                status.classList.add('alert-success');
                status.textContent = data.message + ' - Check summary later.';
            } catch (error) {

                // console.log('CSV Import JS error', error);
                status.classList.add('alert-danger');
                status.textContent = error.message;
            } finally {
                // console.log('CSV Import JS finally');
                status.style.display = 'block';
                setTimeout(() => progressBar.style.display = 'none', 2000);
            }
        });

        // Enhanced Dropzone for Image Upload
        Dropzone.options.imageDropzone = {
            url: '/upload/chunk',
            headers: {
                'X-CSRF-TOKEN': document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content')
            },
            chunking: true,
            chunkSize: 2000000, // 2MB chunks
            retryChunks: true,
            retryChunksLimit: 3,
            parallelChunkUploads: true,
            acceptedFiles: 'image/*',
            dictDefaultMessage: 'Drag & Drop Images Here or Click to Upload<br>(Supports resumable uploads)',
            init: function() {
                this.on('addedfile', async function(file) {
                    // Initiate upload session
                    try {
                        const initResponse = await fetch('/upload/initiate', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                filename: file.name,
                                total_chunks: Math.ceil(file.size / this.options.chunkSize),
                                // checksum: await calculateMD5(file) // Custom MD5 function below
                                checksum: await calculateChecksum(file)
                            })
                        });

                        console.log('image upload js');
                        
                        const initData = await initResponse.json();
                        console.log('image upload js initData', initData);

                        file.upload.uuid = initData.upload_id;
                    } catch (error) {
                        this.removeFile(file);
                        showImageStatus('error', 'Initiation failed: ' + error.message);
                        console.log('image upload js initData error', error);
                    }
                });

                this.on('sending', function(file, xhr, formData) {
                    formData.append('upload_id', file.upload.uuid);
                    // Dropzone already sends dzchunkindex & file
                });


                this.on('complete', async function(file) {
                    if (file.status !== 'success') return;
                    // Call complete endpoint
                    try {
                        const completeResponse = await fetch('/upload/complete', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                upload_id: file.upload.uuid,
                                total_chunks: file.upload.chunks.length
                            })
                        });
                        const completeData = await completeResponse.json();
                        showImageStatus('success', completeData.message);
                    } catch (error) {
                        showImageStatus('error', 'Completion failed: ' + error.message);
                    }
                });

                this.on('error', function(file, errorMessage) {
                    showImageStatus('error', 'Upload error: ' + errorMessage);
                });
            }
        };

        // Helper: Show status for images
        function showImageStatus(type, message) {
            const status = document.getElementById('image-status');
            status.style.display = 'block';
            status.classList.remove('alert-success', 'alert-danger');
            status.classList.add(type === 'success' ? 'alert-success' : 'alert-danger');
            status.textContent = message;
        }

        // Helper: Calculate MD5 checksum (using File API)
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