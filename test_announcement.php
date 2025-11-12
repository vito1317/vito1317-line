<?php

require_once 'vendor/autoload.php';

use App\Http\Controllers\LineBotController;
use LINE\Webhook\Model\TextMessageContent;
use LINE\Webhook\Model\MessageEvent;
use Illuminate\Support\Facades\App;

// 設置 Laravel 應用程式
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 測試公告查詢解析
$controller = new LineBotController();

$testQueries = [
    '週六公告',
    '週日公告', 
    '昨天公告',
    '今天公告',
    '9/21公告',
    '12/1公告'
];

echo "測試公告查詢解析:\n";
echo "=================\n";

// 使用反射來訪問私有方法
$reflection = new ReflectionClass($controller);
$parseMethod = $reflection->getMethod('parseNoteQuery');
$parseMethod->setAccessible(true);

foreach ($testQueries as $query) {
    echo "查詢: '$query'\n";
    $result = $parseMethod->invoke($controller, $query);
    if ($result) {
        echo "結果: " . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "結果: null\n";
    }
    echo "---\n";
}
