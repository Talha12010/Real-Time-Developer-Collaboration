<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('environment', 20)->default('preview');
            $table->string('status', 20)->default('queued');
            $table->string('commit_sha', 64)->nullable();
            $table->string('url')->nullable();
            $table->text('build_command')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->foreignId('rollback_of')->nullable()->constrained('deployments')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'environment', 'created_at']);
            $table->index('status');
        });

        Schema::create('deployment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deployment_id')->constrained()->cascadeOnDelete();
            $table->string('level', 20)->default('info');
            $table->text('message');
            $table->timestamp('created_at')->nullable();

            $table->index(['deployment_id', 'id']);
        });

        Schema::create('environment_variables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->text('value');
            $table->boolean('is_secret')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        Schema::create('project_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deployment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain')->unique();
            $table->string('ssl_status', 20)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_domains');
        Schema::dropIfExists('environment_variables');
        Schema::dropIfExists('deployment_logs');
        Schema::dropIfExists('deployments');
    }
};
