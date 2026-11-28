<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 60)->nullable()->unique()->after('name');
            $table->string('avatar_path')->nullable()->after('email_verified_at');
            $table->string('headline')->nullable()->after('avatar_path');
            $table->string('timezone', 60)->nullable()->after('headline');
            $table->boolean('is_admin')->default(false)->after('timezone');
            $table->json('settings')->nullable()->after('is_admin');
            $table->unsignedBigInteger('current_organization_id')->nullable()->after('settings');
            $table->timestamp('last_seen_at')->nullable()->after('current_organization_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'username',
                'avatar_path',
                'headline',
                'timezone',
                'is_admin',
                'settings',
                'current_organization_id',
                'last_seen_at',
            ]);
        });
    }
};
