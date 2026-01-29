<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ================= JOBS =================
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        // ================= ROLES =================
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // ================= PERMISSIONS =================
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->string('module')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // ================= ROLE_PERMISSION =================
        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        // ================= USER_ROLE =================
        Schema::create('user_role', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        // ================= PERMISSION_USER =================
        Schema::create('permission_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->boolean('granted')->default(true);
            $table->primary(['user_id', 'permission_id']);
        });

        // ================= KEYCLOAK USER MAPPING =================
        Schema::create('keycloak_user_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('keycloak_id')->unique();
            $table->string('keycloak_username')->nullable();
            $table->string('keycloak_email'); // ⬅️ INDEX SEKALI SAJA
            $table->string('keycloak_preferred_username')->nullable();

            $table->foreignId('internal_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->boolean('auto_created')->default(false);
            $table->json('keycloak_attributes')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            // ✅ INDEX TANPA DUPLIKASI
            $table->index('keycloak_email');
            $table->index('internal_user_id');
        });

        // ================= USERS UPDATE =================
        Schema::table('users', function (Blueprint $table) {
            $table->string('keycloak_id')->nullable()->unique()->after('email');
            $table->boolean('is_keycloak_user')->default(false)->after('keycloak_id');
            $table->string('password')->nullable()->change();
        });

        // ================= KEYCLOAK ROLE MAPPING =================
        Schema::create('keycloak_role_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('keycloak_role_name');
            $table->foreignId('internal_role_id')->constrained('roles')->cascadeOnDelete();
            $table->boolean('auto_assign')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['keycloak_role_name', 'internal_role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keycloak_role_mappings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['keycloak_id', 'is_keycloak_user']);
        });

        Schema::dropIfExists('keycloak_user_mappings');
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('user_role');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
    }
};
