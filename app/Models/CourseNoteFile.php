<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseNoteFile extends Model
{
    protected $fillable = [
        'course_note_id',
        'file_path',
        'file_name',
        'file_size',
        'mime_type',
        'sort_order'
    ];

    protected $casts = [
        'file_size' => 'integer',
        'sort_order' => 'integer'
    ];

    /**
     * 關聯到課程筆記
     */
    public function courseNote(): BelongsTo
    {
        return $this->belongsTo(CourseNote::class);
    }

    /**
     * 獲取檔案類型
     */
    public function getFileTypeAttribute(): string
    {
        if (strpos($this->mime_type, 'image/') === 0) {
            return 'image';
        } elseif (strpos($this->mime_type, 'audio/') === 0) {
            return 'audio';
        } else {
            return 'file';
        }
    }

    /**
     * 獲取格式化的檔案大小
     */
    public function getFormattedSizeAttribute(): string
    {
        $bytes = $this->file_size;
        if ($bytes >= 1073741824) {
            $bytes = number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            $bytes = number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            $bytes = number_format($bytes / 1024, 2) . ' KB';
        } elseif ($bytes > 1) {
            $bytes = $bytes . ' bytes';
        } elseif ($bytes == 1) {
            $bytes = $bytes . ' byte';
        } else {
            $bytes = '0 bytes';
        }

        return $bytes;
    }
}
