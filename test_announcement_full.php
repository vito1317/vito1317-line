<?php

require_once 'vendor/autoload.php';

use App\Http\Controllers\LineBotController;
use App\Models\CourseNote;
use Carbon\Carbon;

// 設置 Laravel 應用程式
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 測試公告查詢
$controller = new LineBotController();

echo "測試公告查詢功能:\n";
echo "=================\n";

// 使用反射來訪問私有方法
$reflection = new ReflectionClass($controller);
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

$createMethod = $reflection->getMethod('createNoteQueryMessage');
$createMethod->setAccessible(true);

$testQueries = [
    '週六公告',
    '今天公告'
];

foreach ($testQueries as $query) {
    echo "\n查詢: '$query'\n";
    echo "---\n";
    
    $noteQuery = $parseMethod->invoke($controller, $query);
    if ($noteQuery) {
        echo "解析結果: " . json_encode($noteQuery, JSON_UNESCAPED_UNICODE) . "\n";
        
        $flexMessage = $createMethod->invoke($controller, $noteQuery);
        if ($flexMessage) {
            echo "✅ 有找到公告\n";
        } else {
            echo "❌ 沒有找到公告\n";
        }
    } else {
        echo "❌ 查詢解析失敗\n";
    }
}

// 檢查資料庫中的公告
echo "\n資料庫中的公告:\n";
echo "=================\n";
$announcements = CourseNote::announcements()->active()->get();
foreach ($announcements as $announcement) {
    echo "- {$announcement->title} ({$announcement->note_date})\n";
}
