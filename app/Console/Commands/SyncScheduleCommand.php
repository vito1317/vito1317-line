<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ScheduleSyncService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SyncScheduleCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'schedule:sync 
                            {--force : 強制同步，即使沒有檢測到變更}
                            {--files=* : 指定要同步的檔案路徑}
                            {--directory= : 指定要同步的目錄}
                            {--pattern= : 檔案名稱模式(預設: *.json)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步課表資料從JSON檔案到資料庫，支援單檔案或批量處理';

    /**
     * 課表同步服務
     *
     * @var ScheduleSyncService
     */
    protected $syncService;

    /**
     * Create a new command instance.
     */
    public function __construct(ScheduleSyncService $syncService)
    {
        parent::__construct();
        $this->syncService = $syncService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('開始同步課表資料...');

        $startTime = microtime(true);

        try {
            // 檢查同步模式
            $files = $this->option('files');
            $directory = $this->option('directory');
            $force = $this->option('force');

            if ($force) {
                $this->warn('使用強制模式進行同步');
            }

            // 決定同步模式
            if (!empty($files) || $directory) {
                // 多檔案或目錄模式
                $result = $this->handleMultipleFiles($files, $directory);
            } else {
                // 單檔案模式（預設）
                $result = $this->handleSingleFile();
            }

            $endTime = microtime(true);
            $duration = round($endTime - $startTime, 2);

            if ($result['success']) {
                $this->info("課表同步成功！耗時 {$duration} 秒");
                $this->displayResults($result);
                
                // 顯示同步狀態
                $this->displaySyncStatus();

                // 記錄到日誌
                Log::info('課表自動同步成功', [
                    'command' => 'schedule:sync',
                    'duration' => $duration,
                    'result' => $result
                ]);

                return 0; // 成功
            } else {
                $this->error("課表同步失敗！");
                $this->displayErrors($result);

                // 記錄到日誌
                Log::error('課表自動同步失敗', [
                    'command' => 'schedule:sync',
                    'duration' => $duration,
                    'result' => $result
                ]);

                return 1; // 失敗
            }

        } catch (\Exception $e) {
            $endTime = microtime(true);
            $duration = round($endTime - $startTime, 2);

            $this->error("課表同步發生異常: {$e->getMessage()}");
            
            Log::error('課表自動同步異常', [
                'command' => 'schedule:sync',
                'duration' => $duration,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return 1; // 失敗
        }
    }

    /**
     * 處理單檔案同步
     */
    private function handleSingleFile()
    {
        $this->info('使用單檔案模式');
        return $this->syncService->syncFromJson();
    }

    /**
     * 處理多檔案同步
     */
    private function handleMultipleFiles($files, $directory)
    {
        $this->info('使用多檔案模式');
        
        $fileList = [];

        // 處理指定的檔案列表
        if (!empty($files)) {
            foreach ($files as $filePath) {
                if (Storage::exists($filePath)) {
                    $fileList[] = [
                        'name' => basename($filePath),
                        'path' => $filePath
                    ];
                } else {
                    $this->warn("檔案不存在: {$filePath}");
                }
            }
        }

        // 處理目錄
        if ($directory) {
            $pattern = $this->option('pattern') ?: '*.json';
            $directoryFiles = $this->getFilesFromDirectory($directory, $pattern);
            $fileList = array_merge($fileList, $directoryFiles);
        }

        if (empty($fileList)) {
            return [
                'success' => false,
                'error' => '沒有找到可處理的檔案'
            ];
        }

        $this->info("找到 " . count($fileList) . " 個檔案待處理");
        
        // 顯示檔案列表
        $this->table(
            ['#', '檔案名稱', '路徑'],
            array_map(function($file, $index) {
                return [$index + 1, $file['name'], $file['path']];
            }, $fileList, array_keys($fileList))
        );

        // 確認是否繼續
        if (!$this->confirm('確定要繼續處理這些檔案嗎？')) {
            $this->info('操作已取消');
            return ['success' => false, 'error' => '用戶取消操作'];
        }

        return $this->syncService->syncMultipleFiles($fileList);
    }

    /**
     * 從目錄獲取檔案列表
     */
    private function getFilesFromDirectory($directory, $pattern)
    {
        $files = [];

        if (!Storage::exists($directory)) {
            $this->warn("目錄不存在: {$directory}");
            return $files;
        }

        $allFiles = Storage::files($directory);
        
        foreach ($allFiles as $filePath) {
            $fileName = basename($filePath);
            
            // 簡單的萬用字元匹配
            if ($this->matchesPattern($fileName, $pattern)) {
                $files[] = [
                    'name' => $fileName,
                    'path' => $filePath
                ];
            }
        }

        return $files;
    }

    /**
     * 檢查檔案名稱是否符合模式
     */
    private function matchesPattern($fileName, $pattern)
    {
        // 將萬用字元轉換為正規表達式
        $regexPattern = str_replace(['*', '?'], ['.*', '.'], $pattern);
        $regexPattern = '/^' . $regexPattern . '$/i';
        
        return preg_match($regexPattern, $fileName);
    }

    /**
     * 顯示結果（支援單檔案和多檔案）
     */
    private function displayResults($result)
    {
        if (isset($result['total_files'])) {
            // 多檔案結果
            $this->displayMultiFileResults($result);
        } else {
            // 單檔案結果
            $this->displaySyncResults($result);
        }
    }

    /**
     * 顯示多檔案結果
     */
    private function displayMultiFileResults($result)
    {
        $this->info('批量同步結果:');
        
        $this->table(
            ['項目', '數量'],
            [
                ['處理檔案總數', $result['total_files']],
                ['成功處理檔案', $result['processed_files']],
                ['失敗檔案', $result['failed_files']],
                ['總計新增課程', $result['combined_stats']['created']],
                ['總計更新課程', $result['combined_stats']['updated']],
                ['總計停用課程', $result['combined_stats']['deactivated']]
            ]
        );

        if (!empty($result['files_results'])) {
            $this->info('各檔案詳細結果:');
            
            $fileResultsTable = [];
            foreach ($result['files_results'] as $fileResult) {
                $status = $fileResult['success'] ? '✓ 成功' : '✗ 失敗';
                $error = isset($fileResult['error']) ? $fileResult['error'] : '';
                
                $fileResultsTable[] = [
                    $fileResult['file_name'],
                    $status,
                    $fileResult['created'] ?? 0,
                    $fileResult['updated'] ?? 0,
                    $fileResult['deactivated'] ?? 0,
                    $error
                ];
            }
            
            $this->table(
                ['檔案名稱', '狀態', '新增', '更新', '停用', '錯誤'],
                $fileResultsTable
            );
        }
    }

    /**
     * 顯示錯誤（支援單檔案和多檔案）
     */
    private function displayErrors($result)
    {
        if (isset($result['total_files'])) {
            // 多檔案錯誤
            $this->displayMultiFileErrors($result);
        } else {
            // 單檔案錯誤
            $this->displaySyncErrors($result);
        }
    }

    /**
     * 顯示多檔案錯誤
     */
    private function displayMultiFileErrors($result)
    {
        if (isset($result['error'])) {
            $this->error("整體錯誤: {$result['error']}");
        }

        if (!empty($result['files_results'])) {
            $failedFiles = array_filter($result['files_results'], function($fileResult) {
                return !$fileResult['success'];
            });

            if (!empty($failedFiles)) {
                $this->error('失敗檔案詳情:');
                foreach ($failedFiles as $fileResult) {
                    $this->error("- {$fileResult['file_name']}: {$fileResult['error']}");
                }
            }
        }
    }

    /**
     * 顯示同步結果
     */
    private function displaySyncResults($result)
    {
        $this->info('同步結果:');
        
        $this->table(
            ['項目', '數量'],
            [
                ['新增課程', $result['created']],
                ['更新課程', $result['updated']],
                ['停用課程', $result['deactivated']]
            ]
        );

        if (!empty($result['errors'])) {
            $this->warn('同步過程中發現 ' . count($result['errors']) . ' 個錯誤:');
            foreach ($result['errors'] as $error) {
                $this->error("- {$error['weekday']} 第{$error['course_index']}筆課程 ({$error['course_name']}): {$error['error']}");
            }
        }
    }

    /**
     * 顯示同步錯誤
     */
    private function displaySyncErrors($result)
    {
        if (isset($result['error'])) {
            $this->error("錯誤訊息: {$result['error']}");
        }

        if (!empty($result['errors'])) {
            $this->error('詳細錯誤:');
            foreach ($result['errors'] as $error) {
                $this->error("- {$error['weekday']} 第{$error['course_index']}筆課程: {$error['error']}");
            }
        }
    }

    /**
     * 顯示同步狀態
     */
    private function displaySyncStatus()
    {
        try {
            $status = $this->syncService->getSyncStatus();
            
            $this->info('目前課表狀態:');
            $this->table(
                ['項目', '數值'],
                [
                    ['總課程數', $status['total_courses']],
                    ['活躍課程數', $status['active_courses']],
                    ['停用課程數', $status['inactive_courses']],
                    ['最後同步時間', $status['last_sync_time'] ? $status['last_sync_time']->format('Y-m-d H:i:s') : '未知']
                ]
            );

            if (!empty($status['courses_by_weekday'])) {
                $this->info('各星期課程分布:');
                $weekdayData = [];
                $weekdayNames = [
                    'monday' => '星期一',
                    'tuesday' => '星期二',
                    'wednesday' => '星期三',
                    'thursday' => '星期四',
                    'friday' => '星期五',
                    'saturday' => '星期六',
                    'sunday' => '星期日'
                ];

                foreach ($status['courses_by_weekday'] as $weekday => $count) {
                    $weekdayData[] = [$weekdayNames[$weekday] ?? $weekday, $count];
                }

                $this->table(['星期', '課程數量'], $weekdayData);
            }

        } catch (\Exception $e) {
            $this->warn("無法獲取同步狀態: {$e->getMessage()}");
        }
    }
}
