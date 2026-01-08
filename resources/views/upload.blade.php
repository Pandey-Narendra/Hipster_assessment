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
        #product-search-results { 
            max-height: 300px; 
            overflow-y: auto; 
            background: white; 
            border: 1px solid #ddd; 
            border-top: none;
            z-index: 1000; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .search-result-item {
            padding: 12px 16px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
        }
        .search-result-item:hover {
            background-color: #f0f8ff;
        }
        .search-result-item:last-child {
            border-bottom: none;
        }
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
                        <label for="csv_file" class="form-label">Select CSV File (SKU, Name, optional image_url)</label>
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
                <!-- Product Selection -->
                <div class="mb-4">
                    <label class="form-label">Select Product for Images</label>
                    <div class="position-relative">
                        <input type="text" class="form-control" id="product-search" placeholder="Search by SKU or Name..." autocomplete="off">
                        <div id="product-search-results" class="position-absolute w-100" style="display:none; top: 100%; left: 0;"></div>
                    </div>

                    <select id="product-select" class="form-select mt-3">
                        <option value="">No Product Selected</option>
                    </select>

                    <p class="mt-3 text-muted">
                        Selected Product: <strong id="selected-product-name">None</strong>
                    </p>
                </div>

                <!-- Dropzone -->
                <form action="/upload/chunk" class="dropzone" id="image-dropzone"></form>

                <div id="image-status" class="alert mt-3" style="display: none;"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/dropzone@5/dist/min/dropzone.min.js"></script>
    <script>
        // CSV Import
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

        // === PRODUCT SEARCH & SELECTION ===
        const productSearchInput = document.getElementById('product-search');
        const productSearchResults = document.getElementById('product-search-results');
        const productSelect = document.getElementById('product-select');
        const selectedProductName = document.getElementById('selected-product-name');

        // Load latest 10 products on startup
        async function loadLatestProducts() {
            try {
                const response = await fetch('/api/products/latest');
                const products = await response.json();

                productSelect.innerHTML = '<option value="">No Product Selected</option>';
                products.forEach(p => {
                    const opt = new Option(`${p.sku} - ${p.name}`, p.id);
                    productSelect.add(opt);
                });
            } catch (err) {
                console.error('Failed to load latest products:', err);
            }
        }

        // Live search
        productSearchInput.addEventListener('input', async function() {
            const query = this.value.trim();
            if (query.length < 2) {
                productSearchResults.style.display = 'none';
                return;
            }

            try {
                const response = await fetch(`/api/products/search?q=${encodeURIComponent(query)}`);
                const products = await response.json();

                productSearchResults.innerHTML = '';
                if (products.length === 0) {
                    productSearchResults.innerHTML = '<div class="p-3 text-muted text-center">No products found</div>';
                } else {
                    products.forEach(p => {
                        const item = document.createElement('div');
                        item.className = 'search-result-item';
                        item.textContent = `${p.sku} - ${p.name}`;
                        item.onclick = () => {
                            // Dynamically add option if not already present
                            if (!Array.from(productSelect.options).some(opt => opt.value == p.id)) {
                                const newOpt = new Option(`${p.sku} - ${p.name}`, p.id);
                                productSelect.add(newOpt);
                            }
                            productSelect.value = p.id;
                            selectedProductName.textContent = `${p.sku} - ${p.name}`;
                            productSearchInput.value = '';
                            productSearchResults.style.display = 'none';

                            // Clear any pending uploads when product changes
                            if (myDropzone) {
                                myDropzone.removeAllFiles(true);
                                showImageStatus('info', 'Product changed — all pending uploads cleared.');
                            }
                        };
                        productSearchResults.appendChild(item);
                    });
                }
                productSearchResults.style.display = 'block';
            } catch (err) {
                console.error('Search error:', err);
            }
        });

        // Hide search results when clicking outside
        document.addEventListener('click', (e) => {
            if (!productSearchInput.contains(e.target) && !productSearchResults.contains(e.target)) {
                productSearchResults.style.display = 'none';
            }
        });

        // When select dropdown changes
        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            selectedProductName.textContent = selectedOption.text || 'None';

            if (myDropzone) {
                myDropzone.removeAllFiles(true);
                if (this.value) {
                    showImageStatus('info', 'Product changed — all pending uploads cleared.');
                }
            }
        });

        loadLatestProducts();

        // === DROPZONE CONFIGURATION ===
        let myDropzone = null;

        Dropzone.options.imageDropzone = {
            url: '/upload/chunk',
            method: 'post',
            chunking: true,
            forceChunking: true,
            chunkSize: 2000000, // 2MB chunks
            retryChunks: true,
            retryChunksLimit: 5,
            parallelChunkUploads: false,
            acceptedFiles: 'image/*',
            autoProcessQueue: false,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            dictDefaultMessage: 'Drag & Drop Images Here or Click<br><small>Chunked & resumable upload</small>',

            params: function(files, xhr, chunk) {
                if (chunk) {
                    return {
                        upload_id: chunk.file.upload.uploadUUID,
                        dzchunkindex: chunk.index
                    };
                }
                return {};
            },

            init: function() {
                myDropzone = this;

                // When file is added → initiate upload (product_id can be null here)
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
                                checksum: checksum,
                                product_id: null  // Will be updated in complete if needed
                            })
                        });

                        if (!response.ok) {
                            const err = await response.json().catch(() => ({ message: 'Server error' }));
                            throw new Error(err.message || 'Failed to initialize');
                        }

                        const data = await response.json();
                        file.upload.uploadUUID = data.upload_id;

                        myDropzone.processFile(file);

                    } catch (error) {
                        console.error('Initiate failed:', error);
                        myDropzone.removeFile(file);
                        showImageStatus('error', 'Upload failed to start: ' + error.message);
                    }
                });

                // After ALL chunks of ALL files are uploaded → finalize each file
                this.on("queuecomplete", function() {
                    const files = this.getAcceptedFiles();

                    files.forEach(async function(file) {
                        if (!file.upload?.uploadUUID) return;

                        // Read the CURRENT selected product at completion time
                        const currentProductId = document.getElementById('product-select').value || null;

                        try {
                            const response = await fetch('/upload/complete', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                                },
                                body: JSON.stringify({
                                    upload_id: file.upload.uploadUUID,
                                    total_chunks: Math.ceil(file.size / myDropzone.options.chunkSize),
                                    product_id: currentProductId  // ← Correct product ID guaranteed
                                })
                            });

                            const result = await response.json();

                            if (response.ok) {
                                showImageStatus('success', `"${file.name}" uploaded! Generating variants...`);
                            } else {
                                showImageStatus('error', `"${file.name}": ${result.error || 'Failed to finalize'}`);
                            }
                        } catch (err) {
                            showImageStatus('error', `"${file.name}": Network error during finalization`);
                        }
                    });
                });

                this.on("error", function(file, message) {
                    const msg = typeof message === 'string' ? message : JSON.stringify(message);
                    showImageStatus('error', `Upload error: ${msg}`);
                });
            }
        };

        function showImageStatus(type, message) {
            const el = document.getElementById('image-status');
            el.style.display = 'block';
            el.className = `alert alert-${type === 'info' ? 'info' : type === 'success' ? 'success' : 'danger'}`;
            el.textContent = message;

            if (type !== 'error') {
                setTimeout(() => { el.style.display = 'none'; }, 8000);
            }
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