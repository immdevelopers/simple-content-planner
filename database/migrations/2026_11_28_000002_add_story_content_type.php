<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('brands')->orderBy('id')->each(function (object $brand) use ($now): void {
            // Preserve any Story type that the brand has already customized.
            DB::table('content_types')->insertOrIgnore([
                'brand_id' => $brand->id, 'name' => 'Story', 'slug' => 'story',
                'is_default' => true, 'sort_order' => 40, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        // Keep catalogue data so existing Story plans and custom labels remain valid.
    }
};
