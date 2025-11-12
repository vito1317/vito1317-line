<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;

Route::get('/', function () {
    return view('welcome');
});

// 公開圖片訪問路由
Route::get('/storage/course_notes/{filename}', [AdminController::class, 'serveNoteFile'])
    ->where('filename', '.*');

// 筆記圖片瀏覽頁面（公開）
Route::get('/note/{id}/images', [AdminController::class, 'viewNoteImages'])->name('note.images');

// 公開檔案下載路由（不需要登入）
Route::get('/notes/{id}/download', [AdminController::class, 'downloadNoteFile']);
Route::get('/notes/{noteId}/files/{fileId}/download', [AdminController::class, 'downloadNoteMultiFile']);

// 認證路由
Route::prefix('admin')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('admin.login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->name('admin.logout');
    Route::get('/check-auth', [AuthController::class, 'checkAuth']);
});

// 受保護的後台管理路由
Route::prefix('admin')->middleware('admin.auth')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('admin.dashboard');
    Route::get('/bot-stats', [AdminController::class, 'botStats']);
    Route::get('/conversations', [AdminController::class, 'recentConversations']);
    
    // 課表路由
    Route::get('/schedule', [AdminController::class, 'getCurrentSchedule']);
    Route::post('/schedule/update', [AdminController::class, 'updateSchedule']);
    Route::post('/schedule/sync', [AdminController::class, 'syncSchedule']);
    Route::get('/schedule/status', [AdminController::class, 'getScheduleSyncStatus']);
    
    // 多檔案課表上傳
    Route::post('/schedule/upload-multiple', [AdminController::class, 'uploadMultipleSchedules']);
    Route::get('/schedule/uploaded-files', [AdminController::class, 'getUploadedSchedules']);
    Route::delete('/schedule/uploaded-file', [AdminController::class, 'deleteUploadedSchedule']);
    
    Route::post('/broadcast', [AdminController::class, 'broadcastMessage']);

    // 課程路由
    Route::get('/courses', [AdminController::class, 'getCourses']);

    // 課程筆記路由
    Route::get('/notes', [AdminController::class, 'getNotes']);
    Route::post('/notes', [AdminController::class, 'createNote']);
    Route::put('/notes/{id}', [AdminController::class, 'updateNote']);
    Route::delete('/notes/{id}', [AdminController::class, 'deleteNote']);
    Route::get('/notes/search', [AdminController::class, 'searchNotes']);
});
