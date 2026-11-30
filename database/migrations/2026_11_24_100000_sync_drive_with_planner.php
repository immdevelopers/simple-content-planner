<?php

use App\Models\ContentPlan;
use App\Services\DrivePlannerSelection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drive_packages', function (Blueprint $table): void {
            $table->string('title', 255)->change();
            $table->string('posting_time', 8)->nullable();
        });
        ContentPlan::whereHas('drivePackages')->eachById(function ($plan): void {
            $plan->drivePackages()->each(fn ($package) => $package->update(DrivePlannerSelection::metadata($plan)));
        });
    }

    public function down(): void
    {
        Schema::table('drive_packages', fn (Blueprint $table) => $table->dropColumn('posting_time'));
    }
};
