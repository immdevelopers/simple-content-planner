<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_workflows', function (Blueprint $table): void {
            $table->boolean('brief_due_auto')->nullable();
            $table->boolean('production_due_auto')->nullable();
        });
        Schema::table('drive_packages', fn (Blueprint $table) => $table->unsignedBigInteger('material_revision')->default(1));
        Schema::table('drive_files', fn (Blueprint $table) => $table->char('upload_digest', 64)->nullable());
        Schema::table('content_plans', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('media_deletions', fn (Blueprint $table) => $table->timestamp('retry_at')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('media_deletions', function (Blueprint $table): void {
            $table->dropIndex(['retry_at']);
            $table->dropColumn('retry_at');
        });
        Schema::table('content_plans', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('drive_files', fn (Blueprint $table) => $table->dropColumn('upload_digest'));
        Schema::table('drive_packages', fn (Blueprint $table) => $table->dropColumn('material_revision'));
        Schema::table('team_workflows', fn (Blueprint $table) => $table->dropColumn(['brief_due_auto', 'production_due_auto']));
    }
};
