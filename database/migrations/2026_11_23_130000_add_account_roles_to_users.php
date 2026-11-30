<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 30)->default('pic')->index();
        });
        // Preserve access for the existing primary account; other accounts get least privilege.
        $adminId = DB::table('users')->where('is_active', true)->orderBy('id')->value('id');
        if ($adminId) {
            DB::table('users')->where('id', $adminId)->update(['role' => 'super_admin']);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
    }
};
