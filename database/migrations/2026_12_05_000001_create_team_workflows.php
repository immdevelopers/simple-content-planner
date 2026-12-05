<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table): void {
            $table->foreignId('default_uploader_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('team_workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_plan_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('writer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('producer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('uploader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->unique()->constrained('drive_packages')->nullOnDelete();
            $table->string('stage', 24)->default('brief')->index();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('brief_revision')->default(0);
            $table->timestamp('brief_due_at')->nullable();
            $table->timestamp('production_due_at')->nullable();
            $table->text('revision_reason')->nullable();
            $table->json('publications')->nullable();
            $table->timestamps();
        });

        Schema::create('team_workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('data');
            $table->timestamp('created_at');
        });

        Schema::create('team_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_workflow_id')->constrained()->cascadeOnDelete();
            $table->string('source_key')->unique();
            $table->string('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_notices');
        Schema::dropIfExists('team_workflow_events');
        Schema::dropIfExists('team_workflows');
        Schema::table('brands', fn (Blueprint $table) => $table->dropConstrainedForeignId('default_uploader_id'));
    }
};
