<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('drive_folders')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->index(['brand_id', 'parent_id']);
        });
        Schema::create('drive_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained('drive_folders')->nullOnDelete();
            $table->foreignId('content_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ready_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180);
            $table->string('type', 20);
            $table->string('status', 12)->default('draft');
            $table->json('platforms');
            $table->text('caption')->nullable();
            $table->text('instructions')->nullable();
            $table->date('posting_date')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->index(['brand_id', 'folder_id', 'status']);
        });
        Schema::create('drive_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('drive_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->string('kind', 20)->default('asset');
            $table->unsignedInteger('position');
            $table->string('label', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::table('media_deletions', fn (Blueprint $table) => $table->string('storage_disk', 30)->nullable());
    }

    public function down(): void
    {
        Schema::table('media_deletions', fn (Blueprint $table) => $table->dropColumn('storage_disk'));
        Schema::dropIfExists('drive_files');
        Schema::dropIfExists('drive_packages');
        Schema::dropIfExists('drive_folders');
    }
};
