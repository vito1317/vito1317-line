<?php

require_once 'vendor/autoload.php';
require_once 'bootstrap/app.php';

use App\Http\Controllers\LineBotController;
use ReflectionClass;

// 創建控制器實例
$controller = new LineBotController();
$reflection = new ReflectionClass($controller);

// 獲取私有方法
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

$createMethod = $reflection->getMethod('createWeekdayNotesMessage');
$createMethod->setAccessible(true);

// 測試查詢
$testQueries = [
    '上週日筆記',
    '週六筆記', 
    '上週六筆記',
    '週日筆記'
];

echo "=== LINE Bot 週日/週六筆記查詢功能測試 ===\n\n";

foreach ($testQueries as $query) {
    echo "測試查詢: {$query}\n";
    echo "---\n";
    
    // 解析查詢
    $noteQuery = $parseMethod->invoke($controller, $query);
    
    if ($noteQuery) {
        echo "解析結果: " . json_encode($noteQuery, JSON_UNESCAPED_UNICODE) . "\n";
        
        if ($noteQuery['type'] === 'weekday') {
            // 測試創建訊息
            try {
                $flexMessage = $createMethod->invoke($controller, $noteQuery);
                echo "✅ 成功創建 FlexMessage\n";
                echo "訊息類型: " . get_class($flexMessage) . "\n";
                echo "Alt Text: " . $flexMessage->getAltText() . "\n";
            } catch (Exception $e) {
                echo "❌ 創建訊息失敗: " . $e->getMessage() . "\n";
            }
        }
    } else {
        echo "❌ 查詢解析失敗\n";
    }
    
    echo "\n";
}

echo "=== 測試完成 ===\n";
