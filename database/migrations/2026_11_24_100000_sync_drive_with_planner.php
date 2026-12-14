<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drive_packages', function (Blueprint $table): void {
            $table->string('title', 255)->change();
            $table->string('posting_time', 8)->nullable();
        });
        // Use this migration's schema even when installing with newer application models.
        DB::table('content_plans')->whereExists(fn ($packages) => $packages->from('drive_packages')
            ->whereColumn('drive_packages.content_plan_id', 'content_plans.id'))->eachById(function ($plan): void {
                DB::table('drive_packages')->where('content_plan_id', $plan->id)->update([
                    'title' => $plan->headline,
                    'type' => match ($plan->type) {
                        'reels', 'video' => 'video', 'carousel' => 'carousel', 'single' => 'single', 'story' => 'story', default => 'other',
                    },
                    'posting_date' => substr($plan->posting_date, 0, 10),
                    'posting_time' => $plan->posting_time,
                    'platforms' => json_encode(array_keys(array_filter(json_decode($plan->platforms ?? '[]', true) ?? [])), JSON_THROW_ON_ERROR),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('drive_packages', fn (Blueprint $table) => $table->dropColumn('posting_time'));
    }
};
