<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('workspace_owner_id')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('brand_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('roles');
            $table->timestamps();
            $table->unique(['brand_id', 'user_id']);
        });
        Schema::table('content_plans', function (Blueprint $table) {
            $table->string('workflow_status')->default('concept')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('approved_revision')->nullable();
            $table->text('caption_instagram')->nullable();
            $table->text('caption_tiktok')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->string('published_url', 2048)->nullable();
        });
        Schema::create('production_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('category');
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->unique(['content_plan_id', 'category', 'version']);
        });
        Schema::create('production_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority')->default('normal');
            $table->string('status')->default('pending');
            $table->timestamp('due_at')->index();
            $table->json('checklist')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['assigned_to', 'status']);
        });
        Schema::create('planner_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('url', 2048);
            $table->string('source_key')->unique();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('production_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_activities');
        Schema::dropIfExists('planner_notices');
        Schema::dropIfExists('production_tasks');
        Schema::dropIfExists('production_assets');
        Schema::table('content_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['workflow_status', 'revision', 'approved_revision', 'caption_instagram', 'caption_tiktok', 'approved_at', 'published_at', 'published_url']);
        });
        Schema::dropIfExists('brand_user');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('workspace_owner_id'));
    }
};
