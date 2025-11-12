<?php

require_once 'vendor/autoload.php';

use App\Http\Controllers\LineBotController;
use Carbon\Carbon;

// 設置 Laravel 應用程式
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 測試修正後的查詢解析
$controller = new LineBotController();

echo "測試修正後的週日/週六查詢:\n";
echo "========================\n";

// 使用反射來訪問私有方法
$reflection = new ReflectionClass($controller);
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

$testQueries = [
    '週六公告',      // 應該指向本週六（2025-09-27）
    '週六筆記',      // 應該指向本週六（2025-09-27）
    '週日公告',      // 應該指向上週日（2025-09-21）
    '週日筆記',      // 應該指向上週日（2025-09-21）
    '本週公告',      // 本週一到週六的公告
    '本週筆記'       // 本週一到週六的筆記
];

foreach ($testQueries as $query) {
    echo "\n查詢: '$query'\n";
    $result = $parseMethod->invoke($controller, $query);
    if ($result) {
        echo "結果: " . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
        
        // 如果是週日/週六查詢，計算實際日期
        if (isset($result['type']) && 
            ($result['type'] === 'weekday' || $result['type'] === 'weekday_announcement')) {
            
            $today = Carbon::now('Asia/Taipei');
            $weekday = $result['weekday'];
            $isLastWeek = $result['is_last_week'];
            
            if ($weekday === 0) { // 週日
                if ($today->dayOfWeek == Carbon::SUNDAY) {
                    $targetDate = $today->copy();
                } else {
                    $targetDate = $today->copy()->previous(Carbon::SUNDAY);
                }
            } else { // 週六
                if ($today->dayOfWeek == Carbon::SATURDAY) {
                    $targetDate = $today->copy();
                } else {
                    $startOfWeek = $today->copy()->startOfWeek();
                    $targetDate = $startOfWeek->addDays(5);
                }
            }
            
            echo "實際日期: " . $targetDate->format('Y-m-d l') . "\n";
        }
    } else {
        echo "結果: null\n";
    }
    echo "---\n";
}
