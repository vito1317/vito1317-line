<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\CourseNote;
use LINE\Clients\MessagingApi\Api\MessagingApiApi;
use LINE\Clients\MessagingApi\Configuration;
use LINE\Clients\MessagingApi\Model\ReplyMessageRequest;
use LINE\Clients\MessagingApi\Model\FlexMessage;
use LINE\Clients\MessagingApi\Model\FlexCarousel;
use LINE\Clients\MessagingApi\Model\FlexBubble;
use LINE\Clients\MessagingApi\Model\FlexBox;
use LINE\Clients\MessagingApi\Model\FlexText;
use LINE\Clients\MessagingApi\Model\FlexSeparator;
use LINE\Clients\MessagingApi\Model\FlexImage;
use LINE\Clients\MessagingApi\Model\FlexButton;
use LINE\Clients\MessagingApi\Model\URIAction;
use LINE\Clients\MessagingApi\Model\MessageAction;
use LINE\Clients\MessagingApi\Model\PostbackAction;
use LINE\Constants\MessageType;
use LINE\Constants\Flex\ContainerType;
use LINE\Constants\Flex\ComponentType;
use LINE\Constants\Flex\ComponentLayout;
use LINE\Constants\Flex\ComponentMargin;
use LINE\Constants\Flex\ComponentSpacing;
use LINE\Constants\Flex\ComponentFontSize;
use LINE\Constants\Flex\ComponentFontWeight;
use LINE\Webhook\Model\MessageEvent;
use LINE\Webhook\Model\PostbackEvent;
use LINE\Webhook\Model\TextMessageContent;
use LINE\Webhook\Model\JoinEvent;
use LINE\Webhook\Model\FollowEvent;
use LINE\Parser\EventRequestParser;
use LINE\Parser\Exception\InvalidEventRequestException;
use LINE\Parser\Exception\InvalidSignatureException;

class LineBotController extends Controller
{
    public function webhook(Request $request)
    {
        $channelSecret = env('LINE_BOT_CHANNEL_SECRET');
        $channelAccessToken = env('LINE_BOT_CHANNEL_ACCESS_TOKEN');

        // Initialize API client
        $config = Configuration::getDefaultConfiguration()->setAccessToken($channelAccessToken);
        $apiInstance = new MessagingApiApi(new \GuzzleHttp\Client(), $config);

        $signature = $request->header('X-Line-Signature');
        if (empty($signature)) {
            return response('Bad Request', 400);
        }

        try {
            $parsedEvents = EventRequestParser::parseEventRequest($request->getContent(), $channelSecret, $signature);
        } catch (InvalidSignatureException $e) {
            return response('Invalid signature', 400);
        } catch (InvalidEventRequestException $e) {
            return response('Invalid event request', 400);
        }

        foreach ($parsedEvents->getEvents() as $event) {
            if ($event instanceof MessageEvent && $event->getMessage() instanceof TextMessageContent) {
                $text = trim($event->getMessage()->getText());
                $replyToken = $event->getReplyToken();

                // 智能文字匹配（優先順序很重要！）
                // 1. 先檢查筆記查詢（避免被課表關鍵字干擾）
                if ($noteQuery = $this->parseNoteQuery($text)) {
                    $this->logBotUsage($event, 'note_query', [$noteQuery['type']]);
                    Log::info('Processing note query', [
                        'text' => $text,
                        'noteQuery' => $noteQuery,
                        'replyToken' => $replyToken
                    ]);
                    $flexMessage = $this->createNoteQueryMessage($noteQuery);
                    // 只有當有訊息內容時才發送
                    if ($flexMessage) {
                        $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                    }
                // 2. 課表查詢（使用更精確的關鍵字，避免與筆記衝突）
                } elseif ($this->containsKeywords($text, ['課表', '時間表', '上課時間']) || 
                         (strpos($text, '課程表') !== false && strpos($text, '筆記') === false)) {
                    $this->logBotUsage($event, 'course_schedule', ['課表']);
                    $flexMessage = $this->createCourseScheduleMessage();
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                // 3. 下一節課
                } elseif ($this->containsKeywords($text, ['等等', '下一節', '下堂課', '接下來', '下個', '稍後', '等下', '下節課', '下一堂', '下一', '等一下'])) {
                    $this->logBotUsage($event, 'next_class', ['等等']);
                    $flexMessage = $this->createNextClassMessage();
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                // 4. 位置查詢
                } elseif ($this->containsKeywords($text, ['地點', '位置', '教室', '在哪', '哪裡', '上課地點', '現在', '目前'])) {
                    $this->logBotUsage($event, 'current_location', ['地點']);
                    $flexMessage = $this->createCurrentClassLocationMessage();
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                // 5. 時間表查詢
                } elseif ($queryResult = $this->parseScheduleQuery($text)) {
                    $this->logBotUsage($event, 'schedule_query', [$queryResult['type']]);
                    $flexMessage = $this->createScheduleQueryMessage($queryResult);
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                } elseif ($this->containsKeywords($text, ['功能', '幫助', '說明', '指令', '選單', '@', '你好', 'hi', 'hello']) ||
                         $this->isGreeting($text)) {
                    $this->logBotUsage($event, 'function_menu', ['功能']);
                    $flexMessage = $this->createFunctionMenuMessage();
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                } else {
                    $this->logBotUsage($event, 'unknown_message', [$text]);
                }
            } elseif ($event instanceof PostbackEvent) {
                // 處理 postback 事件
                $replyToken = $event->getReplyToken();
                $postbackData = $event->getPostback()->getData();
                
                $this->logBotUsage($event, 'postback_action', [$postbackData]);
                Log::info('Processing postback event', [
                    'postbackData' => $postbackData,
                    'replyToken' => $replyToken
                ]);
                
                $flexMessage = $this->handlePostbackAction($postbackData);
                if ($flexMessage) {
                    $this->sendMessage($apiInstance, $replyToken, $flexMessage);
                }
            } elseif ($event instanceof JoinEvent) {
                // 機器人被加入群組時不發送歡迎訊息
                // 已移除歡迎訊息功能
                $this->logBotUsage($event, 'group_join');
            } elseif ($event instanceof FollowEvent) {
                // 用戶加好友時不發送歡迎訊息
                // 已移除歡迎訊息功能
                $this->logBotUsage($event, 'user_follow');
            }
        }

        return response('OK');
    }

    private function sendMessage($apiInstance, $replyToken, $message)
    {
        try {
            $replyRequest = new ReplyMessageRequest([
                'replyToken' => $replyToken,
                'messages' => [$message]
            ]);

            $apiInstance->replyMessage($replyRequest);
        } catch (\Exception $e) {
            // 記錄錯誤但不影響程序運行
            Log::error('LINE Bot reply failed: ' . $e->getMessage(), [
                'replyToken' => $replyToken,
                'error' => $e->getMessage()
            ]);
        }
    }

    private function logBotUsage($event, $messageType = null, $keywords = null)
    {
        $logData = [
            'timestamp' => now('Asia/Taipei')->toDateTimeString(),
            'event_type' => get_class($event),
            'user_id' => $event->getSource()->getUserId() ?? 'unknown',
            'message_type' => $messageType,
            'keywords' => $keywords
        ];

        // 記錄到檔案
        $logLine = json_encode($logData, JSON_UNESCAPED_UNICODE) . "\n";
        Storage::append('bot_stats.log', $logLine);
    }

    private function containsKeywords($text, $keywords)
    {
        $text = strtolower($text);
        foreach ($keywords as $keyword) {
            if (strpos($text, strtolower($keyword)) !== false) {
                return true;
            }
        }
        return false;
    }

    private function isGreeting($text)
    {
        $greetings = [
            '嗨', '哈囉', '您好', '你好', '早安', '午安', '晚安',
            '早上好', '下午好', '晚上好', '安安', '嘿',
            'hi', 'hello', 'hey', 'good morning', 'good afternoon', 'good evening'
        ];

        return $this->containsKeywords($text, $greetings);
    }

    private function createWelcomeMessage()
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => '歡迎使用個人助理',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '🎉 歡迎使用個人助理！',
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::XL,
                            'color' => '#1DB446',
                            'align' => 'center'
                        ]),
                        new FlexSeparator([
                            'type' => ComponentType::SEPARATOR,
                            'margin' => ComponentMargin::MD
                        ]),
                        new FlexBox([
                            'type' => ComponentType::BOX,
                            'layout' => ComponentLayout::VERTICAL,
                            'margin' => ComponentMargin::MD,
                            'spacing' => ComponentSpacing::MD,
                            'contents' => [
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '👋 您好！我是您的課程助理',
                                    'size' => ComponentFontSize::MD,
                                    'align' => 'center',
                                    'weight' => ComponentFontWeight::BOLD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '我可以幫您：',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666',
                                    'margin' => ComponentMargin::MD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '📅 查看課程表📍 找到上課地點🤖 智能語音識別',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#333333',
                                    'wrap' => true
                                ]),
                                new FlexBox([
                                    'type' => ComponentType::BOX,
                                    'layout' => ComponentLayout::VERTICAL,
                                    'margin' => ComponentMargin::MD,
                                    'padding' => '10px',
                                    'backgroundColor' => '#e8f5e8',
                                    'cornerRadius' => '5px',
                                    'contents' => [
                                        new FlexText([
                                            'type' => ComponentType::TEXT,
                                            'text' => '💡 試試看說：',
                                            'size' => ComponentFontSize::SM,
                                            'weight' => ComponentFontWeight::BOLD,
                                            'color' => '#1DB446'
                                        ]),
                                        new FlexText([
                                            'type' => ComponentType::TEXT,
                                            'text' => '「請給我看課表」「現在在哪上課？」「功能說明」',
                                            'size' => ComponentFontSize::SM,
                                            'color' => '#666666',
                                            'wrap' => true,
                                            'margin' => ComponentMargin::XS
                                        ])
                                    ]
                                ])
                            ]
                        ])
                    ]
                ])
            ])
        ]);
    }

    private function createCourseScheduleMessage()
    {
        try {
            $scheduleData = $this->getScheduleData();
            $bubbles = [];

            $dayOrder = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            $dayNames = [
                'monday' => '星期一',
                'tuesday' => '星期二',
                'wednesday' => '星期三',
                'thursday' => '星期四',
                'friday' => '星期五',
                'saturday' => '星期六',
                'sunday' => '星期日'
            ];

            foreach ($dayOrder as $dayKey) {
                if (!empty($scheduleData['schedule'][$dayKey])) {
                    $bubbles[] = $this->createDayBubble($dayNames[$dayKey], $scheduleData['schedule'][$dayKey]);
                }
            }

            if (empty($bubbles)) {
                return $this->createNoScheduleMessage();
            }

            $carousel = new FlexCarousel([
                'type' => ContainerType::CAROUSEL,
                'contents' => $bubbles
            ]);

            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '課表',
                'contents' => $carousel
            ]);
        } catch (\Exception $e) {
            return $this->createErrorMessage('課表載入失敗');
        }
    }

    private function getPeriodTime($period)
    {
        $times = [
            1 => '08:20 - 09:10',
            2 => '09:20 - 10:10',
            3 => '10:20 - 11:10',
            4 => '11:20 - 12:10',
            5 => '13:20 - 14:10',
            6 => '14:20 - 15:10',
            7 => '15:20 - 16:10',
            8 => '16:20 - 17:10',
            9 => '18:25 - 19:10',
            10 => '19:15 - 20:00',
            11 => '20:05 - 20:50',
            12 => '20:55 - 21:40',
            13 => '21:45 - 22:30',
        ];
        return $times[$period] ?? '';
    }

    private function createDayBubble($day, $courses)
    {
        $bodyContents = [
            new FlexText([
                'type' => ComponentType::TEXT,
                'text' => $day,
                'weight' => ComponentFontWeight::BOLD,
                'size' => ComponentFontSize::XL
            ])
        ];

        foreach ($courses as $index => $course) {
            if ($index > 0) {
                $bodyContents[] = new FlexSeparator([
                    'type' => ComponentType::SEPARATOR,
                    'margin' => ComponentMargin::MD
                ]);
            }

            $bodyContents[] = new FlexBox([
                'type' => ComponentType::BOX,
                'layout' => ComponentLayout::VERTICAL,
                'margin' => ComponentMargin::MD,
                'spacing' => ComponentSpacing::SM,
                'contents' => [
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => $course['course'],
                        'weight' => ComponentFontWeight::BOLD,
                        'size' => ComponentFontSize::MD,
                        'wrap' => true
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '⏰ ' . $course['time'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#666666'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '👨‍🏫 ' . $course['teacher'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#666666'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '🏢 ' . $course['location'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#1DB446',
                        'weight' => ComponentFontWeight::BOLD
                    ]),
                ]
            ]);
        }

        return new FlexBubble([
            'type' => ContainerType::BUBBLE,
            'body' => new FlexBox([
                'type' => ComponentType::BOX,
                'layout' => ComponentLayout::VERTICAL,
                'contents' => $bodyContents
            ])
        ]);
    }

    private function createCurrentClassLocationMessage()
    {
        $currentCourse = $this->getCurrentCourseFromSchedule();

        if ($currentCourse) {
            $now = now()->setTimezone('Asia/Taipei');
            $dayName = $this->getDayName($now->dayOfWeek);
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '目前課程地點',
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '📍 目前課程地點',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::XL,
                                'color' => '#1DB446'
                            ]),
                            new FlexSeparator([
                                'type' => ComponentType::SEPARATOR,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexBox([
                                'type' => ComponentType::BOX,
                                'layout' => ComponentLayout::VERTICAL,
                                'margin' => ComponentMargin::MD,
                                'spacing' => ComponentSpacing::SM,
                                'contents' => [
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => $currentCourse['course'],
                                        'weight' => ComponentFontWeight::BOLD,
                                        'size' => ComponentFontSize::MD,
                                        'wrap' => true
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '📅 ' . $dayName,
                                        'size' => ComponentFontSize::SM,
                                        'color' => '#666666'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '⏰ ' . $currentCourse['time'],
                                        'size' => ComponentFontSize::SM,
                                        'color' => '#666666'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '👨‍🏫 ' . $currentCourse['teacher'],
                                        'size' => ComponentFontSize::SM,
                                        'color' => '#666666'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '🏢 ' . $currentCourse['location'],
                                        'size' => ComponentFontSize::LG,
                                        'weight' => ComponentFontWeight::BOLD,
                                        'color' => '#FF5551'
                                    ]),
                                ]
                            ])
                        ]
                    ])
                ])
            ]);
        } else {
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '目前沒有課程',
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '😴 目前沒有課程',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::XL,
                                'align' => 'center'
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '現在是休息時間，好好放鬆一下吧！',
                                'size' => ComponentFontSize::MD,
                                'align' => 'center',
                                'margin' => ComponentMargin::MD,
                                'color' => '#666666'
                            ])
                        ]
                    ])
                ])
            ]);
        }
    }

    /**
     * 創建下一節課程訊息
     */
    private function createNextClassMessage()
    {
        $nextCourse = $this->getNextCourseFromSchedule();

        if ($nextCourse) {
            $dayName = $this->getDayName($nextCourse['day']);
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '下一節課程',
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '⏰ 下一節課程',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::XL,
                                'color' => '#1DB446'
                            ]),
                            new FlexSeparator([
                                'type' => ComponentType::SEPARATOR,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexBox([
                                'type' => ComponentType::BOX,
                                'layout' => ComponentLayout::VERTICAL,
                                'margin' => ComponentMargin::MD,
                                'spacing' => ComponentSpacing::SM,
                                'contents' => [
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => $nextCourse['course'],
                                        'weight' => ComponentFontWeight::BOLD,
                                        'size' => ComponentFontSize::LG,
                                        'wrap' => true,
                                        'color' => '#333333'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '📅 ' . $dayName,
                                        'size' => ComponentFontSize::MD,
                                        'color' => '#666666',
                                        'margin' => ComponentMargin::SM
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '⏰ ' . $nextCourse['time'],
                                        'size' => ComponentFontSize::MD,
                                        'color' => '#666666'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '🏢 ' . $nextCourse['location'],
                                        'size' => ComponentFontSize::MD,
                                        'weight' => ComponentFontWeight::BOLD,
                                        'color' => '#FF5551'
                                    ]),
                                    new FlexText([
                                        'type' => ComponentType::TEXT,
                                        'text' => '👨‍🏫 ' . $nextCourse['teacher'],
                                        'size' => ComponentFontSize::SM,
                                        'color' => '#666666'
                                    ]),
                                ]
                            ])
                        ]
                    ])
                ])
            ]);
        } else {
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '沒有下一節課程',
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '🎉 沒有下一節課程',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::XL,
                                'align' => 'center'
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '恭喜！接下來是自由時間，好好享受吧！',
                                'size' => ComponentFontSize::MD,
                                'align' => 'center',
                                'margin' => ComponentMargin::MD,
                                'color' => '#666666'
                            ])
                        ]
                    ])
                ])
            ]);
        }
    }

    private function createFunctionMenuMessage()
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => '功能選單',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '🤖 個人助理功能',
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::XL,
                            'color' => '#1DB446'
                        ]),
                        new FlexSeparator([
                            'type' => ComponentType::SEPARATOR,
                            'margin' => ComponentMargin::MD
                        ]),
                        new FlexBox([
                            'type' => ComponentType::BOX,
                            'layout' => ComponentLayout::VERTICAL,
                            'margin' => ComponentMargin::MD,
                            'spacing' => ComponentSpacing::MD,
                            'contents' => [
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '📅 課表',
                                    'size' => ComponentFontSize::MD,
                                    'weight' => ComponentFontWeight::BOLD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '查看完整的課程表',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666'
                                ]),
                                new FlexSeparator([
                                    'type' => ComponentType::SEPARATOR,
                                    'margin' => ComponentMargin::SM
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '📍 上課地點',
                                    'size' => ComponentFontSize::MD,
                                    'weight' => ComponentFontWeight::BOLD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '查看目前時間的課程地點',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666'
                                ]),
                                new FlexSeparator([
                                    'type' => ComponentType::SEPARATOR,
                                    'margin' => ComponentMargin::SM
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '📝 課程筆記',
                                    'size' => ComponentFontSize::MD,
                                    'weight' => ComponentFontWeight::BOLD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '查看課程筆記和學習資料',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666'
                                ]),
                                new FlexSeparator([
                                    'type' => ComponentType::SEPARATOR,
                                    'margin' => ComponentMargin::SM
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '💡 使用說明',
                                    'size' => ComponentFontSize::MD,
                                    'weight' => ComponentFontWeight::BOLD
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '支援智能語音識別，包含關鍵字即可例如：「請發送給我課表」、「現在在哪上課」、「數位邏輯筆記」、「第3堂課筆記」、「上週日筆記」、「上週日課程筆記」、「週六筆記」',
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666',
                                    'wrap' => true
                                ])
                            ]
                        ]),
                        new FlexBox([
                            'type' => ComponentType::BOX,
                            'layout' => ComponentLayout::VERTICAL,
                            'margin' => ComponentMargin::MD,
                            'padding' => '10px',
                            'backgroundColor' => '#f8f9fa',
                            'cornerRadius' => '5px',
                            'contents' => [
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '🎯 智能關鍵字',
                                    'size' => ComponentFontSize::SM,
                                    'weight' => ComponentFontWeight::BOLD,
                                    'color' => '#1DB446'
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '📅 課表相關：課表、課程表、時間表📍 地點相關：地點、位置、教室、在哪📝 筆記相關：筆記、第X堂課筆記、課程名稱筆記、上週日筆記、上週日課程筆記、週六筆記🤖 功能相關：功能、幫助、說明、你好',
                                    'size' => ComponentFontSize::XS,
                                    'color' => '#666666',
                                    'wrap' => true,
                                    'margin' => ComponentMargin::XS
                                ])
                            ]
                        ])
                    ]
                ])
            ])
        ]);
    }

    private function getAllCourses()
    {
        return [
            // 星期六課程
            6 => [
                ['name' => '體適能與健康促進一', 'teacher' => '黃嘉育老師', 'room' => '教室', 'periods' => [1, 2]],
                ['name' => '數位邏輯實習', 'teacher' => '張治平老師', 'room' => '1K502教室', 'periods' => [3, 4, 5]],
                ['name' => '電機工程概論', 'teacher' => '吳清章老師', 'room' => '1I201教室', 'periods' => [7, 8, 9]],
                ['name' => '中文寫作與應用一', 'teacher' => '蘇美文老師', 'room' => '1B1102教室', 'periods' => [10, 11]],
            ],
            // 星期日課程
            0 => [
                ['name' => '數位邏輯', 'teacher' => '翁玉麟老師', 'room' => '1J104教室', 'periods' => [1, 2]],
                ['name' => '基礎數學', 'teacher' => '李柏堅老師', 'room' => '1J104教室', 'periods' => [3, 4]],
                ['name' => '基礎數學', 'teacher' => '李柏堅老師', 'room' => '1J102教室', 'periods' => [5]],
            ]
        ];
    }

    private function getCurrentCourse($courses, $currentDay, $currentTime)
    {
        if (!isset($courses[$currentDay])) {
            return null;
        }

        $currentMinutes = $this->timeToMinutes($currentTime);

        foreach ($courses[$currentDay] as $course) {
            foreach ($course['periods'] as $period) {
                $periodTime = $this->getPeriodTime($period);
                if ($periodTime) {
                    [$startTime, $endTime] = explode(' - ', $periodTime);
                    $startMinutes = $this->timeToMinutes($startTime);
                    $endMinutes = $this->timeToMinutes($endTime);

                    if ($currentMinutes >= $startMinutes && $currentMinutes <= $endMinutes) {
                        return $course;
                    }
                }
            }
        }

        return null;
    }

    private function timeToMinutes($time)
    {
        [$hours, $minutes] = explode(':', $time);
        return $hours * 60 + $minutes;
    }

    private function getDayName($dayOfWeek)
    {
        $days = [
            0 => '星期日',
            1 => '星期一',
            2 => '星期二',
            3 => '星期三',
            4 => '星期四',
            5 => '星期五',
            6 => '星期六'
        ];
        return $days[$dayOfWeek] ?? '未知';
    }

    private function getPeriodTimeRange($periods)
    {
        if (empty($periods)) {
            return '';
        }

        $firstPeriod = min($periods);
        $lastPeriod = max($periods);

        $firstTime = $this->getPeriodTime($firstPeriod);
        $lastTime = $this->getPeriodTime($lastPeriod);

        if ($firstTime && $lastTime) {
            $startTime = explode(' - ', $firstTime)[0];
            $endTime = explode(' - ', $lastTime)[1];
            return "$startTime - $endTime";
        }

        return '';
    }

    /**
     * 獲取課程表資料
     */
    private function getScheduleData()
    {
        if (Storage::exists('schedule.json')) {
            $content = Storage::get('schedule.json');
            return json_decode($content, true);
        }

        return ['schedule' => []];
    }

    /**
     * 創建無課程表訊息
     */
    private function createNoScheduleMessage()
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => '課程表',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '📅 課程表',
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::XL,
                            'color' => '#1DB446'
                        ]),
                        new FlexSeparator([
                            'type' => ComponentType::SEPARATOR,
                            'margin' => ComponentMargin::MD
                        ]),
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '目前沒有課程表資料',
                            'size' => ComponentFontSize::MD,
                            'color' => '#666666',
                            'margin' => ComponentMargin::MD
                        ])
                    ]
                ])
            ])
        ]);
    }

    /**
     * 創建錯誤訊息
     */
    private function createErrorMessage($message)
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => '錯誤訊息',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '❌ 錯誤',
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::XL,
                            'color' => '#FF5551'
                        ]),
                        new FlexSeparator([
                            'type' => ComponentType::SEPARATOR,
                            'margin' => ComponentMargin::MD
                        ]),
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => $message,
                            'size' => ComponentFontSize::MD,
                            'color' => '#666666',
                            'margin' => ComponentMargin::MD,
                            'wrap' => true
                        ])
                    ]
                ])
            ])
        ]);
    }

    /**
     * 獲取當前課程
     */
    private function getCurrentCourseFromSchedule()
    {
        try {
            $scheduleData = $this->getScheduleData();
            $now = now()->setTimezone('Asia/Taipei');
            $currentDay = $this->getDayKeyFromNumber($now->dayOfWeek);
            $currentTime = $now->format('H:i');

            if (!isset($scheduleData['schedule'][$currentDay])) {
                return null;
            }

            foreach ($scheduleData['schedule'][$currentDay] as $course) {
                if ($this->isTimeInRange($currentTime, $course['time'])) {
                    return $course;
                }
            }

            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 獲取下一節課程
     */
    private function getNextCourseFromSchedule()
    {
        try {
            $scheduleData = $this->getScheduleData();
            $now = now()->setTimezone('Asia/Taipei');
            $currentTime = $now->format('H:i');

            // 先檢查今天剩餘的課程
            $currentDay = $this->getDayKeyFromNumber($now->dayOfWeek);
            $nextCourse = $this->findNextCourseInDay($scheduleData, $currentDay, $currentTime);

            if ($nextCourse) {
                $nextCourse['day'] = $now->dayOfWeek;
                return $nextCourse;
            }

            // 如果今天沒有下一節課，檢查接下來7天
            for ($i = 1; $i <= 7; $i++) {
                $nextDate = $now->copy()->addDays($i);
                $nextDay = $this->getDayKeyFromNumber($nextDate->dayOfWeek);

                if (isset($scheduleData['schedule'][$nextDay]) && !empty($scheduleData['schedule'][$nextDay])) {
                    $firstCourse = $scheduleData['schedule'][$nextDay][0];
                    $firstCourse['day'] = $nextDate->dayOfWeek;
                    return $firstCourse;
                }
            }

            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 在指定日期找到下一節課程
     */
    private function findNextCourseInDay($scheduleData, $dayKey, $currentTime)
    {
        if (!isset($scheduleData['schedule'][$dayKey])) {
            return null;
        }

        $currentMinutes = $this->timeToMinutes($currentTime);

        foreach ($scheduleData['schedule'][$dayKey] as $course) {
            // 從格式「第三節-第五節 (10:00-12:25)」中提取開始時間
            if (preg_match('/\((\d{2}:\d{2})-(\d{2}:\d{2})\)/', $course['time'], $matches)) {
                $startTime = $matches[1];
                $startMinutes = $this->timeToMinutes($startTime);

                // 如果課程開始時間在目前時間之後
                if ($startMinutes > $currentMinutes) {
                    return $course;
                }
            }
        }

        return null;
    }

    /**
     * 檢查時間是否在範圍內
     */
    private function isTimeInRange($currentTime, $timeRange)
    {
        // 從格式「第三節-第五節 (10:00-12:25)」中提取時間範圍
        if (preg_match('/\((\d{2}:\d{2})-(\d{2}:\d{2})\)/', $timeRange, $matches)) {
            $startTime = $matches[1];
            $endTime = $matches[2];

            $currentMinutes = $this->timeToMinutes($currentTime);
            $startMinutes = $this->timeToMinutes($startTime);
            $endMinutes = $this->timeToMinutes($endTime);

            return $currentMinutes >= $startMinutes && $currentMinutes <= $endMinutes;
        }

        return false;
    }

    /**
     * 根據數字獲取星期鍵值
     */
    private function getDayKeyFromNumber($dayOfWeek)
    {
        $days = [
            0 => 'sunday',
            1 => 'monday',
            2 => 'tuesday',
            3 => 'wednesday',
            4 => 'thursday',
            5 => 'friday',
            6 => 'saturday'
        ];
        return $days[$dayOfWeek] ?? '';
    }

    /**
     * 解析課表查詢請求
     */
    private function parseScheduleQuery($text)
    {
        $originalText = $text;
        $text = strtolower($text);

        // 首先檢查是否包含課表相關關鍵字，避免誤觸發
        $scheduleKeywords = [
            '課表', '課程表', '時間表', '上課時間', '課程', '上課', '有什麼課', '有課',
            '課', '節課', '堂課', '上什麼', '什麼課', '在哪上', '在哪裡上',
            '哪裡上課', '教室', '在哪上課', '課在'
        ];

        $hasScheduleKeyword = false;
        foreach ($scheduleKeywords as $keyword) {
            if (strpos($text, $keyword) !== false) {
                $hasScheduleKeyword = true;
                break;
            }
        }

        // 如果沒有課表相關關鍵字，不進行解析
        if (!$hasScheduleKeyword) {
            return null;
        }

        // 排除明顯非課表查詢的詞彙
        $excludeKeywords = [
            '找我', '給我', '拿', '帶', '取', '收據', '錢', '借', '還', '買', '賣',
            '吃', '喝', '玩', '看', '去', '來', '回', '走', '跑', '睡', '休息',
            '工作', '上班', '下班', '聚會', '約會', '見面', '電話', '訊息',
            '生日', '慶祝', '派對', '活動', '比賽', '演出'
        ];

        foreach ($excludeKeywords as $excludeWord) {
            if (strpos($text, $excludeWord) !== false) {
                return null;
            }
        }

        // 星期查詢：週六有什麼課、這週六的課表等
        if (preg_match('/(這?週|禮拜|星期)([一二三四五六日天])/u', $originalText, $matches)) {
            $dayMap = [
                '一' => 'monday', '二' => 'tuesday', '三' => 'wednesday',
                '四' => 'thursday', '五' => 'friday', '六' => 'saturday',
                '日' => 'sunday', '天' => 'sunday'
            ];
            $dayKey = $dayMap[$matches[2]] ?? null;
            if ($dayKey) {
                return [
                    'type' => 'weekday',
                    'day' => $dayKey,
                    'day_name' => $this->getDayName($this->getDayNumberFromKey($dayKey))
                ];
            }
        }

        // 日期查詢：26號有什麼課、9/27的課表、9-22課程等
        if (preg_match('/(\d{1,2})[\/\-月](\d{1,2})[號日]?/u', $originalText, $matches)) {
            $month = intval($matches[1]);
            $day = intval($matches[2]);
            $year = Carbon::now('Asia/Taipei')->year;
            
            // 如果是明年的日期（比如現在是12月，查詢1月）
            $currentMonth = Carbon::now('Asia/Taipei')->month;
            if ($month < $currentMonth && $currentMonth > 6) {
                $year++;
            }
            
            return [
                'type' => 'date',
                'year' => $year,
                'month' => $month,
                'day' => $day,
                'date' => Carbon::create($year, $month, $day, 0, 0, 0, 'Asia/Taipei')->format('Y-m-d'),
                'date_str' => $month . '/' . $day
            ];
        } elseif (preg_match('/(\d{1,2})號/u', $originalText, $matches)) {
            $day = intval($matches[1]);
            $currentMonth = Carbon::now('Asia/Taipei')->month;
            $year = Carbon::now('Asia/Taipei')->year;
            return [
                'type' => 'date',
                'year' => $year,
                'month' => $currentMonth,
                'day' => $day,
                'date' => Carbon::create($year, $currentMonth, $day, 0, 0, 0, 'Asia/Taipei')->format('Y-m-d'),
                'date_str' => $currentMonth . '/' . $day
            ];
        }

        // 節次查詢：第三堂課是什麼、第四節在哪上課等
        if (preg_match('/第?([一二三四五六七八九十\d]+)[節堂]?課?/u', $originalText, $matches)) {
            $periodMap = [
                '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
                '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10
            ];
            $periodNum = $periodMap[$matches[1]] ?? intval($matches[1]);

            // 檢查是否有指定星期
            $dayKey = null;
            if (preg_match('/(週|禮拜|星期)([一二三四五六日天])/u', $originalText, $dayMatches)) {
                $dayMap = [
                    '一' => 'monday', '二' => 'tuesday', '三' => 'wednesday',
                    '四' => 'thursday', '五' => 'friday', '六' => 'saturday',
                    '日' => 'sunday', '天' => 'sunday'
                ];
                $dayKey = $dayMap[$dayMatches[2]] ?? null;
            }

            return [
                'type' => 'period',
                'period' => $periodNum,
                'day' => $dayKey,
                'day_name' => $dayKey ? $this->getDayName($this->getDayNumberFromKey($dayKey)) : null
            ];
        }

        return null;
    }

    /**
     * 根據查詢結果創建回應訊息
     */
    private function createScheduleQueryMessage($queryResult)
    {
        switch ($queryResult['type']) {
            case 'weekday':
                return $this->createWeekdayScheduleMessage($queryResult);
            case 'date':
                return $this->createDateScheduleMessage($queryResult);
            case 'period':
                return $this->createPeriodScheduleMessage($queryResult);
            default:
                return $this->createNoResultMessage();
        }
    }

    /**
     * 創建星期課表訊息
     */
    private function createWeekdayScheduleMessage($queryResult)
    {
        $scheduleData = $this->getScheduleData();
        $dayKey = $queryResult['day'];
        $dayName = $queryResult['day_name'];

        if (!isset($scheduleData['schedule'][$dayKey]) || empty($scheduleData['schedule'][$dayKey])) {
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => $dayName . '沒有課程',
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '😴 ' . $dayName . '沒有課程',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::XL,
                                'align' => 'center'
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '這一天可以好好休息！',
                                'size' => ComponentFontSize::MD,
                                'align' => 'center',
                                'margin' => ComponentMargin::MD,
                                'color' => '#666666'
                            ])
                        ]
                    ])
                ])
            ]);
        }

        $courses = $scheduleData['schedule'][$dayKey];
        $contents = [
            new FlexText([
                'type' => ComponentType::TEXT,
                'text' => '📅 ' . $dayName . '課表',
                'weight' => ComponentFontWeight::BOLD,
                'size' => ComponentFontSize::XL,
                'color' => '#1DB446'
            ]),
            new FlexSeparator([
                'type' => ComponentType::SEPARATOR,
                'margin' => ComponentMargin::MD
            ])
        ];

        foreach ($courses as $course) {
            $contents[] = new FlexBox([
                'type' => ComponentType::BOX,
                'layout' => ComponentLayout::VERTICAL,
                'margin' => ComponentMargin::MD,
                'spacing' => ComponentSpacing::SM,
                'contents' => [
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => $course['course'],
                        'weight' => ComponentFontWeight::BOLD,
                        'size' => ComponentFontSize::MD,
                        'wrap' => true
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '⏰ ' . $course['time'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#666666'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '🏢 ' . $course['location'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#FF5551'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '👨‍🏫 ' . $course['teacher'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#666666'
                    ])
                ]
            ]);
            $contents[] = new FlexSeparator([
                'type' => ComponentType::SEPARATOR,
                'margin' => ComponentMargin::SM
            ]);
        }

        // 移除最後一個分隔線
        array_pop($contents);

        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => $dayName . '課表',
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => $contents
                ])
            ])
        ]);
    }

    /**
     * 創建日期課表訊息
     */
    private function createDateScheduleMessage($queryResult)
    {
        try {
            // 如果有 date 欄位就使用，否則使用原來的方式
            if (isset($queryResult['date'])) {
                $date = Carbon::parse($queryResult['date'], 'Asia/Taipei');
            } else {
                $year = isset($queryResult['year']) ? $queryResult['year'] : Carbon::now('Asia/Taipei')->year;
                $month = $queryResult['month'];
                $day = $queryResult['day'];
                $date = Carbon::create($year, $month, $day, 0, 0, 0, 'Asia/Taipei');
            }
            
            $dayOfWeek = $date->dayOfWeek;
            $dayKey = $this->getDayKeyFromNumber($dayOfWeek);
            $dayName = $this->getDayName($dayOfWeek);

            $queryResult['day'] = $dayKey;
            $queryResult['day_name'] = $dayName . ' (' . $queryResult['date_str'] . ')';

            return $this->createWeekdayScheduleMessage($queryResult);
        } catch (\Exception $e) {
            return $this->createNoResultMessage('無效的日期格式');
        }
    }

    /**
     * 創建節次課程訊息
     */
    private function createPeriodScheduleMessage($queryResult)
    {
        $scheduleData = $this->getScheduleData();
        $period = $queryResult['period'];

        if ($queryResult['day']) {
            // 查詢特定星期的特定節次
            $dayKey = $queryResult['day'];
            $dayName = $queryResult['day_name'];
            $course = $this->findCourseByPeriod($scheduleData, $dayKey, $period);

            if ($course) {
                return $this->createSingleCourseMessage($course, "第{$period}節課程 ({$dayName})");
            } else {
                return $this->createNoResultMessage("{$dayName}第{$period}節沒有課程");
            }
        } else {
            // 查詢本週所有第X節課程
            $results = [];
            foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $dayKey) {
                $course = $this->findCourseByPeriod($scheduleData, $dayKey, $period);
                if ($course) {
                    $dayName = $this->getDayName($this->getDayNumberFromKey($dayKey));
                    $results[] = [
                        'day' => $dayName,
                        'course' => $course
                    ];
                }
            }

            if (empty($results)) {
                return $this->createNoResultMessage("第{$period}節沒有任何課程");
            }

            return $this->createMultiplePeriodMessage($results, $period);
        }
    }

    /**
     * 根據節次查找課程
     */
    private function findCourseByPeriod($scheduleData, $dayKey, $period)
    {
        if (!isset($scheduleData['schedule'][$dayKey])) {
            return null;
        }

        foreach ($scheduleData['schedule'][$dayKey] as $course) {
            if ($this->isPeriodInTimeRange($period, $course['time'])) {
                return $course;
            }
        }

        return null;
    }

    /**
     * 檢查節次是否在時間範圍內
     */
    private function isPeriodInTimeRange($period, $timeRange)
    {
        // 從格式「第三節-第五節 (10:00-12:25)」中提取節次範圍
        if (preg_match('/第([一二三四五六七八九十]+)節[-到]?第?([一二三四五六七八九十]+)?節?/u', $timeRange, $matches)) {
            $periodMap = [
                '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
                '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10
            ];

            $startPeriod = $periodMap[$matches[1]] ?? 0;
            $endPeriod = isset($matches[2]) ? ($periodMap[$matches[2]] ?? $startPeriod) : $startPeriod;

            return $period >= $startPeriod && $period <= $endPeriod;
        }

        return false;
    }

    /**
     * 創建單一課程訊息
     */
    private function createSingleCourseMessage($course, $title)
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => $title,
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '📚 ' . $title,
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::LG,
                            'color' => '#1DB446'
                        ]),
                        new FlexSeparator([
                            'type' => ComponentType::SEPARATOR,
                            'margin' => ComponentMargin::MD
                        ]),
                        new FlexBox([
                            'type' => ComponentType::BOX,
                            'layout' => ComponentLayout::VERTICAL,
                            'margin' => ComponentMargin::MD,
                            'spacing' => ComponentSpacing::SM,
                            'contents' => [
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => $course['course'],
                                    'weight' => ComponentFontWeight::BOLD,
                                    'size' => ComponentFontSize::XL,
                                    'wrap' => true,
                                    'color' => '#333333'
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '⏰ ' . $course['time'],
                                    'size' => ComponentFontSize::MD,
                                    'color' => '#666666',
                                    'margin' => ComponentMargin::SM
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '🏢 ' . $course['location'],
                                    'size' => ComponentFontSize::MD,
                                    'weight' => ComponentFontWeight::BOLD,
                                    'color' => '#FF5551'
                                ]),
                                new FlexText([
                                    'type' => ComponentType::TEXT,
                                    'text' => '👨‍🏫 ' . $course['teacher'],
                                    'size' => ComponentFontSize::SM,
                                    'color' => '#666666'
                                ])
                            ]
                        ])
                    ]
                ])
            ])
        ]);
    }

    /**
     * 創建多個節次課程訊息
     */
    private function createMultiplePeriodMessage($results, $period)
    {
        $contents = [
            new FlexText([
                'type' => ComponentType::TEXT,
                'text' => "📚 第{$period}節課程",
                'weight' => ComponentFontWeight::BOLD,
                'size' => ComponentFontSize::XL,
                'color' => '#1DB446'
            ]),
            new FlexSeparator([
                'type' => ComponentType::SEPARATOR,
                'margin' => ComponentMargin::MD
            ])
        ];

        foreach ($results as $result) {
            $course = $result['course'];
            $dayName = $result['day'];

            $contents[] = new FlexBox([
                'type' => ComponentType::BOX,
                'layout' => ComponentLayout::VERTICAL,
                'margin' => ComponentMargin::MD,
                'spacing' => ComponentSpacing::SM,
                'contents' => [
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '📅 ' . $dayName,
                        'weight' => ComponentFontWeight::BOLD,
                        'size' => ComponentFontSize::MD,
                        'color' => '#1DB446'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => $course['course'],
                        'weight' => ComponentFontWeight::BOLD,
                        'size' => ComponentFontSize::MD,
                        'wrap' => true
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '🏢 ' . $course['location'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#FF5551'
                    ]),
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '👨‍🏫 ' . $course['teacher'],
                        'size' => ComponentFontSize::SM,
                        'color' => '#666666'
                    ])
                ]
            ]);
            $contents[] = new FlexSeparator([
                'type' => ComponentType::SEPARATOR,
                'margin' => ComponentMargin::SM
            ]);
        }

        // 移除最後一個分隔線
        array_pop($contents);

        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => "第{$period}節課程",
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => $contents
                ])
            ])
        ]);
    }

    /**
     * 創建無結果訊息
     */
    private function createNoResultMessage($message = '查無相關課程')
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => $message,
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '❌ ' . $message,
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::LG,
                            'align' => 'center'
                        ])
                    ]
                ])
            ])
        ]);
    }

    /**
     * 根據星期鍵值獲取數字
     */
    private function getDayNumberFromKey($dayKey)
    {
        $keyMap = [
            'sunday' => 0, 'monday' => 1, 'tuesday' => 2,
            'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6
        ];
        return $keyMap[$dayKey] ?? 0;
    }

    /**
     * 處理 postback 動作
     */
    private function handlePostbackAction($postbackData)
    {
        // 解析 postback 數據，格式如：action=show_full_content&note_id=123
        parse_str($postbackData, $data);
        
        if (!isset($data['action'])) {
            return null;
        }
        
        switch ($data['action']) {
            case 'show_full_content':
                if (isset($data['note_id'])) {
                    $noteId = intval($data['note_id']);
                    return $this->createFullContentMessage(['type' => 'full_content', 'note_id' => $noteId]);
                }
                break;
            case 'show_announcement':
                return $this->createAnnouncementNotesMessage();
            case 'download_file':
                if (isset($data['note_id']) && isset($data['file_id'])) {
                    return $this->createFileDownloadMessage($data['note_id'], $data['file_id']);
                }
                break;
            case 'download_old_file':
                if (isset($data['note_id'])) {
                    return $this->createOldFileDownloadMessage($data['note_id']);
                }
                break;
            default:
                return null;
        }
        return null;
    }

    /**
     * 創建檔案下載訊息（新版多檔案系統）
     */
    private function createFileDownloadMessage($noteId, $fileId)
    {
        try {
            $note = CourseNote::with('files')->find($noteId);

            if (!$note || !$note->is_active) {
                return $this->createNoNotesMessage('檔案不存在');
            }

            $file = $note->files()->find($fileId);
            if (!$file) {
                return $this->createNoNotesMessage('檔案不存在');
            }

            $downloadUrl = url("/notes/{$noteId}/files/{$fileId}/download");
            $fileIcon = $this->getFileIcon($file->mime_type);

            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '檔案下載 - ' . $file->file_name,
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '📁 檔案下載',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::LG,
                                'color' => '#1DB446'
                            ]),
                            new FlexSeparator([
                                'type' => ComponentType::SEPARATOR,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => $fileIcon . ' ' . $file->file_name,
                                'size' => ComponentFontSize::MD,
                                'wrap' => true,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '📚 ' . $note->course_name,
                                'size' => ComponentFontSize::SM,
                                'color' => '#666666',
                                'margin' => ComponentMargin::SM
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '點擊下方按鈕下載檔案',
                                'size' => ComponentFontSize::SM,
                                'color' => '#333333',
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexButton([
                                'type' => ComponentType::BUTTON,
                                'action' => new URIAction([
                                    'type' => 'uri',
                                    'uri' => $downloadUrl,
                                    'label' => '📥 下載檔案'
                                ]),
                                'style' => 'primary',
                                'color' => '#1DB446',
                                'margin' => ComponentMargin::MD
                            ])
                        ]
                    ])
                ])
            ]);

        } catch (\Exception $e) {
            Log::error('Error creating file download message', [
                'note_id' => $noteId,
                'file_id' => $fileId,
                'error' => $e->getMessage()
            ]);
            return $this->createNoNotesMessage('檔案下載失敗');
        }
    }

    /**
     * 創建檔案下載訊息（舊版單檔案系統）
     */
    private function createOldFileDownloadMessage($noteId)
    {
        try {
            $note = CourseNote::find($noteId);

            if (!$note || !$note->is_active || !$note->file_path) {
                return $this->createNoNotesMessage('檔案不存在');
            }

            $downloadUrl = url("/notes/{$noteId}/download");
            $fileIcon = $this->getFileIcon($note->mime_type ?? 'application/octet-stream');

            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '檔案下載 - ' . $note->file_name,
                'contents' => new FlexBubble([
                    'type' => ContainerType::BUBBLE,
                    'body' => new FlexBox([
                        'type' => ComponentType::BOX,
                        'layout' => ComponentLayout::VERTICAL,
                        'contents' => [
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '📁 檔案下載',
                                'weight' => ComponentFontWeight::BOLD,
                                'size' => ComponentFontSize::LG,
                                'color' => '#1DB446'
                            ]),
                            new FlexSeparator([
                                'type' => ComponentType::SEPARATOR,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => $fileIcon . ' ' . $note->file_name,
                                'size' => ComponentFontSize::MD,
                                'wrap' => true,
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '📚 ' . $note->course_name,
                                'size' => ComponentFontSize::SM,
                                'color' => '#666666',
                                'margin' => ComponentMargin::SM
                            ]),
                            new FlexText([
                                'type' => ComponentType::TEXT,
                                'text' => '點擊下方按鈕下載檔案',
                                'size' => ComponentFontSize::SM,
                                'color' => '#333333',
                                'margin' => ComponentMargin::MD
                            ]),
                            new FlexButton([
                                'type' => ComponentType::BUTTON,
                                'action' => new URIAction([
                                    'type' => 'uri',
                                    'uri' => $downloadUrl,
                                    'label' => '📥 下載檔案'
                                ]),
                                'style' => 'primary',
                                'color' => '#1DB446',
                                'margin' => ComponentMargin::MD
                            ])
                        ]
                    ])
                ])
            ]);

        } catch (\Exception $e) {
            Log::error('Error creating old file download message', [
                'note_id' => $noteId,
                'error' => $e->getMessage()
            ]);
            return $this->createNoNotesMessage('檔案下載失敗');
        }
    }

    /**
     * 解析筆記查詢請求
     */
    private function parseNoteQuery($text)
    {
        $originalText = $text;
        $text = strtolower($text);

        // 檢查是否包含筆記或公告相關關鍵字
        $noteKeywords = [
            '筆記', '筆记', '記錄', '记录', '資料', '资料', 'note', 'notes',
            '上課記錄', '課程記錄', '課堂筆記', '上課筆記', '公告', '通知', 'announcement'
        ];

        $hasNoteKeyword = false;
        foreach ($noteKeywords as $keyword) {
            if (strpos($text, strtolower($keyword)) !== false) {
                $hasNoteKeyword = true;
                break;
            }
        }

        if (!$hasNoteKeyword) {
            return null;
        }

        // 本週公告/筆記查詢：本週的公告、本週的筆記、本週公告、本週筆記
        if (preg_match('/本[週周].*(公告|通知)/u', $originalText)) {
            return [
                'type' => 'week_announcement',
                'is_current_week' => true
            ];
        }
        
        if (preg_match('/本[週周].*(筆記|記錄|課程)/u', $originalText)) {
            return [
                'type' => 'week_notes',
                'is_current_week' => true
            ];
        }

        // 週日/週六公告查詢：上週日公告、週六公告、上週六公告、本週日公告（支援「週」和「周」）
        // 修改：預設為本週，除非明確指定「上」
        if (preg_match('/(上|本)?[週周][日六].*(公告|通知)/u', $originalText, $matches)) {
            $isLastWeek = isset($matches[1]) && $matches[1] === '上';
            
            if (strpos($originalText, '週日') !== false || strpos($originalText, '周日') !== false) {
                return [
                    'type' => 'weekday_announcement',
                    'weekday' => 0, // 0 = Sunday
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週日' : '本週日'
                ];
            } elseif (strpos($originalText, '週六') !== false || strpos($originalText, '周六') !== false) {
                return [
                    'type' => 'weekday_announcement',
                    'weekday' => 6, // 6 = Saturday
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週六' : '本週六'
                ];
            }
        }

        // 週日/週六查詢：上週日筆記、週六筆記、上週六筆記、上週日課程筆記（支援「週」和「周」）
        // 修改：預設為本週，除非明確指定「上」
        if (preg_match('/(上|本)?[週周][日六]/u', $originalText, $matches)) {
            $isLastWeek = isset($matches[1]) && $matches[1] === '上';
            
            if (strpos($originalText, '週日') !== false || strpos($originalText, '周日') !== false) {
                return [
                    'type' => 'weekday',
                    'weekday' => 0, // 0 = Sunday
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週日' : '本週日'
                ];
            } elseif (strpos($originalText, '週六') !== false || strpos($originalText, '周六') !== false) {
                return [
                    'type' => 'weekday',
                    'weekday' => 6, // 6 = Saturday
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週六' : '本週六'
                ];
            }
        }

        // 更多自然語言支援：上週日課程筆記、本週六的筆記、週日課程記錄（支援「週」和「周」）
        if (preg_match('/(上|本)?[週周][日六].*(課程|筆記|記錄)/u', $originalText, $matches)) {
            $isLastWeek = isset($matches[1]) && $matches[1] === '上';
            
            if (strpos($originalText, '週日') !== false || strpos($originalText, '周日') !== false) {
                return [
                    'type' => 'weekday',
                    'weekday' => 0,
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週日' : '本週日'
                ];
            } elseif (strpos($originalText, '週六') !== false || strpos($originalText, '周六') !== false) {
                return [
                    'type' => 'weekday', 
                    'weekday' => 6,
                    'is_last_week' => $isLastWeek,
                    'weekday_name' => $isLastWeek ? '上週六' : '本週六'
                ];
            }
        }

        // 日期公告查詢：9/21公告、9/22的公告、12/1公告、10-5公告
        if (preg_match('/(\d{1,2})[\/\-月](\d{1,2})[號日]?.*(公告|通知)/u', $originalText, $matches)) {
            $month = intval($matches[1]);
            $day = intval($matches[2]);
            $year = Carbon::now('Asia/Taipei')->year;
            
            // 如果是明年的日期（比如現在是12月，查詢1月）
            $currentMonth = Carbon::now('Asia/Taipei')->month;
            if ($month < $currentMonth && $currentMonth > 6) {
                $year++;
            }
            
            return [
                'type' => 'date_announcement',
                'year' => $year,
                'month' => $month,
                'day' => $day,
                'date' => Carbon::create($year, $month, $day, 0, 0, 0, 'Asia/Taipei')->format('Y-m-d'),
                'date_str' => $month . '/' . $day
            ];
        }

        // 日期查詢：9/21的筆記、9/22筆記、12/1課程筆記、10-5的記錄
        if (preg_match('/(\d{1,2})[\/\-月](\d{1,2})[號日]?.*(筆記|記錄|課程)/u', $originalText, $matches)) {
            $month = intval($matches[1]);
            $day = intval($matches[2]);
            $year = Carbon::now('Asia/Taipei')->year;
            
            // 如果是明年的日期（比如現在是12月，查詢1月）
            $currentMonth = Carbon::now('Asia/Taipei')->month;
            if ($month < $currentMonth && $currentMonth > 6) {
                $year++;
            }
            
            return [
                'type' => 'date',
                'year' => $year,
                'month' => $month,
                'day' => $day,
                'date' => Carbon::create($year, $month, $day, 0, 0, 0, 'Asia/Taipei')->format('Y-m-d'),
                'date_str' => $month . '/' . $day
            ];
        }

        // 號數查詢：21號的筆記、15號筆記、3號記錄（預設當月）
        if (preg_match('/(\d{1,2})號.*(筆記|記錄|課程)/u', $originalText, $matches)) {
            $day = intval($matches[1]);
            $today = Carbon::now('Asia/Taipei');
            $currentMonth = $today->month;
            $year = $today->year;
            
            return [
                'type' => 'date',
                'year' => $year,
                'month' => $currentMonth,
                'day' => $day,
                'date' => Carbon::create($year, $currentMonth, $day, 0, 0, 0, 'Asia/Taipei')->format('Y-m-d'),
                'date_str' => $currentMonth . '/' . $day
            ];
        }

        // 昨天/今天/前天公告查詢：昨天公告、今天的公告、前天公告、今日公告
        if (preg_match('/(昨天|今天|今日|前天).*(公告|通知)/u', $originalText, $matches)) {
            $dayType = $matches[1];
            $today = Carbon::now('Asia/Taipei');

            switch ($dayType) {
                case '昨天':
                    $targetDate = $today->copy()->subDay();
                    $dayName = '昨天';
                    break;
                case '今天':
                case '今日':
                    $targetDate = $today->copy();
                    $dayName = '今天';
                    break;
                case '前天':
                    $targetDate = $today->copy()->subDays(2);
                    $dayName = '前天';
                    break;
                default:
                    return null;
            }
            
            return [
                'type' => 'relative_date_announcement',
                'date' => $targetDate->format('Y-m-d'),
                'day_name' => $dayName,
                'month' => intval($targetDate->format('n')),
                'day' => intval($targetDate->format('j'))
            ];
        }

        // 昨天/今天/前天查詢：昨天筆記、今天的課程筆記、前天記錄、今日筆記、今日公告
        if (preg_match('/(昨天|今天|今日|前天).*(筆記|記錄|課程)/u', $originalText, $matches)) {
            $dayType = $matches[1];
            $today = Carbon::now('Asia/Taipei');

            switch ($dayType) {
                case '昨天':
                    $targetDate = $today->copy()->subDay();
                    $dayName = '昨天';
                    break;
                case '今天':
                case '今日':
                    $targetDate = $today->copy();
                    $dayName = '今天';
                    break;
                case '前天':
                    $targetDate = $today->copy()->subDays(2);
                    $dayName = '前天';
                    break;
                default:
                    return null;
            }
            
            return [
                'type' => 'relative_date',
                'date' => $targetDate->format('Y-m-d'),
                'day_name' => $dayName,
                'month' => intval($targetDate->format('n')),
                'day' => intval($targetDate->format('j'))
            ];
        }

        // 簡化的昨天/今天/前天查詢：昨天、今天、前天
        if (preg_match('/^(昨天|今天|前天)$/u', $originalText)) {
            $dayType = $originalText;
            $today = Carbon::now('Asia/Taipei');
            
            switch ($dayType) {
                case '昨天':
                    $targetDate = $today->copy()->subDay();
                    $dayName = '昨天';
                    break;
                case '今天':
                    $targetDate = $today->copy();
                    $dayName = '今天';
                    break;
                case '前天':
                    $targetDate = $today->copy()->subDays(2);
                    $dayName = '前天';
                    break;
                default:
                    return null;
            }
            
            return [
                'type' => 'relative_date',
                'date' => $targetDate->format('Y-m-d'),
                'day_name' => $dayName,
                'month' => intval($targetDate->format('n')),
                'day' => intval($targetDate->format('j'))
            ];
        }

        // 日期 + 節次查詢：9/27第3堂課筆記、今天第2節課的筆記
        if (preg_match('/(\d{1,2})[\/\-月](\d{1,2})[號日]?.*第?([一二三四五六七八\d]+)[節堂]/u', $originalText, $matches)) {
            $month = intval($matches[1]);
            $day = intval($matches[2]);
            $periodNum = $this->convertPeriodToNumber($matches[3]);

            return [
                'type' => 'date_period',
                'month' => $month,
                'day' => $day,
                'period' => $periodNum,
                'date_str' => $month . '/' . $day
            ];
        }

        // 節次查詢：第3堂課筆記、第二節的筆記
        if (preg_match('/第?([一二三四五六七八九十\d]+)[節堂].*筆記/u', $originalText, $matches)) {
            $periodNum = $this->convertPeriodToNumber($matches[1]);

            return [
                'type' => 'period',
                'period' => $periodNum
            ];
        }

        // 標籤查詢：為幾分筆記、重要筆記、考試筆記等
        if (preg_match('/([^\s]+)筆記$/u', $originalText, $matches)) {
            $tag = trim($matches[1]);
            
            // 過濾掉明顯非標籤的詞彙
            $nonTagWords = [
                '今天', '今日', '明天', '昨天', '前天', '現在', '等等', '第', '節', '堂', '課',
                '的', '有', '沒有', '查看', '看', '給我', '所有', '全部', '全部的',
                '上週', '本週', '週日', '週六', '周日', '周六', '上週日', '上週六',
                '本週日', '本週六', '上周日', '上周六', '本周日', '本周六'
            ];
            
            // 過濾掉數字+號的組合
            if (preg_match('/^\d{1,2}號$/', $tag)) {
                return null;
            }
            
            // 過濾掉日期格式
            if (preg_match('/^\d{1,2}[\/\-月]\d{1,2}[號日]?$/', $tag)) {
                return null;
            }
            
            // 過濾掉週末相關詞彙
            if (preg_match('/(上|本)?[週周][日六]/', $tag)) {
                return null;
            }
            
            // 過濾掉明顯的課程查詢（包含課程相關詞彙）
            if (preg_match('/(課程|上課|課堂)/', $tag)) {
                return null;
            }
            
            if (!in_array($tag, $nonTagWords) && strlen($tag) >= 1) {
                return [
                    'type' => 'tag',
                    'tag' => $tag
                ];
            }
        }

        // 課程名稱查詢：數位邏輯筆記、基礎數學的筆記
        if (preg_match('/([^\s]+).*筆記/u', $originalText, $matches)) {
            $courseName = trim($matches[1]);
            // 過濾掉常見的非課程名稱詞彙
            $filterWords = ['今天', '明天', '昨天', '前天', '現在', '等等', '第', '節', '堂', '課', '的', '有', '沒有', '查看', '看', '給我'];
            
            // 過濾掉數字+號的組合（如：21號、15號等）
            if (preg_match('/^\d{1,2}號$/', $courseName)) {
                return null;
            }
            
            if (!in_array($courseName, $filterWords) && strlen($courseName) > 1) {
                return [
                    'type' => 'course',
                    'course_name' => $courseName
                ];
            }
        }

        // 通用筆記查詢
        if ($this->containsKeywords($text, ['筆記', '記錄', 'notes'])) {
            return [
                'type' => 'all',
            ];
        }

        return null;
    }

    /**
     * 轉換中文數字到阿拉伯數字
     */
    private function convertPeriodToNumber($period)
    {
        $periodMap = [
            '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
            '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10
        ];
        return $periodMap[$period] ?? intval($period);
    }

    /**
     * 創建筆記查詢回應訊息
     */
    private function createNoteQueryMessage($noteQuery)
    {
        switch ($noteQuery['type']) {
            case 'weekday':
                return $this->createWeekdayNotesMessage($noteQuery);
            case 'weekday_announcement':
                return $this->createWeekdayAnnouncementMessage($noteQuery);
            case 'week_notes':
                return $this->createWeekNotesMessage($noteQuery);
            case 'week_announcement':
                return $this->createWeekAnnouncementMessage($noteQuery);
            case 'relative_date':
                return $this->createRelativeDateNotesMessage($noteQuery);
            case 'relative_date_announcement':
                return $this->createRelativeDateAnnouncementMessage($noteQuery);
            case 'date':
                return $this->createDateNotesMessage($noteQuery);
            case 'date_announcement':
                return $this->createDateAnnouncementMessage($noteQuery);
            case 'date_period':
                return $this->createDatePeriodNotesMessage($noteQuery);
            case 'period':
                return $this->createPeriodNotesMessage($noteQuery);
            case 'tag':
                return $this->createTagNotesMessage($noteQuery);
            case 'course':
                return $this->createCourseNotesMessage($noteQuery);
            case 'all':
                return $this->createAllNotesMessage();
            default:
                return null; // 沒有找到時不顯示任何訊息
        }
    }

    /**
     * 創建完整內容訊息
     */
    private function createFullContentMessage($noteQuery)
    {
        try {
            $noteId = $noteQuery['note_id'];
            $note = CourseNote::with('files')->find($noteId);
            
            if (!$note || !$note->is_active) {
                return null; // 找不到筆記時不顯示任何訊息
            }
            
            $contentItems = [
                new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => $note->title,
                    'weight' => ComponentFontWeight::BOLD,
                    'size' => ComponentFontSize::LG,
                    'wrap' => true,
                    'color' => '#333333'
                ]),
                new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📚 ' . $note->course_name,
                    'size' => ComponentFontSize::SM,
                    'color' => '#1DB446',
                    'margin' => ComponentMargin::SM
                ])
            ];

            if ($note->course_period) {
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📖 第' . $note->course_period . '堂課',
                    'size' => ComponentFontSize::SM,
                    'color' => '#666666'
                ]);
            }

            if ($note->note_date) {
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📅 ' . $note->note_date->format('Y/m/d'),
                    'size' => ComponentFontSize::SM,
                    'color' => '#666666'
                ]);
            }

            // 顯示標籤
            if ($note->tags && count($note->tags) > 0) {
                $tagsText = implode(' ', array_map(function($tag) {
                    return '#' . $tag;
                }, $note->tags));
                
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '🏷️ ' . $tagsText,
                    'size' => ComponentFontSize::SM,
                    'color' => '#0066cc',
                    'wrap' => true
                ]);
            }

            // 顯示完整內容
            if ($note->content) {
                $contentItems[] = new FlexSeparator([
                    'type' => ComponentType::SEPARATOR,
                    'margin' => ComponentMargin::MD
                ]);
                
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📝 完整內容',
                    'weight' => ComponentFontWeight::BOLD,
                    'size' => ComponentFontSize::MD,
                    'color' => '#333333',
                    'margin' => ComponentMargin::SM
                ]);
                
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => $note->content,
                    'size' => ComponentFontSize::SM,
                    'color' => '#333333',
                    'wrap' => true,
                    'margin' => ComponentMargin::SM
                ]);
            }

            // 顯示檔案信息
            if ($note->files && $note->files->count() > 0) {
                $contentItems[] = new FlexSeparator([
                    'type' => ComponentType::SEPARATOR,
                    'margin' => ComponentMargin::MD
                ]);
                
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📎 附件檔案',
                    'weight' => ComponentFontWeight::BOLD,
                    'size' => ComponentFontSize::MD,
                    'color' => '#333333',
                    'margin' => ComponentMargin::SM
                ]);
                
                foreach ($note->files as $file) {
                    $contentItems[] = new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '• ' . $file->file_name . ' (' . $file->formatted_size . ')',
                        'size' => ComponentFontSize::XS,
                        'color' => '#666666',
                        'margin' => ComponentMargin::XS
                    ]);
                }
            } elseif ($note->file_name) {
                $contentItems[] = new FlexSeparator([
                    'type' => ComponentType::SEPARATOR,
                    'margin' => ComponentMargin::MD
                ]);
                
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📎 ' . $note->file_name,
                    'size' => ComponentFontSize::SM,
                    'color' => '#0066cc',
                    'margin' => ComponentMargin::SM
                ]);
            }

            $bubbleConfig = [
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => $contentItems
                ])
            ];

            // 檢查是否有圖片，添加圖片查看按鈕
            $hasImages = false;
            $totalImages = 0;
            
            if ($note->files && $note->files->count() > 0) {
                $imageFiles = $note->files->filter(function($file) {
                    return strpos($file->mime_type, 'image/') === 0;
                });
                $totalImages = $imageFiles->count();
                $hasImages = $totalImages > 0;
            } elseif ($note->file_path && $note->is_image) {
                $totalImages = 1;
                $hasImages = true;
            }
            
            if ($hasImages) {
                $bubbleConfig['footer'] = new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexButton([
                            'type' => ComponentType::BUTTON,
                            'action' => new URIAction([
                                'type' => 'uri',
                                'uri' => secure_url("/note/{$note->id}/images"),
                                'label' => "📷 查看全部圖片 ({$totalImages})"
                            ]),
                            'style' => 'primary',
                            'color' => '#1DB446'
                        ])
                    ],
                    'spacing' => ComponentSpacing::SM
                ]);
            }

            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => '完整筆記內容 - ' . $note->title,
                'contents' => new FlexBubble($bubbleConfig)
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error creating full content message', ['error' => $e->getMessage()]);
            return null; // 查詢完整內容錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建週日/週六筆記訊息
     */
    private function createWeekdayNotesMessage($noteQuery)
    {
        try {
            $weekday = $noteQuery['weekday'];
            $isLastWeek = $noteQuery['is_last_week'];
            $weekdayName = $noteQuery['weekday_name'];
            
            // 計算目標日期 (使用 UTC+8 時區)
            $now = Carbon::now('Asia/Taipei');
            
            if ($weekday === 0) { // 週日
                if ($isLastWeek) {
                    $targetDate = $now->copy()->previous(Carbon::SUNDAY);
                } else {
                    // 本週日：實際上是上週日（因為一週從週一開始）
                    if ($now->dayOfWeek == Carbon::SUNDAY) {
                        $targetDate = $now->copy(); // 今天就是週日
                    } else {
                        // 找上週日（一週從週一開始，所以本週日實際是上週日）
                        $targetDate = $now->copy()->previous(Carbon::SUNDAY);
                    }
                }
            } else { // 週六
                if ($isLastWeek) {
                    $targetDate = $now->copy()->previous(Carbon::SATURDAY);
                } else {
                    // 本週六：如果今天是週六，則為今天；否則找這一週的週六
                    if ($now->dayOfWeek == Carbon::SATURDAY) {
                        $targetDate = $now->copy(); // 今天就是週六
                    } else {
                        // 找這一週的週六（週一到週六為本週）
                        $startOfWeek = $now->copy()->startOfWeek(); // 週一
                        $targetDate = $startOfWeek->addDays(5); // 週一+5天=週六
                    }
                }
            }
            
            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate->format('Y-m-d'))
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('course_period', 'asc')
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$weekdayName}課程筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建相對日期筆記訊息（昨天/今天/前天）
     */
    private function createRelativeDateNotesMessage($noteQuery)
    {
        try {
            $targetDate = $noteQuery['date'];
            $dayName = $noteQuery['day_name'];

            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate)
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('course_period', 'asc')
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$dayName}課程筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建日期筆記訊息（9/21的筆記）
     */
    private function createDateNotesMessage($noteQuery)
    {
        try {
            $targetDate = $noteQuery['date'];
            $dateStr = $noteQuery['date_str'];

            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate)
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('course_period', 'asc')
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$dateStr}課程筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建日期+節次筆記訊息
     */
    private function createDatePeriodNotesMessage($noteQuery)
    {
        try {
            $year = now('Asia/Taipei')->year;
            $month = $noteQuery['month'];
            $day = $noteQuery['day'];
            $period = $noteQuery['period'];

            $date = Carbon::create($year, $month, $day);
            $notes = CourseNote::with('files')
                              ->where('note_date', $date->format('Y-m-d'))
                              ->where('course_period', $period)
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$noteQuery['date_str']}第{$period}堂課筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建節次筆記訊息
     */
    private function createPeriodNotesMessage($noteQuery)
    {
        try {
            $period = $noteQuery['period'];
            $notes = CourseNote::with('files')
                              ->where('course_period', $period)
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('note_date', 'desc')
                              ->limit(10)
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "第{$period}堂課筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建課程筆記訊息
     */
    private function createCourseNotesMessage($noteQuery)
    {
        try {
            $courseName = $noteQuery['course_name'];
            $notes = CourseNote::with('files')
                              ->where('course_name', 'like', "%{$courseName}%")
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('note_date', 'desc')
                              ->limit(10)
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$courseName}筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建公告訊息
     */
    private function createAnnouncementNotesMessage()
    {
        try {
            $notes = CourseNote::with('files')
                ->announcements()
                ->active()
                ->orderBy('note_date', 'desc')
                ->limit(10)
                ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有公告時不顯示任何訊息
            }
            return $this->createNotesFlexMessage($notes, '最新公告');
        } catch (\Exception $e) {
            return null; // 查詢公告錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建週日/週六公告訊息
     */
    private function createWeekdayAnnouncementMessage($noteQuery)
    {
        try {
            $weekday = $noteQuery['weekday'];
            $isLastWeek = $noteQuery['is_last_week'];
            $weekdayName = $noteQuery['weekday_name'];

            // 計算目標日期
            $today = Carbon::now('Asia/Taipei');
            
            if ($weekday == 0) { // 週日
                if ($isLastWeek) {
                    $targetDate = $today->copy()->previous(Carbon::SUNDAY);
                } else {
                    // 本週日：實際上是上週日（因為一週從週一開始）
                    if ($today->dayOfWeek == Carbon::SUNDAY) {
                        $targetDate = $today->copy(); // 今天就是週日
                    } else {
                        // 找上週日（一週從週一開始，所以本週日實際是上週日）
                        $targetDate = $today->copy()->previous(Carbon::SUNDAY);
                    }
                }
            } elseif ($weekday == 6) { // 週六
                if ($isLastWeek) {
                    $targetDate = $today->copy()->previous(Carbon::SATURDAY);
                } else {
                    // 本週六：如果今天是週六，則為今天；否則找這一週的週六
                    if ($today->dayOfWeek == Carbon::SATURDAY) {
                        $targetDate = $today->copy(); // 今天就是週六
                    } else {
                        // 找這一週的週六（週一到週六為本週）
                        $startOfWeek = $today->copy()->startOfWeek(); // 週一
                        $targetDate = $startOfWeek->addDays(5); // 週一+5天=週六
                    }
                }
            }

            Log::info('Searching for weekday announcements', [
                'weekday' => $weekday,
                'target_date' => $targetDate->format('Y-m-d'),
                'weekday_name' => $weekdayName
            ]);

            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate->format('Y-m-d'))
                              ->announcements()
                              ->active()
                              ->orderBy('created_at', 'desc')
                              ->get();

            Log::info('Weekday announcement search result', [
                'count' => $notes->count(),
                'target_date' => $targetDate->format('Y-m-d')
            ]);

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            $flexMessage = $this->createNotesFlexMessage($notes, "{$weekdayName}公告");
            Log::info('Created weekday announcement message', [
                'notes_count' => $notes->count(),
                'title' => "{$weekdayName}公告"
            ]);
            
            return $flexMessage;
        } catch (\Exception $e) {
            Log::error('Error in createWeekdayAnnouncementMessage', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建相對日期公告訊息（昨天/今天/前天公告）
     */
    private function createRelativeDateAnnouncementMessage($noteQuery)
    {
        try {
            $targetDate = $noteQuery['date'];
            $dayName = $noteQuery['day_name'];
            
            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate)
                              ->announcements()
                              ->active()
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$dayName}公告");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建日期公告訊息（9/21公告）
     */
    private function createDateAnnouncementMessage($noteQuery)
    {
        try {
            $targetDate = $noteQuery['date'];
            $dateStr = $noteQuery['date_str'];
            
            $notes = CourseNote::with('files')
                              ->whereDate('note_date', $targetDate)
                              ->announcements()
                              ->active()
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "{$dateStr}公告");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建標籤筆記訊息
     */
    private function createTagNotesMessage($noteQuery)
    {
        try {
            $tag = $noteQuery['tag'];
            
            $notes = CourseNote::with('files')
                              ->withTag($tag)
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('note_date', 'desc')
                              ->limit(10)
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "「{$tag}」標籤筆記");
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建所有筆記訊息
     */
    private function createAllNotesMessage()
    {
        try {
            $notes = CourseNote::with('files')
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('note_date', 'desc')
                              ->limit(10)
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, '最近的課程筆記');
        } catch (\Exception $e) {
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 根據檔案類型獲取對應圖標
     */
    private function getFileIcon($mimeType)
    {
        if (strpos($mimeType, 'application/pdf') === 0) {
            return '📄';
        } elseif (strpos($mimeType, 'application/zip') === 0 ||
                  strpos($mimeType, 'application/x-rar') === 0 ||
                  strpos($mimeType, 'application/x-7z') === 0) {
            return '🗜️';
        } elseif (strpos($mimeType, 'application/msword') === 0 ||
                  strpos($mimeType, 'application/vnd.openxmlformats-officedocument.wordprocessingml') === 0) {
            return '📝';
        } elseif (strpos($mimeType, 'text/') === 0) {
            return '📃';
        } elseif (strpos($mimeType, 'audio/') === 0) {
            return '🎵';
        } elseif (strpos($mimeType, 'video/') === 0) {
            return '🎬';
        } else {
            return '📎';
        }
    }

    /**
     * 創建筆記Flex訊息
     */
    private function createNotesFlexMessage($notes, $title)
    {
    $bubbles = [];
    // 為了避免超過 LINE Flex Carousel 的上限（最多10個bubble），做總量限制
    $maxTotalBubbles = 10;

    // 新增課程選擇清單時，插入「公告」bubble
    if ($title === '課程選擇') {
        $bubbles[] = new FlexBubble([
            'type' => ContainerType::BUBBLE,
            'body' => new FlexBox([
                'type' => ComponentType::BOX,
                'layout' => ComponentLayout::VERTICAL,
                'contents' => [
                    new FlexText([
                        'type' => ComponentType::TEXT,
                        'text' => '📢 公告',
                        'weight' => ComponentFontWeight::BOLD,
                        'size' => ComponentFontSize::LG,
                        'color' => '#0084ff',
                        'align' => 'center'
                    ]),
                    new FlexSeparator([
                        'type' => ComponentType::SEPARATOR,
                        'margin' => ComponentMargin::MD
                    ]),
                    new FlexButton([
                        'type' => ComponentType::BUTTON,
                        'action' => new PostbackAction([
                            'type' => 'postback',
                            'data' => 'action=show_announcement',
                            'label' => '查看公告'
                        ]),
                        'style' => 'primary',
                        'color' => '#0084ff',
                        'margin' => ComponentMargin::MD
                    ])
                ]
            ])
        ]);
    }

        foreach ($notes as $note) {
            // 載入files關係
            $note->load('files');
            
            $contentItems = [
                new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => $note->title,
                    'weight' => ComponentFontWeight::BOLD,
                    'size' => ComponentFontSize::LG,
                    'wrap' => true,
                    'color' => '#333333'
                ]),
                new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📚 ' . $note->course_name,
                    'size' => ComponentFontSize::SM,
                    'color' => '#1DB446',
                    'margin' => ComponentMargin::SM
                ])
            ];

            if ($note->course_period) {
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📖 第' . $note->course_period . '堂課',
                    'size' => ComponentFontSize::SM,
                    'color' => '#666666'
                ]);
            }

            if ($note->note_date) {
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => '📅 ' . $note->note_date->format('Y/m/d'),
                    'size' => ComponentFontSize::SM,
                    'color' => '#666666'
                ]);
            }

            // 檢查是否有圖片檔案
            $hasImages = false;
            $imageFiles = collect();
            
            // 檢查多檔案中的圖片
            if ($note->files && $note->files->count() > 0) {
                $imageFiles = $note->files->filter(function($file) {
                    return strpos($file->mime_type, 'image/') === 0;
                });
                $hasImages = $imageFiles->count() > 0;
            }
            
            // 檢查舊版單檔案格式的圖片
            if (!$hasImages && $note->file_path && $note->is_image) {
                $hasImages = true;
            }

            // 如果有圖片，添加圖片顯示
            if ($hasImages) {
                $contentItems[] = new FlexSeparator([
                    'type' => ComponentType::SEPARATOR,
                    'margin' => ComponentMargin::SM
                ]);
                
                if ($imageFiles->count() > 0) {
                    // 多檔案圖片顯示
                    $firstImage = $imageFiles->first();
                    $imageUrl = $this->getFileUrl($firstImage->file_path);
                    
                    // Debug圖片URL
                    Log::info('Image URL debug', [
                        'file_path' => $firstImage->file_path,
                        'imageUrl' => $imageUrl,
                        'url_length' => strlen($imageUrl ?? ''),
                        'has_http' => strpos($imageUrl ?? '', 'http') === 0
                    ]);
                    
                    if ($imageUrl) {
                        $contentItems[] = new FlexImage([
                            'type' => ComponentType::IMAGE,
                            'url' => $imageUrl,
                            'size' => 'full',
                            'aspectRatio' => '16:9',
                            'aspectMode' => 'cover',
                            'margin' => ComponentMargin::SM
                        ]);
                    }
                    
                    if ($imageFiles->count() > 1) {
                        $contentItems[] = new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => "📷 共 {$imageFiles->count()} 張圖片",
                            'size' => ComponentFontSize::XS,
                            'color' => '#0066cc',
                            'margin' => ComponentMargin::XS
                        ]);
                    }
                } elseif ($note->file_path) {
                    // 舊版單檔案圖片顯示
                    $imageUrl = $this->getFileUrl($note->file_path);
                    
                    if ($imageUrl) {
                        $contentItems[] = new FlexImage([
                            'type' => ComponentType::IMAGE,
                            'url' => $imageUrl,
                            'size' => 'full',
                            'aspectRatio' => '16:9',
                            'aspectMode' => 'cover',
                            'margin' => ComponentMargin::SM
                        ]);
                    }
                }
            }

            if ($note->content) {
                $content = mb_substr($note->content, 0, 100) . (mb_strlen($note->content) > 100 ? '...' : '');
                if (!$hasImages) {
                    $contentItems[] = new FlexSeparator([
                        'type' => ComponentType::SEPARATOR,
                        'margin' => ComponentMargin::SM
                    ]);
                }
                $contentItems[] = new FlexText([
                    'type' => ComponentType::TEXT,
                    'text' => $content,
                    'size' => ComponentFontSize::SM,
                    'color' => '#333333',
                    'wrap' => true,
                    'margin' => ComponentMargin::SM
                ]);
            }

            // 顯示非圖片檔案作為下載按鈕
            $nonImageFiles = collect();
            if ($note->files && $note->files->count() > 0) {
                $nonImageFiles = $note->files->filter(function($file) {
                    return strpos($file->mime_type, 'image/') !== 0;
                });
            }

            if ($nonImageFiles->count() > 0) {
                // 為每個檔案創建下載按鈕
                foreach ($nonImageFiles as $file) {
                    $fileIcon = $this->getFileIcon($file->mime_type);
                    $fileName = mb_substr($file->file_name, 0, 15) . (mb_strlen($file->file_name) > 15 ? '...' : '');

                    $contentItems[] = new FlexButton([
                        'type' => ComponentType::BUTTON,
                        'action' => new PostbackAction([
                            'type' => 'postback',
                            'data' => "action=download_file&note_id={$note->id}&file_id={$file->id}",
                            'label' => $fileIcon . ' ' . $fileName
                        ]),
                        'style' => 'primary',
                        'color' => '#0066cc',
                        'margin' => ComponentMargin::XS
                    ]);
                }
            } elseif ($note->file_name && !$note->is_image) {
                // 舊版單檔案系統的下載按鈕
                $fileIcon = $this->getFileIcon($note->mime_type ?? 'application/octet-stream');
                $fileName = mb_substr($note->file_name, 0, 15) . (mb_strlen($note->file_name) > 15 ? '...' : '');

                $contentItems[] = new FlexButton([
                    'type' => ComponentType::BUTTON,
                    'action' => new PostbackAction([
                        'type' => 'postback',
                        'data' => "action=download_old_file&note_id={$note->id}",
                        'label' => $fileIcon . ' ' . $fileName
                    ]),
                    'style' => 'primary',
                    'color' => '#0066cc',
                    'margin' => ComponentMargin::XS
                ]);
            }

            // 主要內容（含首張圖）
            $bubbleConfig = [
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => $contentItems
                ])
            ];
            
            // 如果有圖片，添加「查看全部圖片」按鈕
            $totalImages = 0;
            if (isset($imageFiles) && $imageFiles->count() > 0) {
                $totalImages = $imageFiles->count();
            } elseif ($note->file_path && $note->is_image) {
                $totalImages = 1;
            }
            
            // 準備按鈕陣列
            $footerButtons = [];
            
            // 只有當內容超過100字符時才添加「顯示完整內容」按鈕
            if ($note->content && mb_strlen($note->content) > 100) {
                $footerButtons[] = new FlexButton([
                    'type' => ComponentType::BUTTON,
                    'action' => new PostbackAction([
                        'type' => 'postback',
                        'data' => "action=show_full_content&note_id={$note->id}",
                        'label' => "📝 顯示完整內容"
                    ]),
                    'style' => 'primary',
                    'color' => '#0084ff'
                ]);
            }
            
            // 如果有圖片，添加「查看全部圖片」按鈕
            if ($totalImages > 0) {
                $footerButtons[] = new FlexButton([
                    'type' => ComponentType::BUTTON,
                    'action' => new URIAction([
                        'type' => 'uri',
                        'uri' => secure_url("/note/{$note->id}/images"),
                        'label' => "📷 查看圖片 ({$totalImages})"
                    ]),
                    'style' => 'primary',
                    'color' => '#1DB446'
                ]);
            }
            
            // 添加footer
            if (count($footerButtons) > 0) {
                $bubbleConfig['footer'] = new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => $footerButtons,
                    'spacing' => ComponentSpacing::SM
                ]);
            }
            
            $mainBubble = new FlexBubble($bubbleConfig);

            // 添加主卡片到bubble列表
            if (count($bubbles) < $maxTotalBubbles) {
                $bubbles[] = $mainBubble;
            }

            // 預設只顯示一張圖片，不再自動生成額外的圖片卡片
            // 用戶可以點擊「查看全部圖片」按鈕來查看所有圖片
        }

        if (count($bubbles) === 1) {
            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => $title,
                'contents' => $bubbles[0]
            ]);
        } else {
            $carousel = new FlexCarousel([
                'type' => ContainerType::CAROUSEL,
                'contents' => $bubbles
            ]);

            return new FlexMessage([
                'type' => MessageType::FLEX,
                'altText' => $title,
                'contents' => $carousel
            ]);
        }
    }

    /**
     * 創建無筆記訊息
     */
    private function createNoNotesMessage($message = '沒有找到相關筆記')
    {
        return new FlexMessage([
            'type' => MessageType::FLEX,
            'altText' => $message,
            'contents' => new FlexBubble([
                'type' => ContainerType::BUBBLE,
                'body' => new FlexBox([
                    'type' => ComponentType::BOX,
                    'layout' => ComponentLayout::VERTICAL,
                    'contents' => [
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '📝 ' . $message,
                            'weight' => ComponentFontWeight::BOLD,
                            'size' => ComponentFontSize::LG,
                            'align' => 'center',
                            'color' => '#666666'
                        ]),
                        new FlexText([
                            'type' => ComponentType::TEXT,
                            'text' => '可以到後台管理系統新增筆記喔！',
                            'size' => ComponentFontSize::SM,
                            'align' => 'center',
                            'margin' => ComponentMargin::MD,
                            'color' => '#999999'
                        ])
                    ]
                ])
            ])
        ]);
    }
    
    /**
     * 獲取檔案的公開URL
     */
    private function getFileUrl($filePath)
    {
        if (empty($filePath)) {
            return null;
        }
        
        // 檢查檔案是否存在
        if (Storage::disk('private')->exists($filePath)) {
            // 為了LINE Bot能夠顯示圖片，需要提供可公開訪問的URL
            // 使用 secure_url 來生成 HTTPS URL，因為 LINE Bot API 要求 HTTPS
            return secure_url('/storage/course_notes/' . basename($filePath));
        }
        
        return null;
    }

    /**
     * 創建本週筆記訊息（整週的筆記）
     */
    private function createWeekNotesMessage($noteQuery)
    {
        try {
            $today = Carbon::now('Asia/Taipei');
            $startOfWeek = $today->copy()->startOfWeek(); // 本週一
            $endOfWeek = $today->copy()->startOfWeek()->addDays(5); // 本週六（週一+5天）

            $notes = CourseNote::with('files')
                              ->whereBetween('note_date', [$startOfWeek->format('Y-m-d'), $endOfWeek->format('Y-m-d')])
                              ->where('is_announcement', false)
                              ->active()
                              ->orderBy('note_date', 'asc')
                              ->orderBy('course_period', 'asc')
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "本週筆記（週一到週六）");
        } catch (\Exception $e) {
            Log::error('Error in createWeekNotesMessage', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }

    /**
     * 創建本週公告訊息（整週的公告）
     */
    private function createWeekAnnouncementMessage($noteQuery)
    {
        try {
            $today = Carbon::now('Asia/Taipei');
            $startOfWeek = $today->copy()->startOfWeek(); // 本週一
            $endOfWeek = $today->copy()->startOfWeek()->addDays(5); // 本週六（週一+5天）

            $notes = CourseNote::with('files')
                              ->whereBetween('note_date', [$startOfWeek->format('Y-m-d'), $endOfWeek->format('Y-m-d')])
                              ->announcements()
                              ->active()
                              ->orderBy('note_date', 'asc')
                              ->orderBy('created_at', 'desc')
                              ->get();

            if ($notes->isEmpty()) {
                return null; // 沒有找到時不顯示任何訊息
            }

            return $this->createNotesFlexMessage($notes, "本週公告（週一到週六）");
        } catch (\Exception $e) {
            Log::error('Error in createWeekAnnouncementMessage', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return null; // 查詢錯誤時不顯示任何訊息
        }
    }
}
