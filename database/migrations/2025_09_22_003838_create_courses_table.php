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
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // 課程名稱
            $table->string('teacher')->nullable(); // 老師
            $table->string('location')->nullable(); // 教室
            $table->enum('weekday', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']); // 星期
            $table->json('periods'); // 第幾節課 [1,2,3]
            $table->boolean('is_active')->default(true); // 是否啟用
            $table->timestamps();

            // 索引
            $table->index('name');
            $table->index('weekday');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
