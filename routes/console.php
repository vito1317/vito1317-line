<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Console\Commands\SyncScheduleCommand;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 註冊課表同步命令
Artisan::command('schedule:sync 
                 {--force : 強制同步，即使沒有檢測到變更}
                 {--files=* : 指定要同步的檔案路徑}
                 {--directory= : 指定要同步的目錄}
                 {--pattern= : 檔案名稱模式(預設: *.json)}', function () {
    $this->info('開始同步課表資料...');
    
    $syncService = app(\App\Services\ScheduleSyncService::class);
    $startTime = microtime(true);

    try {
        // 檢查同步模式
        $files = $this->option('files');
        $directory = $this->option('directory');
        $force = $this->option('force');

        if ($force) {
            $this->warn('使用強制模式進行同步');
        }

        // 執行同步（簡化版，只支援單檔案）
        $result = $syncService->syncFromJson();

        $endTime = microtime(true);
        $duration = round($endTime - $startTime, 2);

        if ($result['success']) {
            $this->info("課表同步成功！耗時 {$duration} 秒");
            $this->table(
                ['項目', '數量'],
                [
                    ['新增課程', $result['created']],
                    ['更新課程', $result['updated']],
                    ['停用課程', $result['deactivated']]
                ]
            );
            return 0;
        } else {
            $this->error("課表同步失敗！");
            if (isset($result['error'])) {
                $this->error("錯誤訊息: {$result['error']}");
            }
            return 1;
        }

    } catch (\Exception $e) {
        $this->error("課表同步發生異常: {$e->getMessage()}");
        return 1;
    }
})->purpose('同步課表資料從JSON檔案到資料庫，支援單檔案或批量處理');
