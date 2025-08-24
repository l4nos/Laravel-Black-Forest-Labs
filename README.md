# Laravel Black Forest Labs (BFL) Package

[![Latest Version on Packagist](https://img.shields.io/packagist/v/lanos/laravel-bfl.svg?style=flat-square)](https://packagist.org/packages/lanos/laravel-bfl)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/l4nos/Laravel-Black-Forest-Labs/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/l4nos/Laravel-Black-Forest-Labs/actions?query=workflow%3Atests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/l4nos/Laravel-Black-Forest-Labs/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/l4nos/Laravel-Black-Forest-Labs/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/lanos/laravel-bfl.svg?style=flat-square)](https://packagist.org/packages/lanos/laravel-bfl)

A professional Laravel wrapper for Black Forest Labs' FLUX API, providing seamless integration for AI-powered image generation and fine-tuning services.

## Features

- **Multiple Processing Modes**: Manual, synchronous, and queue-based job processing
- **Complete Model Support**: All FLUX models (Pro, Dev, Ultra, Fill, Expand, Canny, Depth)
- **File Storage Integration**: Automatic file downloading and storage with configurable drivers  
- **Job Tracking**: Complete job lifecycle management with database persistence
- **Queue Integration**: Built-in Laravel queue job for background processing
- **Facade Support**: Convenient facade for easy access
- **Comprehensive Testing**: Full test coverage with PHPUnit
- **Type-Safe**: Full PHP 8.1+ type hints and strict types

## Installation

Install the package via Composer:

```bash
composer require lanos/laravel-bfl
```

### Publish and Run Migrations

Publish the migration and config files:

```bash
php artisan vendor:publish --provider="Lanos\LaravelBFL\BFLServiceProvider"
```

Or publish them separately:

```bash
# Publish only the config
php artisan vendor:publish --tag="bfl-config"

# Publish only migrations  
php artisan vendor:publish --tag="bfl-migrations"
```

Run the migrations:

```bash
php artisan migrate
```

### Environment Configuration

Add your BFL API key to your `.env` file:

```env
BFL_API_KEY=your-black-forest-labs-api-key
BFL_STORE_FILES=true
BFL_STORAGE_DISK=local
BFL_STORAGE_PATH_PREFIX=generated-bfl-images
```

## Configuration

The package publishes a configuration file to `config/bfl.php`. Key configuration options:

```php
return [
    'api_key' => env('BFL_API_KEY'),
    
    'storage' => [
        'store_files' => env('BFL_STORE_FILES', true),
        'disk' => env('BFL_STORAGE_DISK', 'local'),
        'path_prefix' => env('BFL_STORAGE_PATH_PREFIX', 'generated-bfl-images'),
        'public' => env('BFL_STORAGE_PUBLIC', false),
    ],
    
    'jobs' => [
        'queue_connection' => env('BFL_QUEUE_CONNECTION', 'default'),
        'queue_name' => env('BFL_QUEUE_NAME', 'default'),
        'polling' => [
            'max_attempts' => env('BFL_POLLING_MAX_ATTEMPTS', 120),
            'delay_seconds' => env('BFL_POLLING_DELAY_SECONDS', 3),
        ],
        'cleanup_after_days' => env('BFL_CLEANUP_AFTER_DAYS', 30),
    ],
];
```

## Usage

The package provides three different processing modes to suit various use cases:

### 1. Manual Mode

Create a job and manually check its status:

```php
use Lanos\LaravelBFL\Facades\BFL;
use Lanos\LaravelBFL\Models\BFLJob;

// Create a manual job
$job = BFL::createManualJob(
    modelType: BFLJob::MODEL_FLUX_1_PRO,
    prompt: 'A majestic dragon soaring through clouds at sunset',
    parameters: [
        'width' => 1024,
        'height' => 768,
        'steps' => 50,
        'guidance' => 3.5,
    ],
    metadata: ['user_request_id' => 'req_123'],
    user: auth()->user() // Optional user association
);

// Later, check the job status
$updatedJob = BFL::checkJobStatus($job);

if ($updatedJob->isCompleted()) {
    $imageUrls = $updatedJob->getResultUrls();
    $storedPaths = $updatedJob->getStoredFilePaths();
    
    echo "Images generated: " . implode(', ', $imageUrls);
    echo "Stored at: " . implode(', ', $storedPaths);
} elseif ($updatedJob->isFailed()) {
    echo "Job failed: " . $updatedJob->error_message;
}
```

### 2. Synchronous Mode  

Create a job and wait for completion:

```php
use Lanos\LaravelBFL\Facades\BFL;
use Lanos\LaravelBFL\Models\BFLJob;

// This will block until completion or timeout
$job = BFL::createSyncJob(
    modelType: BFLJob::MODEL_FLUX_1_PRO,
    prompt: 'A beautiful sunset over mountains',
    parameters: [
        'aspect_ratio' => '16:9',
        'steps' => 28,
        'safety_tolerance' => 2,
    ]
);

// Job is automatically completed when this returns
if ($job->isCompleted()) {
    $firstImageUrl = $job->getFirstResultUrl();
    $firstStoredPath = $job->getFirstStoredFilePath();
    
    echo "Generated image: $firstImageUrl";
    echo "Stored at: $firstStoredPath";
}
```

### 3. Queue Mode

Create a job that processes in the background:

```php
use Lanos\LaravelBFL\Facades\BFL;
use Lanos\LaravelBFL\Models\BFLJob;

// Dispatch to queue for background processing
$job = BFL::createQueueJob(
    modelType: BFLJob::MODEL_FLUX_11_PRO_ULTRA,
    prompt: 'An abstract artistic composition with vibrant colors',
    parameters: [
        'aspect_ratio' => '1:1',
        'raw' => false,
    ],
    queueConnection: 'redis', // Optional
    queueName: 'images'       // Optional
);

// Job will be processed in background
echo "Job queued with ID: {$job->id}";

// Check status later
$job->refresh();
if ($job->isCompleted()) {
    // Handle completion
}
```

## Model Types and Parameters

### Available Models

```php
// Generation models
BFLJob::MODEL_FLUX_1_PRO        // FLUX 1 Pro
BFLJob::MODEL_FLUX_1_DEV        // FLUX 1 Dev  
BFLJob::MODEL_FLUX_11_PRO       // FLUX 1.1 Pro
BFLJob::MODEL_FLUX_11_PRO_ULTRA // FLUX 1.1 Pro Ultra

// Editing models
BFLJob::MODEL_FLUX_1_FILL       // Inpainting/Fill
BFLJob::MODEL_FLUX_1_EXPAND     // Image expansion
BFLJob::MODEL_FLUX_1_CANNY      // Canny edge control
BFLJob::MODEL_FLUX_1_DEPTH      // Depth control
```

### Common Parameters

```php
$parameters = [
    // Dimensions
    'width' => 1024,
    'height' => 768,
    'aspect_ratio' => '16:9', // Alternative to width/height
    
    // Generation settings
    'steps' => 50,           // Denoising steps (quality vs speed)
    'guidance' => 3.5,       // How closely to follow prompt
    'seed' => 42,           // For reproducible results
    'safety_tolerance' => 2, // Content filtering (0=strict, 6=lenient)
    'output_format' => 'png', // 'png' or 'jpeg'
    
    // Advanced options
    'image_prompt' => base64_encode(file_get_contents('reference.jpg')),
    'prompt_upsampling' => true,
    
    // Webhooks
    'webhook_url' => 'https://your-site.com/webhooks/bfl',
    'webhook_secret' => 'your-webhook-secret',
];
```

### Model-Specific Parameters

For **Fill/Inpainting** models:
```php
$parameters = [
    'image' => base64_encode(file_get_contents('input.jpg')),
    'mask' => base64_encode(file_get_contents('mask.png')), // Optional
];
```

For **Expand** models:
```php
$parameters = [
    'image' => base64_encode(file_get_contents('input.jpg')),
    'top' => 100,      // Pixels to add
    'bottom' => 100,
    'left' => 50,
    'right' => 50,
];
```

For **Control** models (Canny/Depth):
```php
$parameters = [
    'control_image' => base64_encode(file_get_contents('control.jpg')),
    'canny_low_threshold' => 50,   // For Canny model
    'canny_high_threshold' => 200,
];
```

## Working with Results

### Job Status Methods

```php
$job = BFLJob::find(1);

// Status checks
$job->isPending();     // Job created but not started
$job->isProcessing();  // Job is currently running
$job->isCompleted();   // Job finished successfully  
$job->isFailed();      // Job failed
$job->isCancelled();   // Job was cancelled
$job->isFinished();    // Job is in any terminal state

// Progress
$progress = $job->progress; // 0.0 to 100.0
$duration = $job->getFormattedDuration(); // "2m 30s"
```

### Getting Results

```php
// Get all result URLs
$urls = $job->getResultUrls();

// Get first result URL
$firstUrl = $job->getFirstResultUrl();

// Get stored file paths (if storage enabled)
$paths = $job->getStoredFilePaths();
$firstPath = $job->getFirstStoredFilePath();

// Get full URL for stored file
$publicUrl = BFL::getFileUrl($firstPath);

// Access raw result data
$rawResult = $job->result; // Array from API response
```

### User Association

Jobs can be associated with users:

```php
// Create job for specific user
$job = BFL::createManualJob(
    modelType: BFLJob::MODEL_FLUX_1_PRO,
    prompt: 'User generated image',
    user: User::find(1)
);

// Get user's jobs
$userJobs = BFL::getUserJobs(auth()->user(), [
    'status' => BFLJob::STATUS_COMPLETED,
    'model_type' => BFLJob::MODEL_FLUX_1_PRO,
]);

// Using model relationship
$user = User::find(1);
$jobs = $user->bflJobs; // If you add the relationship to your User model
```

To add the relationship to your User model:

```php
// In your User model
public function bflJobs()
{
    return $this->morphMany(BFLJob::class, 'user');
}
```

## File Storage

### Configuration

Configure file storage in `config/bfl.php`:

```php
'storage' => [
    'store_files' => true,           // Enable/disable file storage
    'disk' => 'public',              // Storage disk to use
    'path_prefix' => 'bfl-images',   // Path prefix for files
    'public' => true,                // Make files publicly accessible
],
```

### Custom Storage Driver

Override the default storage disk per job:

```php
// In a service provider or job completion handler
$customDisk = Storage::disk('s3');
$service = app(BFLService::class);

// Complete job with custom storage
$service->completeJob($job, $result, $customDisk);
```

### File Naming Convention

Generated files are stored as:
```
/generated-bfl-images/{job_bfl_task_id}/image1.jpg
/generated-bfl-images/{job_bfl_task_id}/image2.jpg  
```

## Database Queries

### Query Jobs by Status

```php
use Lanos\LaravelBFL\Models\BFLJob;

// Get all pending jobs
$pending = BFLJob::pending()->get();

// Get processing jobs
$processing = BFLJob::processing()->get();

// Get completed jobs from last week
$recent = BFLJob::completed()
    ->where('completed_at', '>=', now()->subWeek())
    ->get();

// Get failed jobs with error messages
$failed = BFLJob::failed()
    ->whereNotNull('error_message')
    ->get();
```

### Query by Processing Mode

```php
// Get manual jobs
$manual = BFLJob::withProcessingMode(BFLJob::MODE_MANUAL)->get();

// Get queue jobs
$queued = BFLJob::withProcessingMode(BFLJob::MODE_QUEUE)->get();
```

### Query by Model Type

```php
// Get Pro model jobs
$proJobs = BFLJob::withModelType(BFLJob::MODEL_FLUX_1_PRO)->get();

// Get all editing jobs
$editingJobs = BFLJob::whereIn('model_type', [
    BFLJob::MODEL_FLUX_1_FILL,
    BFLJob::MODEL_FLUX_1_EXPAND,
    BFLJob::MODEL_FLUX_1_CANNY,
    BFLJob::MODEL_FLUX_1_DEPTH,
])->get();
```

## Queue Job Configuration

### Queue Settings

Configure queue processing in `config/bfl.php`:

```php
'jobs' => [
    'queue_connection' => 'redis',
    'queue_name' => 'bfl-jobs',
    'polling' => [
        'max_attempts' => 120,    // Maximum poll attempts
        'delay_seconds' => 3,     // Delay between polls
    ],
],
```

### Running Queue Workers

```bash
# Start worker for BFL jobs
php artisan queue:work --queue=bfl-jobs

# With specific connection
php artisan queue:work redis --queue=bfl-jobs

# With memory and timeout limits
php artisan queue:work --memory=512 --timeout=600
```

### Queue Job Monitoring

```php
// Check queue job status
$job = BFLJob::find(1);
$queueJobId = $job->queue_job_id;

// Get job tags for monitoring
$processBFLJob = new ProcessBFLJob($job);
$tags = $processBFLJob->tags();
// Returns: ['bfl-job', 'bfl-task-{task_id}', 'model-{model_type}']
```

## Artisan Commands

The package includes helpful Artisan commands:

### Cleanup Old Jobs

```bash
# Clean up jobs older than configured days
php artisan bfl:cleanup

# Force cleanup with custom days
php artisan bfl:cleanup --days=7

# Dry run to see what would be deleted
php artisan bfl:cleanup --dry-run
```

### Check Job Statuses

```bash
# Update all pending/processing jobs
php artisan bfl:check-status

# Check specific job
php artisan bfl:check-status --job=123

# Check jobs for specific user
php artisan bfl:check-status --user=456
```

### Queue Status

```bash
# Show queue statistics
php artisan bfl:queue-status

# Show detailed job information
php artisan bfl:queue-status --detailed
```

## Events and Listeners

The package dispatches events during job processing:

```php
// In EventServiceProvider.php
protected $listen = [
    \Lanos\LaravelBFL\Events\BFLJobCreated::class => [
        YourJobCreatedListener::class,
    ],
    \Lanos\LaravelBFL\Events\BFLJobCompleted::class => [
        YourJobCompletedListener::class,
    ],
    \Lanos\LaravelBFL\Events\BFLJobFailed::class => [
        YourJobFailedListener::class,
    ],
];
```

Example listener:

```php
class YourJobCompletedListener
{
    public function handle(BFLJobCompleted $event)
    {
        $job = $event->job;
        
        // Send notification
        $job->user->notify(new ImageGenerationComplete($job));
        
        // Log completion
        Log::info("BFL job {$job->id} completed", [
            'duration' => $job->getFormattedDuration(),
            'result_count' => count($job->getResultUrls()),
        ]);
    }
}
```

## Error Handling

### Exception Types

```php
use Lanos\LaravelBFL\Exceptions\BFLException;
use Lanos\LaravelBFL\Exceptions\BFLJobException;
use Lanos\LaravelBFL\Exceptions\BFLStorageException;

try {
    $job = BFL::createSyncJob(BFLJob::MODEL_FLUX_1_PRO, 'Test prompt');
} catch (BFLJobException $e) {
    // Job-specific error (invalid parameters, etc.)
    Log::error('BFL Job Error: ' . $e->getMessage());
} catch (BFLStorageException $e) {
    // Storage-related error
    Log::error('BFL Storage Error: ' . $e->getMessage());
} catch (BFLException $e) {
    // General BFL error
    Log::error('BFL Error: ' . $e->getMessage());
}
```

### Retry Logic

Configure retry behavior:

```php
// In config/bfl.php
'jobs' => [
    'retry_attempts' => 3,
    'retry_delay' => 60, // seconds
    'max_retry_delay' => 300,
],

// In queue configuration
'retry_after' => 90,
'max_tries' => 3,
```

## Testing

### Package Tests

Run the package test suite:

```bash
composer test
```

Run with coverage:

```bash
composer test-coverage
```

### Testing in Your Application

Mock the BFL service in your tests:

```php
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Models\BFLJob;

public function test_image_generation()
{
    $mockService = $this->mock(BFLService::class);
    $mockJob = new BFLJob([
        'id' => 1,
        'bfl_task_id' => 'test-task',
        'status' => BFLJob::STATUS_COMPLETED,
    ]);
    
    $mockService->shouldReceive('createManualJob')
        ->once()
        ->with(BFLJob::MODEL_FLUX_1_PRO, 'Test prompt', [], [], null)
        ->andReturn($mockJob);
    
    $result = $this->app[BFLService::class]->createManualJob(
        BFLJob::MODEL_FLUX_1_PRO,
        'Test prompt'
    );
    
    $this->assertEquals($mockJob, $result);
}
```

## Performance Optimization

### Database Indexes

The migration includes optimized indexes:

```sql
-- Key indexes for common queries
INDEX `bfl_jobs_status_created_at_index` (`status`, `created_at`)
INDEX `bfl_jobs_processing_mode_status_index` (`processing_mode`, `status`)  
INDEX `bfl_jobs_user_id_user_type_index` (`user_id`, `user_type`)
```

### Queue Optimization

Configure queue workers for optimal performance:

```bash
# Use multiple workers
php artisan queue:work --processes=4

# Optimize memory usage  
php artisan queue:work --memory=256

# Process specific queues
php artisan queue:work --queue=bfl-jobs,default
```

### File Storage Optimization

For high-volume usage:

```php
// Use CDN for public files
'storage' => [
    'disk' => 's3',
    'public' => true,
],

// Configure S3 disk in config/filesystems.php
's3' => [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'region' => env('AWS_DEFAULT_REGION'),
    'bucket' => env('AWS_BUCKET'),
    'url' => env('AWS_URL'),
    'endpoint' => env('AWS_ENDPOINT'),
],
```

## API Reference

### BFL Facade Methods

```php
// Job creation
BFL::createManualJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null): BFLJob
BFL::createSyncJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null): BFLJob  
BFL::createQueueJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null, string $queueConnection = null, string $queueName = null): BFLJob

// Job management
BFL::checkJobStatus(BFLJob $job): BFLJob
BFL::completeJob(BFLJob $job, $result): BFLJob

// Utility methods
BFL::getStorageDisk(): \Illuminate\Contracts\Filesystem\Filesystem
BFL::getFileUrl(string $filePath): string
BFL::cleanupOldJobs(): int
BFL::getUserJobs(mixed $user, array $filters = []): \Illuminate\Support\Collection
BFL::getClient(): \Lanos\PHPBFL\FluxClient
BFL::getConfig(): array
```

### BFLJob Model Methods

```php
// Status checks
$job->isPending(): bool
$job->isProcessing(): bool  
$job->isCompleted(): bool
$job->isFailed(): bool
$job->isCancelled(): bool
$job->isFinished(): bool

// Status updates
$job->markAsProcessing(): BFLJob
$job->markAsCompleted(array $result = null, array $filePaths = null): BFLJob
$job->markAsFailed(string $errorMessage = null): BFLJob
$job->markAsCancelled(): BFLJob
$job->updateProgress(float $progress): BFLJob

// Result access
$job->getResultUrls(): array
$job->getFirstResultUrl(): ?string  
$job->getStoredFilePaths(): array
$job->getFirstStoredFilePath(): ?string

// Metadata
$job->getDurationInSeconds(): ?int
$job->getFormattedDuration(): ?string
```

## Contributing

We welcome contributions! Please see [CONTRIBUTING.md](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review our security policy on how to report security vulnerabilities.

## Credits

- [Lanos](https://github.com/l4nos)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Changelog

Please see [CHANGELOG.md](CHANGELOG.md) for more information on what has changed recently.