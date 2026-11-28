<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('git_repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('github');
            $table->string('remote_url');
            $table->string('default_branch', 100)->default('main');
            $table->text('access_token')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('connected');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('git_commits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('git_repository_id')->constrained()->cascadeOnDelete();
            $table->string('sha', 64);
            $table->string('branch', 100);
            $table->string('author_name')->nullable();
            $table->string('author_email')->nullable();
            $table->text('message');
            $table->timestamp('committed_at')->nullable();
            $table->unsignedInteger('files_changed')->default(0);
            $table->unsignedInteger('additions')->default(0);
            $table->unsignedInteger('deletions')->default(0);
            $table->timestamps();

            $table->unique(['git_repository_id', 'sha']);
            $table->index(['git_repository_id', 'committed_at']);
        });

        Schema::create('git_pull_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('git_repository_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('source_branch', 100);
            $table->string('target_branch', 100);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['git_repository_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('git_pull_requests');
        Schema::dropIfExists('git_commits');
        Schema::dropIfExists('git_repositories');
    }
};
