# Hipster Import Dashboard - README

A modern, robust Laravel application for **bulk product imports via CSV** and **large, resumable image uploads** with automatic variant generation. Designed for handling 10,000+ rows and hundreds of images safely and efficiently.


## UI Overview
<img src="public/UI/image.png" alt="Dashboard Part 1" width="45%" />
<img src="public/UI/image1.png" alt="Dashboard Part 2" width="45%" />



## Features

- **Bulk CSV Product Import**
  - Upsert products by SKU (create new or update existing)
  - Optional remote image download from `image_url` column
  - Full import summary: total rows, imported, updated, invalid, duplicates, errors
  - Queue-based processing (no timeouts on large files)

- **Chunked & Resumable Image Upload**
  - Drag-and-drop interface with Dropzone.js
  - Supports multi-GB images via chunking
  - Client + server SHA-256 checksum validation
  - Automatic resume on network failure or page refresh
  - Corruption protection (checksum mismatch → reject)

- **Image Processing**
  - Automatically generates 3 variants: 256px, 512px, 1024px
  - Preserves aspect ratio, prevents upscaling
  - Queue-based with Intervention Image
  - 1024px variant automatically set as primary

- **Idempotency & Safety**
  - Same image (by checksum) reused across uploads and imports
  - Re-processing same data = safe no-op
  - Duplicate SKUs detected across entire CSV

- **Mock Data Generation**
  - Built-in Artisan command to generate large test datasets
  - Realistic product names, SKUs, and placeholder images

## Project Flow Overview

### CSV Import Flow

User uploads CSV → ImportController@import
├── Saves file permanently
├── Dispatches ImportCsvJob (queued)
├── Validates rows (sku, name required)
├── Detects duplicates across full file
├── Upserts products in batches
├── For each valid image_url:
│   ├── Downloads image
│   ├── Computes SHA-256 checksum
│   ├── Reuses existing Upload if checksum matches
│   ├── Saves new Upload + dispatches ProcessImageJob
└── Logs full summary to ImportLog


### Manual Image Upload Flow

User drags image(s) → Dropzone
├── Client computes SHA-256 checksum
├── POST /upload/initiate → creates/resumes Upload record
├── Chunks sent → /upload/chunk → stored temporarily
├── All chunks complete → /upload/complete
├── Merges chunks
├── Validates checksum
├── Deletes chunks
└── Dispatches ProcessImageJob → generates variants + sets primary




## File Structure & Key Responsibilities

### Routes (`routes/web.php`)
- `/` → Main dashboard (upload.blade.php)
- `/import` → CSV upload endpoint
- `/import/summary/{id}` → View import log
- `/upload/initiate|chunk|complete` → Chunked upload flow
- `/product/{id}/set-primary-image` → Manual primary assignment

### Controllers
- `ImportController.php` → CSV handling + queue job dispatch
- `ImageUploadController.php` → Full chunked upload lifecycle

### Jobs
- `ImportCsvJob.php` → Full CSV processing + image downloading
- `ProcessImageJob.php` → Variant generation + primary image logic

### Services
- `CsvImporter.php` → Streaming CSV validation + duplicate detection

### Models
- `Product.php` → SKU, name; manages primary image via `setPrimaryImage()`
- `Upload.php` → Tracks original file + checksum + chunks
- `Image.php` → One record per variant size
- `ImportLog.php` → Stores import results + errors

### Artisan Command
- `app/Console/Commands/GenerateMockData.php`
  - Generates large mock CSV with valid `image_url`s
  - Creates colorful placeholder images (1024×1024)
  - Perfect for load testing

### Views
- `resources/views/upload.blade.php` → Clean dashboard with CSV form + Dropzone

## Setup Instructions

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan queue:work   # Required for background processing


Generating Mock Data (Highly Recommended for Testing)
    This project includes a powerful command to generate realistic large-scale test data:

    php artisan generate:mock-data --rows=10000 --images=100

    Options:

    --rows=10000 → Number of product rows in CSV (default: 10000)
    --images=100 → Number of unique placeholder images to generate (default: 100)

Testing

Unit test included: tests/Unit/ProductUpsertTest.php
    Validates core upsert behavior