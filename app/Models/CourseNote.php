<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class CourseNote extends Model
{
    protected $fillable = [
        'course_name',
        'course_period',
        'title',
        'content',
        'type',
        'file_path',
        'file_name',
        'file_size',
        'mime_type',
        'tags',
        'note_date',
        'is_active',
        'is_announcement'
    ];

    protected $casts = [
        'tags' => 'array',
        'note_date' => 'date',
        'is_active' => 'boolean',
        'is_announcement' => 'boolean'
    ];

    // 根據課程名稱查找筆記
    public function scopeForCourse($query, $courseName)
    {
        return $query->where('course_name', 'like', "%{$courseName}%");
    }

    // 根據類型查找筆記
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    // 啟用的筆記
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // 公告
    public function scopeAnnouncements($query)
    {
        return $query->where('is_announcement', true);
    }

    // 根據課程節次查找筆記
    public function scopeForPeriod($query, $period)
    {
        return $query->where('course_period', $period);
    }

    // 根據日期查找筆記
    public function scopeForDate($query, $date)
    {
        return $query->where('note_date', $date);
    }

    // 根據標籤查找筆記
    public function scopeWithTag($query, $tag)
    {
        return $query->where(function($q) use ($tag) {
            $q->whereJsonContains('tags', $tag)
              ->orWhere('tags', 'like', '%"' . $tag . '"%');
        });
    }

    // 格式化檔案大小
    protected function fileSize(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? $this->formatBytes($value) : null,
        );
    }

    // 檔案大小格式化函數
    private function formatBytes($bytes, $precision = 2)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');

        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    // 獲取檔案URL
    public function getFileUrlAttribute()
    {
        if ($this->file_path && \Storage::exists($this->file_path)) {
            return \Storage::url($this->file_path);
        }
        return null;
    }

    // 關聯到課程筆記檔案
    public function files()
    {
        return $this->hasMany(CourseNoteFile::class)->orderBy('sort_order');
    }

    // 檢查是否有檔案
    public function getHasFilesAttribute()
    {
        return $this->files()->count() > 0 || !empty($this->file_path);
    }

    // 檢查是否為圖片
    public function getIsImageAttribute()
    {
        return $this->type === 'image' ||
               ($this->mime_type && strpos($this->mime_type, 'image/') === 0);
    }

    // 檢查是否為音訊
    public function getIsAudioAttribute()
    {
        return $this->type === 'audio' ||
               ($this->mime_type && strpos($this->mime_type, 'audio/') === 0);
    }

    // 檢查是否為PDF
    public function getIsPdfAttribute()
    {
        return $this->mime_type === 'application/pdf';
    }

    // 檢查是否為壓縮檔
    public function getIsArchiveAttribute()
    {
        return in_array($this->mime_type, [
            'application/zip',
            'application/x-rar-compressed',
            'application/x-7z-compressed',
            'application/x-tar',
            'application/gzip'
        ]);
    }
}
