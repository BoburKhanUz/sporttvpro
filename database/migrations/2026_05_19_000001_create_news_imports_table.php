<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_imports', function (Blueprint $table) {
            $table->id();

            // Source info (from parser)
            $table->text('source_url');
            $table->string('source_name', 200)->nullable();
            $table->string('source_title', 500);
            $table->longText('source_content');
            $table->string('source_image_url', 1000)->nullable();
            $table->timestamp('source_published_at')->nullable();
            $table->string('source_language', 10)->default('en');

            // Categorization (can be set by n8n or admin)
            $table->foreignId('news_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sports_category_id')->nullable()->constrained()->nullOnDelete();

            // Workflow status
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);

            // Link to published news (set when completed)
            $table->foreignId('news_id')->nullable()->constrained()->nullOnDelete();

            // Extra data from parser (tags, author, etc.)
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_imports');
    }
};
