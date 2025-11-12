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
            $table->integer('course_period')->nullable()->after('course_name'); // 第幾堂課 (1,2,3,4...)
            $table->index('course_period');
        });

        // 分別處理索引移除和字段刪除
        Schema::table('course_notes', function (Blueprint $table) {
            $table->dropIndex(['weekday']); // 先移除索引
        });

        Schema::table('course_notes', function (Blueprint $table) {
            $table->dropColumn('weekday'); // 再移除字段
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_notes', function (Blueprint $table) {
            $table->dropColumn('course_period');
            $table->enum('weekday', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])->nullable();
            $table->index('weekday');
        });
    }
};
