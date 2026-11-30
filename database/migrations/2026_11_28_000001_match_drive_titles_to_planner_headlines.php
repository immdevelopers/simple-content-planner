<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drive_packages', fn (Blueprint $table) => $table->string('title', 255)->change());
    }

    public function down(): void
    {
        Schema::table('drive_packages', fn (Blueprint $table) => $table->string('title', 180)->change());
    }
};
