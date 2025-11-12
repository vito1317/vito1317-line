<?php
use App\Http\Controllers\LineBotController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/line/webhook', [LineBotController::class, 'webhook']);

// Test endpoint
Route::get('/test', function () {
    return response()->json([
        'status' => 'OK',
        'message' => 'LINE Bot API is working',
        'timestamp' => now()
    ]);
});
