<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $fillable = [
        'name',
        'teacher',
        'location',
        'weekday',
        'periods',
        'is_active'
    ];

    protected $casts = [
        'periods' => 'array',
        'is_active' => 'boolean'
    ];

    // 活躍課程
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // 根據星期查找課程
    public function scopeForWeekday($query, $weekday)
    {
        return $query->where('weekday', $weekday);
    }

    // 與課程筆記的關聯
    public function notes()
    {
        return $this->hasMany(CourseNote::class, 'course_name', 'name');
    }
}
