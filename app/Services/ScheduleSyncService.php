<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ScheduleSyncService
{
    /**
     * 從JSON檔案同步課表到資料庫
     *
     * @param array|null $scheduleData 課表資料，如果為null則從storage讀取
     * @return array 同步結果
     */
    public function syncFromJson($scheduleData = null)
    {
        try {
            // 如果沒有提供課表資料，從檔案讀取
            if ($scheduleData === null) {
                $scheduleData = $this->getScheduleFromStorage();
            }

            // 驗證課表資料格式
            $this->validateScheduleData($scheduleData);

            // 開始事務處理
            return DB::transaction(function () use ($scheduleData) {
                return $this->performSync($scheduleData);
            });

        } catch (\Exception $e) {
            Log::error('課表同步失敗', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'created' => 0,
                'updated' => 0,
                'deactivated' => 0
            ];
        }
    }

    /**
     * 批量同步多個課表檔案
     *
     * @param array $files 檔案陣列，每個元素包含 'path' 和 'name'
     * @return array 批量同步結果
     */
    public function syncMultipleFiles($files)
    {
        $results = [
            'success' => true,
            'total_files' => count($files),
            'processed_files' => 0,
            'failed_files' => 0,
            'files_results' => [],
            'combined_stats' => [
                'created' => 0,
                'updated' => 0,
                'deactivated' => 0
            ]
        ];

        Log::info('開始批量同步課表檔案', [
            'total_files' => count($files),
            'files' => array_column($files, 'name')
        ]);

        foreach ($files as $index => $file) {
            try {
                Log::info("開始處理檔案 {$index}: {$file['name']}");
                
                $fileResult = $this->syncSingleFile($file);
                $results['files_results'][] = $fileResult;

                if ($fileResult['success']) {
                    $results['processed_files']++;
                    
                    // 累加統計數據
                    $results['combined_stats']['created'] += $fileResult['created'];
                    $results['combined_stats']['updated'] += $fileResult['updated'];
                    $results['combined_stats']['deactivated'] += $fileResult['deactivated'];
                } else {
                    $results['failed_files']++;
                    $results['success'] = false;
                }

            } catch (\Exception $e) {
                $results['failed_files']++;
                $results['success'] = false;
                
                $results['files_results'][] = [
                    'file_name' => $file['name'],
                    'success' => false,
                    'error' => $e->getMessage(),
                    'created' => 0,
                    'updated' => 0,
                    'deactivated' => 0
                ];

                Log::error("檔案處理失敗: {$file['name']}", [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }
        }

        Log::info('批量同步完成', [
            'results' => $results
        ]);

        return $results;
    }

    /**
     * 同步單一檔案
     *
     * @param array $file 包含 'path' 和 'name' 的檔案資訊
     * @return array 同步結果
     */
    private function syncSingleFile($file)
    {
        // 讀取檔案內容
        if (isset($file['content'])) {
            // 如果已經有內容，直接使用
            $content = $file['content'];
        } elseif (isset($file['path'])) {
            // 從路徑讀取檔案
            if (!Storage::exists($file['path'])) {
                throw new \Exception("檔案不存在: {$file['path']}");
            }
            $content = Storage::get($file['path']);
        } else {
            throw new \Exception("檔案資訊不完整，需要 content 或 path");
        }

        // 解析JSON內容
        $scheduleData = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("檔案格式錯誤: " . json_last_error_msg());
        }

        // 驗證資料格式
        $this->validateScheduleData($scheduleData);

        // 執行同步
        $result = DB::transaction(function () use ($scheduleData) {
            return $this->performSync($scheduleData);
        });

        // 添加檔案名稱到結果中
        $result['file_name'] = $file['name'];

        return $result;
    }

    /**
     * 從Storage讀取課表資料
     */
    private function getScheduleFromStorage()
    {
        $filePath = 'schedule.json';  // 改為相對於 storage/app/private 的路徑
        
        if (!Storage::exists($filePath)) {
            throw new \Exception('課表檔案不存在: ' . Storage::path($filePath));
        }

        $content = Storage::get($filePath);
        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('課表檔案格式錯誤: ' . json_last_error_msg());
        }

        return $data;
    }

    /**
     * 驗證課表資料格式
     */
    private function validateScheduleData($data)
    {
        if (!is_array($data)) {
            throw new \Exception('課表資料必須是陣列格式');
        }

        if (!isset($data['schedule']) || !is_array($data['schedule'])) {
            throw new \Exception('課表資料必須包含schedule欄位');
        }

        $validWeekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        
        foreach ($data['schedule'] as $weekday => $courses) {
            if (!in_array($weekday, $validWeekdays)) {
                throw new \Exception('無效的星期: ' . $weekday);
            }

            if (!is_array($courses)) {
                continue; // 空天數可以是空陣列
            }

            foreach ($courses as $index => $course) {
                if (!isset($course['course'])) {
                    throw new \Exception("第{$index}筆課程缺少course欄位 (星期: {$weekday})");
                }
                if (!isset($course['time'])) {
                    throw new \Exception("第{$index}筆課程缺少time欄位 (星期: {$weekday})");
                }
            }
        }
    }

    /**
     * 執行同步處理
     */
    private function performSync($scheduleData)
    {
        $syncResults = [
            'success' => true,
            'created' => 0,
            'updated' => 0,
            'deactivated' => 0,
            'errors' => []
        ];

        // 記錄同步開始時間
        $syncStartTime = Carbon::now();

        // 先將所有課程設為非活躍狀態
        Course::query()->update(['is_active' => false]);

        // 處理每天的課程
        foreach ($scheduleData['schedule'] as $weekday => $courses) {
            if (!is_array($courses)) {
                continue;
            }

            foreach ($courses as $index => $courseInfo) {
                try {
                    $result = $this->syncSingleCourse($weekday, $courseInfo);
                    
                    if ($result['action'] === 'created') {
                        $syncResults['created']++;
                    } elseif ($result['action'] === 'updated') {
                        $syncResults['updated']++;
                    }

                } catch (\Exception $e) {
                    $syncResults['errors'][] = [
                        'weekday' => $weekday,
                        'course_index' => $index,
                        'course_name' => $courseInfo['course'] ?? 'Unknown',
                        'error' => $e->getMessage()
                    ];
                    Log::warning('單一課程同步失敗', [
                        'weekday' => $weekday,
                        'course' => $courseInfo,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        // 計算被停用的課程數量
        $syncResults['deactivated'] = Course::where('is_active', false)->count();

        // 記錄同步完成
        Log::info('課表同步完成', [
            'duration' => $syncStartTime->diffInSeconds(Carbon::now()) . '秒',
            'results' => $syncResults
        ]);

        return $syncResults;
    }

    /**
     * 同步單一課程
     */
    private function syncSingleCourse($weekday, $courseInfo)
    {
        // 解析時間和節數
        $periods = $this->parsePeriodsFromTime($courseInfo['time']);

        // 查找現有課程（根據課程名稱、星期、節數來區分）
        $course = Course::where('name', $courseInfo['course'])
                       ->where('weekday', $weekday)
                       ->where('location', $courseInfo['location'] ?? null)
                       ->first();

        if ($course) {
            // 檢查是否需要更新
            $needsUpdate = false;
            $updateData = [];

            if ($course->teacher !== ($courseInfo['teacher'] ?? null)) {
                $updateData['teacher'] = $courseInfo['teacher'] ?? null;
                $needsUpdate = true;
            }

            if ($course->location !== ($courseInfo['location'] ?? null)) {
                $updateData['location'] = $courseInfo['location'] ?? null;
                $needsUpdate = true;
            }

            if (json_encode($course->periods) !== json_encode($periods)) {
                $updateData['periods'] = $periods;
                $needsUpdate = true;
            }

            // 重新啟用課程
            $updateData['is_active'] = true;

            if ($needsUpdate || !$course->is_active) {
                $course->update($updateData);
                return ['action' => 'updated', 'course' => $course];
            }

            return ['action' => 'unchanged', 'course' => $course];

        } else {
            // 創建新課程
            $course = Course::create([
                'name' => $courseInfo['course'],
                'teacher' => $courseInfo['teacher'] ?? null,
                'location' => $courseInfo['location'] ?? null,
                'weekday' => $weekday,
                'periods' => $periods,
                'is_active' => true
            ]);

            return ['action' => 'created', 'course' => $course];
        }
    }

    /**
     * 從時間字串解析節數
     */
    public function parsePeriodsFromTime($timeString)
    {
        // 處理中文數字到阿拉伯數字的對應
        $chineseToNumber = [
            '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
            '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10,
            '十一' => 11, '十二' => 12
        ];

        // 處理「第X節-第Y節」格式
        if (preg_match('/第([一二三四五六七八九十]+)節[-到~]第([一二三四五六七八九十]+)節/u', $timeString, $matches)) {
            $startPeriod = $chineseToNumber[$matches[1]] ?? 1;
            $endPeriod = $chineseToNumber[$matches[2]] ?? $startPeriod;

            return range($startPeriod, $endPeriod);
        }

        // 處理「第X節」單節課格式
        if (preg_match('/第([一二三四五六七八九十]+)節/u', $timeString, $matches)) {
            $period = $chineseToNumber[$matches[1]] ?? 1;
            return [$period];
        }

        // 處理數字格式「第1節-第3節」
        if (preg_match('/第(\d+)節[-到~]第(\d+)節/', $timeString, $matches)) {
            $startPeriod = (int)$matches[1];
            $endPeriod = (int)$matches[2];
            return range($startPeriod, $endPeriod);
        }

        // 處理單節數字格式「第1節」
        if (preg_match('/第(\d+)節/', $timeString, $matches)) {
            return [(int)$matches[1]];
        }

        // 根據時間推測節數
        return $this->guessPeriodsFromTimeRange($timeString);
    }

    /**
     * 根據時間範圍推測節數
     */
    private function guessPeriodsFromTimeRange($timeString)
    {
        // 標準時間對照表
        $periodTimes = [
            1 => '08:20-09:05',
            2 => '09:10-09:55',
            3 => '10:00-10:45',
            4 => '10:50-11:35',
            5 => '11:40-12:25',
            6 => '12:30-13:15',
            7 => '13:20-14:05',
            8 => '14:10-14:55',
            9 => '15:00-15:45',
            10 => '15:50-16:35',
            11 => '16:40-17:25'
        ];

        // 提取時間範圍
        if (preg_match('/(\d{2}:\d{2})-(\d{2}:\d{2})/', $timeString, $matches)) {
            $startTime = $matches[1];
            $endTime = $matches[2];

            $periods = [];
            foreach ($periodTimes as $period => $timeRange) {
                list($periodStart, $periodEnd) = explode('-', $timeRange);
                
                // 如果課程時間與節次時間有重疊，則包含該節次
                if ($startTime <= $periodEnd && $endTime >= $periodStart) {
                    $periods[] = $period;
                }
            }

            return !empty($periods) ? $periods : [1];
        }

        // 默認返回第1節
        return [1];
    }

    /**
     * 獲取同步狀態資訊
     */
    public function getSyncStatus()
    {
        $totalCourses = Course::count();
        $activeCourses = Course::where('is_active', true)->count();
        $inactiveCourses = $totalCourses - $activeCourses;

        $coursesByWeekday = Course::where('is_active', true)
            ->select('weekday', DB::raw('count(*) as count'))
            ->groupBy('weekday')
            ->pluck('count', 'weekday');

        return [
            'total_courses' => $totalCourses,
            'active_courses' => $activeCourses,
            'inactive_courses' => $inactiveCourses,
            'courses_by_weekday' => $coursesByWeekday,
            'last_sync_time' => $this->getLastSyncTime()
        ];
    }

    /**
     * 獲取最後同步時間
     */
    private function getLastSyncTime()
    {
        $filePath = 'schedule.json';
        
        if (!Storage::exists($filePath)) {
            return null;
        }

        try {
            $content = Storage::get($filePath);
            $data = json_decode($content, true);
            
            if (isset($data['last_updated'])) {
                return Carbon::parse($data['last_updated']);
            }
        } catch (\Exception $e) {
            Log::warning('無法讀取最後同步時間', ['error' => $e->getMessage()]);
        }

        return Storage::lastModified($filePath) ? 
            Carbon::createFromTimestamp(Storage::lastModified($filePath)) : null;
    }

    /**
     * 更新課表檔案的最後更新時間
     */
    public function updateLastSyncTime($scheduleData = null)
    {
        if ($scheduleData === null) {
            $scheduleData = $this->getScheduleFromStorage();
        }

        $scheduleData['last_updated'] = Carbon::now()->toISOString();

        $jsonContent = json_encode($scheduleData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        Storage::put('schedule.json', $jsonContent);

        return $scheduleData;
    }
}
