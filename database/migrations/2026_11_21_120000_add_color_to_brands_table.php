<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->string('color', 7)->nullable();
        });

        $palette = ['#484747', '#624432', '#47543d', '#864f3b', '#415564', '#625167', '#6a5c45', '#754651', '#34645e', '#775d39'];
        DB::table('brands')->select('id')->orderBy('id')->chunkById(100, function ($brands) use ($palette) {
            foreach ($brands as $brand) {
                DB::table('brands')->where('id', $brand->id)->update(['color' => $palette[$brand->id % count($palette)]]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('color'));
    }
};
