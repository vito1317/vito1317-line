<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('course_notes', function (Blueprint $table) {
            $table->boolean('is_announcement')->default(false)->after('is_active'); // 是否為公告
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_notes', function (Blueprint $table) {
            $table->dropColumn('is_announcement');
        });
    }
};
