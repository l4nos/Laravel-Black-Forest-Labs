<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bfl_jobs', function (Blueprint $table) {
            $table->id();
            
            // BFL API task identifier
            $table->string('bfl_task_id')->unique()->index();
            
            // Job status tracking
            $table->string('status')->default('pending')->index();
            $table->float('progress')->nullable();
            $table->text('error_message')->nullable();
            
            // Job configuration
            $table->string('model_type')->index(); // flux-1-pro, flux-1-dev, etc.
            $table->text('prompt');
            $table->json('parameters'); // All generation parameters
            
            // Result data
            $table->json('result')->nullable(); // Raw API response result
            $table->json('file_paths')->nullable(); // Paths to stored files
            
            // Processing mode
            $table->string('processing_mode')->index(); // manual, sync, queue
            
            // Queue job tracking (if using queue mode)
            $table->string('queue_job_id')->nullable()->index();
            
            // Webhook configuration
            $table->string('webhook_url')->nullable();
            $table->string('webhook_secret')->nullable();
            
            // Metadata
            $table->json('metadata')->nullable(); // Additional user data
            
            // User tracking (optional, can be null for guest usage)
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_type')->nullable(); // Allow polymorphic user relation
            
            // Timestamps
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            
            // Indexes for common queries
            $table->index(['status', 'created_at']);
            $table->index(['processing_mode', 'status']);
            $table->index(['user_id', 'user_type']);
            
            // Optional foreign key constraint (uncomment if you want to enforce user relationship)
            // $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bfl_jobs');
    }
};