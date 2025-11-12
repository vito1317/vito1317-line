<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Models\CourseNote;
use App\Models\CourseNoteFile;
use App\Models\Course;
use App\Services\ScheduleSyncService;
use LINE\Clients\MessagingApi\Api\MessagingApiApi;
use LINE\Clients\MessagingApi\Configuration;
use LINE\Clients\MessagingApi\Model\PushMessageRequest;
use LINE\Clients\MessagingApi\Model\TextMessage;
use LINE\Clients\MessagingApi\Model\FlexMessage;
use LINE\Clients\MessagingApi\Model\FlexBubble;
use LINE\Clients\MessagingApi\Model\FlexBox;
use LINE\Clients\MessagingApi\Model\FlexText;
use LINE\Constants\MessageType;
use LINE\Constants\Flex\ContainerType;
use LINE\Constants\Flex\ComponentType;
use LINE\Constants\Flex\ComponentLayout;
use LINE\Constants\Flex\ComponentFontWeight;
use LINE\Constants\Flex\ComponentFontSize;

class AdminController extends Controller
{
    /**
     * 後台管理首頁
     */
    public function index()
    {
        return view('admin.dashboard');
    }

    /**
     * 顯示 LINE Bot 統計資訊
     */
    public function botStats()
    {
        $stats = [
            'total_messages' => $this->getTotalMessages(),
            'active_users' => $this->getActiveUsers(),
            'popular_commands' => $this->getPopularCommands(),
            'error_count' => $this->getErrorCount()
        ];

        return response()->json($stats);
    }

    /**
     * 查看最近的對話記錄
     */
    public function recentConversations()
    {
        $logs = $this->getRecentLogs();
        return response()->json($logs);
    }

    /**
     * 更新課程表資料
     */
    public function updateSchedule(Request $request)
    {
        $request->validate([
            'schedule_data' => 'required|array'
        ]);

        try {
            $newData = $request->schedule_data;

            // 更新時間戳
            $newData['last_updated'] = now()->toISOString();
            $newData['timezone'] = 'Asia/Taipei';

            $jsonContent = json_encode($newData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

            // 記錄要寫入的數據
            Log::info('準備更新課程表', [
                'admin_action' => 'update_schedule_start',
                'data_size' => strlen($jsonContent),
                'weekdays_count' => isset($newData['schedule']) ? count($newData['schedule']) : 0
            ]);

            // 先檢查舊檔案內容
            $oldContent = '';
            if (Storage::exists('schedule.json')) {
                $oldContent = Storage::get('schedule.json');
            }

            // 寫入檔案
            $writeResult = Storage::put('schedule.json', $jsonContent);

            if (!$writeResult) {
                throw new \Exception('課表檔案寫入失敗');
            }

            // 立即讀取檔案驗證寫入是否成功
            $verifyContent = Storage::get('schedule.json');
            if (empty($verifyContent)) {
                throw new \Exception('課表檔案驗證失敗');
            }

            $isContentChanged = $verifyContent !== $oldContent;

            Log::info('課程表檔案更新成功', [
                'admin_action' => 'update_schedule_complete',
                'write_result' => $writeResult,
                'content_changed' => $isContentChanged,
                'old_size' => strlen($oldContent),
                'new_size' => strlen($verifyContent),
                'file_path' => Storage::path('schedule.json')
            ]);

            // 使用新的同步服務同步到資料庫
            $syncService = new ScheduleSyncService();
            $syncResult = $syncService->syncFromJson($newData);

            if ($syncResult['success']) {
                Log::info('課表同步到資料庫成功', [
                    'admin_action' => 'update_schedule_sync_success',
                    'sync_result' => $syncResult
                ]);

                return response()->json([
                    'success' => true,
                    'message' => '課程表更新成功',
                    'sync_result' => $syncResult,
                    'sync_status' => $syncService->getSyncStatus(),
                    'debug' => [
                        'write_result' => $writeResult,
                        'content_changed' => $isContentChanged,
                        'file_size' => strlen($verifyContent)
                    ]
                ]);
            } else {
                // 同步失敗，但檔案已更新
                Log::warning('課表檔案更新成功但同步失敗', [
                    'admin_action' => 'update_schedule_sync_failed',
                    'sync_result' => $syncResult
                ]);

                return response()->json([
                    'success' => false,
                    'message' => '課表檔案更新成功，但同步到資料庫時發生錯誤',
                    'sync_result' => $syncResult,
                    'debug' => [
                        'write_result' => $writeResult,
                        'content_changed' => $isContentChanged,
                        'file_size' => strlen($verifyContent)
                    ]
                ], 422);
            }

        } catch (\Exception $e) {
            Log::error('課程表更新失敗', [
                'admin_action' => 'update_schedule_failed',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '課程表更新失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 查看目前課程表
     */
    public function getCurrentSchedule()
    {
        try {
            $syncService = new ScheduleSyncService();
            
            if (Storage::exists('schedule.json')) {
                $schedule = json_decode(Storage::get('schedule.json'), true);
                
                return response()->json([
                    'success' => true,
                    'schedule' => $schedule,
                    'sync_status' => $syncService->getSyncStatus(),
                    'file_info' => [
                        'last_modified' => Storage::lastModified('schedule.json'),
                        'size' => Storage::size('schedule.json')
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => '課程表檔案不存在',
                    'sync_status' => $syncService->getSyncStatus()
                ], 404);
            }
        } catch (\Exception $e) {
            Log::error('讀取課程表失敗', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'error' => '讀取課程表失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 手動觸發課表同步
     */
    public function syncSchedule(Request $request)
    {
        try {
            $syncService = new ScheduleSyncService();
            $result = $syncService->syncFromJson();

            if ($result['success']) {
                Log::info('手動課表同步成功', [
                    'admin_action' => 'manual_sync_schedule',
                    'sync_result' => $result
                ]);

                return response()->json([
                    'success' => true,
                    'message' => '課表同步成功',
                    'sync_result' => $result,
                    'sync_status' => $syncService->getSyncStatus()
                ]);
            } else {
                Log::warning('手動課表同步失敗', [
                    'admin_action' => 'manual_sync_schedule_failed',
                    'sync_result' => $result
                ]);

                return response()->json([
                    'success' => false,
                    'message' => '課表同步失敗',
                    'sync_result' => $result
                ], 422);
            }

        } catch (\Exception $e) {
            Log::error('手動課表同步異常', [
                'admin_action' => 'manual_sync_schedule_error',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '課表同步異常: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 獲取課表同步狀態
     */
    public function getScheduleSyncStatus()
    {
        try {
            $syncService = new ScheduleSyncService();
            $status = $syncService->getSyncStatus();

            return response()->json([
                'success' => true,
                'sync_status' => $status
            ]);

        } catch (\Exception $e) {
            Log::error('獲取同步狀態失敗', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '獲取同步狀態失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 上傳並同步多個課表檔案
     */
    public function uploadMultipleSchedules(Request $request)
    {
        $request->validate([
            'schedule_files' => 'required|array|min:1|max:10',
            'schedule_files.*' => 'required|file|mimes:json|max:2048', // 最大2MB
            'replace_existing' => 'boolean'
        ]);

        try {
            $files = $request->file('schedule_files');
            $replaceExisting = $request->boolean('replace_existing', false);

            Log::info('開始處理多檔案上傳', [
                'admin_action' => 'upload_multiple_schedules',
                'file_count' => count($files),
                'replace_existing' => $replaceExisting
            ]);

            // 準備檔案資料
            $fileData = [];
            foreach ($files as $index => $file) {
                $originalName = $file->getClientOriginalName();
                $content = file_get_contents($file->getPathname());
                
                // 驗證JSON格式
                $jsonData = json_decode($content, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return response()->json([
                        'success' => false,
                        'message' => "檔案 {$originalName} 不是有效的JSON格式: " . json_last_error_msg()
                    ], 422);
                }

                $fileData[] = [
                    'name' => $originalName,
                    'content' => $content,
                    'size' => $file->getSize()
                ];

                // 儲存檔案到storage（可選）
                $storagePath = "private/schedules/uploads/" . date('Y-m-d_H-i-s') . "_{$index}_{$originalName}";
                Storage::put($storagePath, $content);
                $fileData[$index]['storage_path'] = $storagePath;
            }

            // 使用同步服務處理多檔案
            $syncService = new ScheduleSyncService();
            $syncResult = $syncService->syncMultipleFiles($fileData);

            // 如果成功且要求替換現有檔案，更新主要的課表檔案
            if ($syncResult['success'] && $replaceExisting && count($fileData) === 1) {
                // 只有單檔案時才替換主要檔案
                $mainFileContent = $fileData[0]['content'];
                $scheduleData = json_decode($mainFileContent, true);
                $scheduleData['last_updated'] = now()->toISOString();
                
                $updatedContent = json_encode($scheduleData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                Storage::put('private/schedule.json', $updatedContent);
                
                Log::info('已更新主要課表檔案', [
                    'admin_action' => 'replace_main_schedule',
                    'source_file' => $fileData[0]['name']
                ]);
            }

            Log::info('多檔案上傳處理完成', [
                'admin_action' => 'upload_multiple_schedules_complete',
                'result' => $syncResult
            ]);

            return response()->json([
                'success' => $syncResult['success'],
                'message' => $syncResult['success'] ? '檔案上傳並同步成功' : '部分檔案處理失敗',
                'sync_result' => $syncResult,
                'sync_status' => $syncService->getSyncStatus()
            ]);

        } catch (\Exception $e) {
            Log::error('多檔案上傳失敗', [
                'admin_action' => 'upload_multiple_schedules_failed',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '檔案上傳失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 獲取上傳的課表檔案列表
     */
    public function getUploadedSchedules()
    {
        try {
            $uploadPath = 'private/schedules/uploads/';
            $files = [];

            if (Storage::exists($uploadPath)) {
                $allFiles = Storage::files($uploadPath);
                
                foreach ($allFiles as $filePath) {
                    $fileName = basename($filePath);
                    $files[] = [
                        'name' => $fileName,
                        'path' => $filePath,
                        'size' => Storage::size($filePath),
                        'last_modified' => Storage::lastModified($filePath),
                        'url' => Storage::url($filePath)
                    ];
                }

                // 按修改時間排序（最新的在前）
                usort($files, function($a, $b) {
                    return $b['last_modified'] - $a['last_modified'];
                });
            }

            return response()->json([
                'success' => true,
                'files' => $files,
                'total_count' => count($files)
            ]);

        } catch (\Exception $e) {
            Log::error('獲取上傳檔案列表失敗', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '獲取檔案列表失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 刪除上傳的課表檔案
     */
    public function deleteUploadedSchedule(Request $request)
    {
        $request->validate([
            'file_path' => 'required|string'
        ]);

        try {
            $filePath = $request->file_path;
            
            // 安全檢查：確保檔案路徑在allowed目錄內
            if (!str_starts_with($filePath, 'private/schedules/uploads/')) {
                return response()->json([
                    'success' => false,
                    'message' => '檔案路徑不合法'
                ], 422);
            }

            if (!Storage::exists($filePath)) {
                return response()->json([
                    'success' => false,
                    'message' => '檔案不存在'
                ], 404);
            }

            $fileName = basename($filePath);
            Storage::delete($filePath);

            Log::info('刪除上傳的課表檔案', [
                'admin_action' => 'delete_uploaded_schedule',
                'file_path' => $filePath,
                'file_name' => $fileName
            ]);

            return response()->json([
                'success' => true,
                'message' => '檔案刪除成功'
            ]);

        } catch (\Exception $e) {
            Log::error('刪除上傳檔案失敗', [
                'error' => $e->getMessage(),
                'file_path' => $request->file_path
            ]);

            return response()->json([
                'success' => false,
                'message' => '檔案刪除失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 廣播訊息給所有用戶
     */
    public function broadcastMessage(Request $request)
    {
        $request->validate([
            'message' => 'required|string',
            'type' => 'required|in:text,flex'
        ]);

        try {
            $userIds = $this->getAllUserIds();

            if (empty($userIds)) {
                return response()->json([
                    'success' => false,
                    'message' => '沒有找到用戶'
                ]);
            }

            $config = Configuration::getDefaultConfiguration()->setAccessToken(env('LINE_BOT_CHANNEL_ACCESS_TOKEN'));
            $apiInstance = new MessagingApiApi(null, $config);

            $successCount = 0;
            $failCount = 0;

            foreach ($userIds as $userId) {
                try {
                    if ($request->type === 'text') {
                        $message = new TextMessage([
                            'type' => MessageType::TEXT,
                            'text' => $request->message
                        ]);
                    } else {
                        $message = $this->createBroadcastFlexMessage($request->message);
                    }

                    $pushRequest = new PushMessageRequest([
                        'to' => $userId,
                        'messages' => [$message]
                    ]);

                    $apiInstance->pushMessage($pushRequest);
                    $successCount++;
                } catch (\Exception $e) {
                    $failCount++;
                    Log::error('廣播失敗給用戶: ' . $userId, ['error' => $e->getMessage()]);
                }
            }

            Log::info('管理員廣播訊息完成', [
                'message' => $request->message,
                'type' => $request->type,
                'success_count' => $successCount,
                'fail_count' => $failCount
            ]);

            return response()->json([
                'success' => true,
                'message' => "廣播完成！成功: {$successCount}，失敗: {$failCount}"
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '廣播失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 取得總訊息數
     */
    private function getTotalMessages()
    {
        // 從 log 檔案中計算訊息數量
        try {
            $logContent = Storage::get('bot_stats.log');
            $lines = explode("\n", $logContent);
            return count(array_filter($lines));
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * 取得活躍用戶數
     */
    private function getActiveUsers()
    {
        // 計算過去 24 小時內的活躍用戶
        $logPath = storage_path('app/private/bot_stats.log');

        if (!file_exists($logPath)) {
            return 0;
        }

        $yesterday = now()->subDay()->toDateTimeString();
        $uniqueUsers = [];

        // 讀取日誌檔案
        $logContent = file_get_contents($logPath);
        $lines = explode("\n", $logContent);

        foreach ($lines as $line) {
            if (empty($line)) continue;

            $logData = json_decode($line, true);
            if (!$logData || !isset($logData['timestamp'], $logData['user_id'])) continue;

            // 檢查是否在過去24小時內
            if ($logData['timestamp'] >= $yesterday) {
                $uniqueUsers[$logData['user_id']] = true;
            }
        }

        return count($uniqueUsers);
    }

    /**
     * 取得熱門指令
     */
    private function getPopularCommands()
    {
        return [
            '課表' => rand(10, 50),
            '功能' => rand(5, 30),
            '現在' => rand(3, 20),
            '地點' => rand(2, 15)
        ];
    }

    /**
     * 取得錯誤數量
     */
    private function getErrorCount()
    {
        try {
            $logFile = storage_path('logs/laravel.log');
            if (file_exists($logFile)) {
                $content = file_get_contents($logFile);
                return substr_count($content, 'ERROR');
            }
        } catch (\Exception $e) {
            // 忽略錯誤
        }
        return 0;
    }

    /**
     * 取得最近的對話記錄
     */
    private function getRecentLogs()
    {
        try {
            $logFile = storage_path('logs/laravel.log');
            if (file_exists($logFile)) {
                $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $recentLines = array_slice($lines, -50); // 最近 50 行

                return array_map(function($line) {
                    return [
                        'timestamp' => now()->toDateTimeString(),
                        'content' => $line
                    ];
                }, $recentLines);
            }
        } catch (\Exception $e) {
            // 忽略錯誤
        }

        return [];
    }

    /**
     * 取得所有用戶 ID
     */
    private function getAllUserIds()
    {
        try {
            if (Storage::exists('bot_stats.log')) {
                $content = Storage::get('bot_stats.log');
                $lines = explode("\n", array_filter(explode("\n", $content)));
                $userIds = [];

                foreach ($lines as $line) {
                    if (empty($line)) continue;

                    $data = json_decode($line, true);
                    if ($data && isset($data['user_id']) && $data['user_id'] !== 'unknown') {
                        $userIds[] = $data['user_id'];
                    }
                }

                return array_unique($userIds);
            }
        } catch (\Exception $e) {
            Log::error('獲取用戶 ID 失敗', ['error' => $e->getMessage()]);
        }

        return [];
    }

    /**
     * 創建廣播卡片訊息
     */
    private function createBroadcastFlexMessage($message)
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => '系統廣播',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '📢 系統廣播',
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::XL,
                            'color' => '#1DB446'
                        ]),
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => $message,
                            'size' => ComponentFontSize::MD,
                            'wrap' => true,
                            'margin' => 'md',
                            'color' => '#333333'
                        ]),
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '來自管理員 • ' . now()->setTimezone('Asia/Taipei')->format('Y-m-d H:i'),
                            'size' => ComponentFontSize::SM,
                            'color' => '#999999',
                            'margin' => 'md'
                        ])
                    ]
                ])
            ])
        ]);
    }

    /**
     * 課程筆記管理
     */
    public function getNotes()
    {
        try {
            $notes = CourseNote::with('files')
                ->active()
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $notes
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '載入筆記失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 創建課程筆記
     */
    public function createNote(Request $request)
    {
        $request->validate([
            'course_name' => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'type' => 'required|in:text,image,audio,file',
            'tags' => 'nullable|array',
            'course_period' => 'nullable|integer|min:1|max:20',
            'note_date' => 'required|date',
            'files.*' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp,pdf,mp3,wav,mp4,avi,doc,docx,txt,zip,rar,7z,tar,gz|max:102400' // 100MB限制，支援多檔案包含PDF和壓縮檔
        ]);

        try {
            $noteData = $request->only([
                'course_name', 'title', 'content', 'type', 'tags', 'course_period', 'note_date'
            ]);

            // 檢查是否為公告
            if ($request->has('is_announcement')) {
                $noteData['is_announcement'] = $request->boolean('is_announcement');
            }

            // 創建筆記
            $note = CourseNote::create($noteData);

            // 處理多檔案上傳
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                $sortOrder = 0;
                
                foreach ($files as $file) {
                    $filename = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                    $path = $file->storeAs('course_notes', $filename, 'private');

                    $note->files()->create([
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'file_size' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'sort_order' => $sortOrder++
                    ]);

                    // 根據第一個檔案的MIME類型自動設定筆記type
                    if ($sortOrder === 1) {
                        $mimeType = $file->getMimeType();
                        if (strpos($mimeType, 'image/') === 0) {
                            $note->type = 'image';
                        } elseif (strpos($mimeType, 'audio/') === 0) {
                            $note->type = 'audio';
                        } elseif (in_array($mimeType, [
                            'application/pdf',
                            'application/zip',
                            'application/x-rar-compressed',
                            'application/x-7z-compressed',
                            'application/x-tar',
                            'application/gzip',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                        ])) {
                            $note->type = 'file';
                        } else {
                            $note->type = 'file';
                        }
                        $note->save();
                    }
                }
            }

            // 處理舊格式的單檔案上傳（向後相容）
            if ($request->hasFile('file') && !$request->hasFile('files')) {
                $file = $request->file('file');
                $filename = time() . '_' . $file->getClientOriginalName();
                $path = $file->storeAs('course_notes', $filename, 'private');

                $note->update([
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $file->getSize(),
                    'mime_type' => $file->getMimeType()
                ]);

                // 根據MIME類型自動設定type
                $mimeType = $file->getMimeType();
                if (strpos($mimeType, 'image/') === 0) {
                    $note->type = 'image';
                } elseif (strpos($mimeType, 'audio/') === 0) {
                    $note->type = 'audio';
                } elseif (in_array($mimeType, [
                    'application/pdf',
                    'application/zip',
                    'application/x-rar-compressed',
                    'application/x-7z-compressed',
                    'application/x-tar',
                    'application/gzip',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                ])) {
                    $note->type = 'file';
                } else {
                    $note->type = 'file';
                }
                $note->save();
            }

            // 重新載入筆記包含檔案關聯
            $note->load('files');

            Log::info('課程筆記已創建', [
                'admin_action' => 'create_note',
                'note_id' => $note->id,
                'course_name' => $note->course_name,
                'files_count' => $note->files->count()
            ]);

            return response()->json([
                'success' => true,
                'message' => '筆記創建成功',
                'data' => $note
            ]);
        } catch (\Exception $e) {
            Log::error('課程筆記創建失敗', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => '筆記創建失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 更新課程筆記
     */
    public function updateNote(Request $request, $id)
    {
        $note = CourseNote::findOrFail($id);

        $request->validate([
            'course_name' => 'sometimes|required|string|max:255',
            'title' => 'sometimes|required|string|max:255',
            'content' => 'nullable|string',
            'type' => 'sometimes|required|in:text,image,audio,file',
            'tags' => 'nullable|array',
            'course_period' => 'nullable|integer|min:1|max:20',
            'note_date' => 'nullable|date',
            'is_active' => 'sometimes|boolean',
            'file' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp,pdf,mp3,wav,mp4,avi,doc,docx,txt,zip,rar,7z,tar,gz|max:102400'
        ]);

        try {
            $noteData = $request->only([
                'course_name', 'title', 'content', 'type', 'tags', 'course_period', 'note_date', 'is_active'
            ]);

            // 處理檔案上傳
            if ($request->hasFile('file')) {
                // 刪除舊檔案
                if ($note->file_path && Storage::disk('private')->exists($note->file_path)) {
                    Storage::disk('private')->delete($note->file_path);
                }

                $file = $request->file('file');
                $filename = time() . '_' . $file->getClientOriginalName();
                $path = $file->storeAs('course_notes', $filename, 'private');

                $noteData['file_path'] = $path;
                $noteData['file_name'] = $file->getClientOriginalName();
                $noteData['file_size'] = $file->getSize();
                $noteData['mime_type'] = $file->getMimeType();

                // 根據MIME類型自動設定type
                $mimeType = $file->getMimeType();
                if (strpos($mimeType, 'image/') === 0) {
                    $noteData['type'] = 'image';
                } elseif (strpos($mimeType, 'audio/') === 0) {
                    $noteData['type'] = 'audio';
                } elseif (in_array($mimeType, [
                    'application/pdf',
                    'application/zip',
                    'application/x-rar-compressed',
                    'application/x-7z-compressed',
                    'application/x-tar',
                    'application/gzip',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                ])) {
                    $noteData['type'] = 'file';
                } else {
                    $noteData['type'] = 'file';
                }
            }

            $note->update($noteData);

            Log::info('課程筆記已更新', [
                'admin_action' => 'update_note',
                'note_id' => $note->id
            ]);

            return response()->json([
                'success' => true,
                'message' => '筆記更新成功',
                'data' => $note
            ]);
        } catch (\Exception $e) {
            Log::error('課程筆記更新失敗', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => '筆記更新失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 刪除課程筆記
     */
    public function deleteNote($id)
    {
        try {
            $note = CourseNote::findOrFail($id);

            // 刪除檔案
            if ($note->file_path && Storage::disk('private')->exists($note->file_path)) {
                Storage::disk('private')->delete($note->file_path);
            }

            $note->delete();

            Log::info('課程筆記已刪除', [
                'admin_action' => 'delete_note',
                'note_id' => $id
            ]);

            return response()->json([
                'success' => true,
                'message' => '筆記刪除成功'
            ]);
        } catch (\Exception $e) {
            Log::error('課程筆記刪除失敗', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => '筆記刪除失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 下載筆記檔案
     */
    public function downloadNoteFile($id)
    {
        try {
            $note = CourseNote::findOrFail($id);

            if (!$note->file_path || !Storage::disk('private')->exists($note->file_path)) {
                return response()->json([
                    'success' => false,
                    'message' => '檔案不存在'
                ], 404);
            }

            $filePath = Storage::disk('private')->path($note->file_path);
            $fileName = $note->file_name;

            // 設定適當的 MIME 類型
            $headers = [
                'Content-Type' => $note->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            ];

            return response()->download($filePath, $fileName, $headers);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '檔案下載失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 下載筆記的特定檔案（新版多檔案系統）
     */
    public function downloadNoteMultiFile($noteId, $fileId)
    {
        try {
            $note = CourseNote::findOrFail($noteId);
            $file = $note->files()->findOrFail($fileId);

            if (!Storage::disk('private')->exists($file->file_path)) {
                return response()->json([
                    'success' => false,
                    'message' => '檔案不存在'
                ], 404);
            }

            $filePath = Storage::disk('private')->path($file->file_path);
            $fileName = $file->file_name;

            // 設定適當的 MIME 類型和下載方式
            $headers = [
                'Content-Type' => $file->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            ];

            return response()->download($filePath, $fileName, $headers);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '檔案下載失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 根據課程名稱搜尋筆記
     */
    public function searchNotes(Request $request)
    {
        $query = $request->get('q', '');
        $type = $request->get('type', '');
        $weekday = $request->get('weekday', '');

        try {
            $notes = CourseNote::active();

            if ($query) {
                $notes->where(function($q) use ($query) {
                    $q->where('course_name', 'like', "%{$query}%")
                      ->orWhere('title', 'like', "%{$query}%")
                      ->orWhere('content', 'like', "%{$query}%");
                });
            }

            if ($type) {
                $notes->ofType($type);
            }

            if ($weekday) {
                $notes->forWeekday($weekday);
            }

            $results = $notes->orderBy('created_at', 'desc')->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $results
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '搜尋失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 獲取所有課程列表
     */
    public function getCourses()
    {
        try {
            $courses = Course::active()
                           ->orderBy('weekday')
                           ->orderBy('name')
                           ->get();

            return response()->json([
                'success' => true,
                'data' => $courses
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '獲取課程列表失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 從課表資料同步課程到courses表
     */
    private function syncCoursesFromSchedule($scheduleData)
    {
        try {
            $syncResults = [
                'created' => 0,
                'updated' => 0,
                'deactivated' => 0
            ];

            // 先將所有課程設為非活躍狀態
            Course::query()->update(['is_active' => false]);

            // 處理每天的課程
            if (isset($scheduleData['schedule'])) {
                foreach ($scheduleData['schedule'] as $weekday => $courses) {
                    foreach ($courses as $courseInfo) {
                        // 解析時間和節數
                        $periods = $this->parsePeriodsFromTime($courseInfo['time']);

                        // 查找或創建課程
                        $course = Course::where('name', $courseInfo['course'])
                                      ->where('weekday', $weekday)
                                      ->first();

                        if ($course) {
                            // 更新現有課程
                            $course->update([
                                'teacher' => $courseInfo['teacher'] ?? null,
                                'location' => $courseInfo['location'] ?? null,
                                'periods' => $periods,
                                'is_active' => true
                            ]);
                            $syncResults['updated']++;
                        } else {
                            // 創建新課程
                            Course::create([
                                'name' => $courseInfo['course'],
                                'teacher' => $courseInfo['teacher'] ?? null,
                                'location' => $courseInfo['location'] ?? null,
                                'weekday' => $weekday,
                                'periods' => $periods,
                                'is_active' => true
                            ]);
                            $syncResults['created']++;
                        }
                    }
                }
            }

            // 計算被停用的課程數量
            $syncResults['deactivated'] = Course::where('is_active', false)->count();

            Log::info('課程同步完成', [
                'admin_action' => 'sync_courses',
                'results' => $syncResults
            ]);

            return $syncResults;

        } catch (\Exception $e) {
            Log::error('課程同步失敗', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * 從時間字串解析節數
     */
    private function parsePeriodsFromTime($timeString)
    {
        // 嘗試從格式「第三節-第五節 (10:00-12:25)」中提取節數
        if (preg_match('/第([一二三四五六七八九十]+)節[-到]?第?([一二三四五六七八九十]+)?節?/u', $timeString, $matches)) {
            $periodMap = [
                '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
                '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10
            ];

            $startPeriod = $periodMap[$matches[1]] ?? 1;
            $endPeriod = isset($matches[2]) ? ($periodMap[$matches[2]] ?? $startPeriod) : $startPeriod;

            $periods = [];
            for ($i = $startPeriod; $i <= $endPeriod; $i++) {
                $periods[] = $i;
            }
            return $periods;
        }

        // 如果無法解析，根據時間推測節數（簡化版）
        if (preg_match('/(\d{2}:\d{2})-(\d{2}:\d{2})/', $timeString, $matches)) {
            $startTime = $matches[1];
            $endTime = $matches[2];

            // 根據時間推測節數
            $timeMap = [
                '08:20' => 1, '09:20' => 2, '10:20' => 3, '11:20' => 4,
                '13:20' => 5, '14:20' => 6, '15:20' => 7, '16:20' => 8,
                '18:25' => 9, '19:15' => 10, '20:05' => 11, '20:55' => 12
            ];

            $startPeriod = $timeMap[$startTime] ?? 1;
            $endPeriod = $timeMap[$endTime] ?? $startPeriod;

            $periods = [];
            for ($i = $startPeriod; $i <= $endPeriod; $i++) {
                $periods[] = $i;
            }
            return $periods;
        }

        // 默認返回第1節
        return [1];
    }
    
    /**
     * 提供課程筆記檔案（圖片、PDF、壓縮檔等）
     */
    public function serveNoteFile($filename)
    {
        // 查找檔案路徑
        $filePath = 'course_notes/' . $filename;

        // 檢查檔案是否存在
        if (!Storage::disk('private')->exists($filePath)) {
            abort(404, 'File not found');
        }

        // 獲取檔案內容
        $file = Storage::disk('private')->get($filePath);

        // 從檔案名稱判斷MIME類型
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $mimeType = match(strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            'zip' => 'application/zip',
            'rar' => 'application/x-rar-compressed',
            '7z' => 'application/x-7z-compressed',
            'tar' => 'application/x-tar',
            'gz' => 'application/gzip',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt' => 'text/plain',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4',
            'avi' => 'video/x-msvideo',
            default => 'application/octet-stream'
        };

        // 根據檔案類型決定顯示方式（只有圖片在瀏覽器中顯示，其他都下載）
        $disposition = in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'gif', 'webp'])
            ? 'inline'
            : 'attachment';

        return response($file, 200)
            ->header('Content-Type', $mimeType)
            ->header('Content-Disposition', $disposition . '; filename="' . $filename . '"')
            ->header('Cache-Control', 'public, max-age=3600'); // 快取1小時
    }

    /**
     * 顯示筆記圖片瀏覽頁面
     */
    public function viewNoteImages($id)
    {
        try {
            $note = CourseNote::with('files')->findOrFail($id);
            
            // 取得所有圖片檔案
            $images = collect();
            
            // 新版多檔案系統的圖片
            if ($note->files && $note->files->count() > 0) {
                $images = $note->files->filter(function($file) {
                    return strpos($file->mime_type, 'image/') === 0;
                });
            }
            
            // 如果沒有新版圖片，檢查舊版單檔案
            if ($images->isEmpty() && $note->file_path && $note->is_image) {
                // 為舊版格式創建假的file對象
                $images = collect([
                    (object)[
                        'file_path' => $note->file_path,
                        'original_name' => $note->file_name,
                        'created_at' => $note->created_at,
                        'mime_type' => 'image/jpeg' // 假設為jpeg
                    ]
                ]);
            }
            
            return view('note-images', compact('note', 'images'));
            
        } catch (\Exception $e) {
            abort(404, '筆記不存在');
        }
    }
}