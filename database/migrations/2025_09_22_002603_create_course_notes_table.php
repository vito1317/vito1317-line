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
        Schema::create('course_notes', function (Blueprint $table) {
            $table->id();
            $table->string('course_name'); // 課程名稱
            $table->string('title'); // 筆記標題
            $table->text('content')->nullable(); // 文字內容
            $table->enum('type', ['text', 'image', 'audio', 'file'])->default('text'); // 筆記類型
            $table->string('file_path')->nullable(); // 檔案路徑
            $table->string('file_name')->nullable(); // 原始檔案名稱
            $table->string('file_size')->nullable(); // 檔案大小
            $table->string('mime_type')->nullable(); // 檔案類型
            $table->json('tags')->nullable(); // 標籤
            $table->enum('weekday', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])->nullable(); // 星期
            $table->date('note_date')->nullable(); // 筆記日期
            $table->boolean('is_active')->default(true); // 是否啟用
            $table->timestamps();

            // 索引
            $table->index('course_name');
            $table->index('type');
            $table->index('weekday');
            $table->index('note_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_notes');
    }
};
