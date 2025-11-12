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
        Schema::create('course_note_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_note_id')->constrained()->onDelete('cascade');
            $table->string('file_path'); // 檔案路徑
            $table->string('file_name'); // 原始檔案名稱
            $table->bigInteger('file_size'); // 檔案大小（bytes）
            $table->string('mime_type'); // 檔案類型
            $table->integer('sort_order')->default(0); // 排序順序
            $table->timestamps();

            // 索引
            $table->index('course_note_id');
            $table->index('sort_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_note_files');
    }
};
