<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver', 20)->default('local');
            $table->string('image', 120)->nullable();
            $table->string('runtime', 40)->default('php-8.4');
            $table->string('status', 20)->default('provisioning');
            $table->string('container_id', 100)->nullable();
            $table->string('root_path')->nullable();
            $table->json('resources')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->string('preview_url')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('workspace_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'ended_at']);
        });

        Schema::create('workspace_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->decimal('cpu_percent', 6, 2)->default(0);
            $table->unsignedInteger('memory_mb')->default(0);
            $table->unsignedInteger('disk_mb')->default(0);
            $table->unsignedInteger('pids')->default(0);
            $table->timestamp('recorded_at');

            $table->index(['workspace_id', 'recorded_at']);
        });

        Schema::create('terminal_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('shell', 60)->default('bash');
            $table->string('cwd')->default('/workspace');
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('pid')->nullable();
            $table->unsignedSmallInteger('cols')->default(120);
            $table->unsignedSmallInteger('rows')->default(30);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_sessions');
        Schema::dropIfExists('workspace_resources');
        Schema::dropIfExists('workspace_sessions');
        Schema::dropIfExists('workspaces');
    }
};
