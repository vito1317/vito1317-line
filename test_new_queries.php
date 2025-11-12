<?php

require_once 'vendor/autoload.php';

use App\Http\Controllers\LineBotController;
use Carbon\Carbon;

// 設置 Laravel 應用程式
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 測試新的查詢解析
$controller = new LineBotController();

echo "測試新的查詢解析功能:\n";
echo "======================\n";

// 使用反射來訪問私有方法
$reflection = new ReflectionClass($controller);
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

$testQueries = [
    '週六公告',      // 應該解析為本週六公告
    '週六筆記',      // 應該解析為本週六筆記
    '上週六公告',    // 應該解析為上週六公告
    '本週公告',      // 應該解析為本週公告
    '本週筆記',      // 應該解析為本週筆記
    '本週的公告',    // 應該解析為本週公告
    '本週的筆記'     // 應該解析為本週筆記
];

foreach ($testQueries as $query) {
    echo "\n查詢: '$query'\n";
    $result = $parseMethod->invoke($controller, $query);
    if ($result) {
        echo "結果: " . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "結果: null\n";
    }
    echo "---\n";
}

// 測試日期計算
echo "\n日期計算測試:\n";
echo "==============\n";

$today = Carbon::now('Asia/Taipei');
echo "今天: " . $today->format('Y-m-d') . " (" . $today->dayName . ", 星期" . $today->dayOfWeek . ")\n";

// 本週六計算
if ($today->dayOfWeek < Carbon::SATURDAY) {
    $thisWeekSat = $today->copy()->next(Carbon::SATURDAY);
} else if ($today->dayOfWeek == Carbon::SATURDAY) {
    $thisWeekSat = $today->copy();
} else {
    $thisWeekSat = $today->copy()->endOfWeek()->subDay();
}
echo "本週六: " . $thisWeekSat->format('Y-m-d') . "\n";

// 本週日計算
if ($today->dayOfWeek < Carbon::SUNDAY) {
    $thisWeekSun = $today->copy()->next(Carbon::SUNDAY);
} else {
    $thisWeekSun = $today->copy()->startOfWeek();
}
echo "本週日: " . $thisWeekSun->format('Y-m-d') . "\n";
