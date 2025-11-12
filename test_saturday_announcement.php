<?php

require_once 'vendor/autoload.php';

use App\Http\Controllers\LineBotController;
use Carbon\Carbon;

// 設置 Laravel 應用程式
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 測試公告查詢
$controller = new LineBotController();

echo "測試週六公告查詢:\n";
echo "=================\n";

// 使用反射來訪問私有方法
$reflection = new ReflectionClass($controller);
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

$createWeekdayMethod = $reflection->getMethod('createWeekdayAnnouncementMessage');
$createWeekdayMethod->setAccessible(true);

// 測試查詢解析
$query = '週六公告';
echo "查詢: '$query'\n";
$noteQuery = $parseMethod->invoke($controller, $query);
echo "解析結果: " . json_encode($noteQuery, JSON_UNESCAPED_UNICODE) . "\n";

// 測試公告訊息創建
if ($noteQuery && $noteQuery['type'] === 'weekday_announcement') {
    echo "\n測試創建週六公告訊息:\n";
    $flexMessage = $createWeekdayMethod->invoke($controller, $noteQuery);
    if ($flexMessage) {
        echo "✅ 成功創建公告訊息\n";
        echo "訊息類型: " . get_class($flexMessage) . "\n";
    } else {
        echo "❌ 無法創建公告訊息\n";
    }
}

// 檢查資料庫查詢
echo "\n直接資料庫查詢測試:\n";
echo "===================\n";

$today = Carbon::now('Asia/Taipei');
$targetDate = $today->copy()->previous(Carbon::SATURDAY);
echo "目標日期: " . $targetDate->format('Y-m-d') . "\n";

use App\Models\CourseNote;
$notes = CourseNote::with('files')
                  ->whereDate('note_date', $targetDate->format('Y-m-d'))
                  ->announcements()
                  ->active()
                  ->orderBy('created_at', 'desc')
                  ->get();

echo "找到 " . $notes->count() . " 條公告\n";
foreach ($notes as $note) {
    echo "- " . $note->title . "\n";
}
