<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>LINE Bot 後台管理</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8">
        <!-- Header with user info and logout -->
        <div class="flex justify-between items-center mb-8">
            <h1 class="text-3xl font-bold text-gray-800">LINE Bot 後台管理系統</h1>
            <div class="flex items-center space-x-4">
                <div class="text-sm text-gray-600">
                    歡迎回來，<span class="font-semibold">{{ Auth::user()->name }}</span>
                </div>
                <form method="POST" action="{{ route('admin.logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded text-sm">
                        登出
                    </button>
                </form>
            </div>
        </div>

        @if (session('status'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                {{ session('status') }}
            </div>
        @endif

        <!-- 統計卡片 -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-2 rounded-full bg-blue-500 text-white">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-600">總訊息數</p>
                        <p class="text-2xl font-semibold text-gray-900" id="totalMessages">-</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-2 rounded-full bg-green-500 text-white">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-600">活躍用戶</p>
                        <p class="text-2xl font-semibold text-gray-900" id="activeUsers">-</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-2 rounded-full bg-yellow-500 text-white">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-600">錯誤數</p>
                        <p class="text-2xl font-semibold text-gray-900" id="errorCount">-</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-2 rounded-full bg-purple-500 text-white">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-600">系統狀態</p>
                        <p class="text-2xl font-semibold text-green-600">正常</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 功能區塊 -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- 課程表管理 -->
            <div class="bg-white rounded-lg shadow">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-xl font-semibold text-gray-800">課程表管理</h2>
                </div>
                <div class="p-6">
                    <div class="mb-4 flex flex-wrap gap-2">
                        <button onclick="loadCurrentSchedule()" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                            查看目前課程表
                        </button>
                        <button onclick="showUpdateScheduleForm()" class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">
                            更新課程表
                        </button>
                        <button onclick="showMultiFileUploadForm()" class="bg-purple-500 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded">
                            批量上傳課表
                        </button>
                        <button onclick="syncSchedule()" class="bg-yellow-500 hover:bg-yellow-700 text-white font-bold py-2 px-4 rounded">
                            手動同步
                        </button>
                        <button onclick="loadSyncStatus()" class="bg-indigo-500 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded">
                            同步狀態
                        </button>
                    </div>
                    <div id="scheduleContent" class="bg-gray-50 p-4 rounded-lg max-h-60 overflow-y-auto">
                        <p class="text-gray-500">點擊查看目前課程表按鈕載入課程表資料</p>
                    </div>
                </div>
            </div>

            <!-- 廣播訊息 -->
            <div class="bg-white rounded-lg shadow">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-xl font-semibold text-gray-800">廣播訊息</h2>
                </div>
                <div class="p-6">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">訊息內容</label>
                        <textarea id="broadcastMessage" rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="輸入要廣播的訊息..."></textarea>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">訊息類型</label>
                        <select id="messageType" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <option value="text">純文字</option>
                            <option value="flex">卡片格式</option>
                        </select>
                    </div>
                    <button onclick="sendBroadcast()" class="bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">
                        發送廣播
                    </button>
                </div>
            </div>
        </div>

        <!-- 課程筆記管理 -->
        <div class="bg-white rounded-lg shadow mt-8">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-xl font-semibold text-gray-800">課程筆記管理</h2>
            </div>
            <div class="p-6">
                <div class="mb-4 flex space-x-2">
                    <button onclick="showCreateNoteForm()" class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">
                        新增筆記
                    </button>
                    <button onclick="loadNotes()" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                        載入所有筆記
                    </button>
                    <input type="text" id="noteSearchInput" placeholder="搜尋課程或標題..." class="px-3 py-2 border border-gray-300 rounded-md">
                    <button onclick="searchNotes()" class="bg-purple-500 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded">
                        搜尋
                    </button>
                </div>
                <div id="notesContent" class="bg-gray-50 p-4 rounded-lg max-h-96 overflow-y-auto">
                    <p class="text-gray-500">點擊載入所有筆記查看現有課程筆記</p>
                </div>
            </div>
        </div>

        <!-- 最近對話記錄 -->
        <div class="bg-white rounded-lg shadow mt-8">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-xl font-semibold text-gray-800">最近對話記錄</h2>
            </div>
            <div class="p-6">
                <button onclick="loadRecentConversations()" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded mb-4">
                    重新整理記錄
                </button>
                <div id="conversationLogs" class="bg-gray-50 p-4 rounded-lg max-h-96 overflow-y-auto">
                    <p class="text-gray-500">點擊重新整理記錄載入最近的對話</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // 載入統計資料
        async function loadStats() {
            try {
                const response = await axios.get('/admin/bot-stats');
                const stats = response.data;

                document.getElementById('totalMessages').textContent = stats.total_messages;
                document.getElementById('activeUsers').textContent = stats.active_users;
                document.getElementById('errorCount').textContent = stats.error_count;
            } catch (error) {
                console.error('載入統計資料失敗:', error);
            }
        }

        // 載入目前課程表
        async function loadCurrentSchedule() {
            try {
                console.log('正在載入課程表...');
                const response = await axios.get('/admin/schedule');
                const schedule = response.data;

                console.log('載入的課程表資料:', schedule);
                document.getElementById('scheduleContent').innerHTML =
                    '<pre class="text-sm">' + JSON.stringify(schedule, null, 2) + '</pre>';
            } catch (error) {
                console.error('載入課程表錯誤:', error);
                document.getElementById('scheduleContent').innerHTML =
                    '<p class="text-red-500">載入課程表失敗: ' + error.response?.data?.message + '</p>';
            }
        }

        // 顯示更新課程表表單
        function showUpdateScheduleForm() {
            const content = `
                <div class="space-y-4">
                    <label class="block text-sm font-medium text-gray-700">課程表 JSON 格式</label>
                    <textarea id="scheduleJson" rows="10" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder='{"monday": [{"time": "08:00-09:00", "course": "課程名稱", "location": "教室"}]}'></textarea>
                    <div class="flex space-x-2">
                        <button onclick="updateSchedule()" class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">確認更新</button>
                        <button onclick="loadCurrentSchedule()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">取消</button>
                    </div>
                </div>
            `;
            document.getElementById('scheduleContent').innerHTML = content;
        }

        // 更新課程表
        async function updateSchedule() {
            try {
                const scheduleData = JSON.parse(document.getElementById('scheduleJson').value);

                const response = await axios.post('/admin/schedule/update', {
                    schedule_data: scheduleData
                });

                if (response.data.success) {
                    alert('課程表更新成功！');
                    // 等待1秒後重新載入，確保檔案寫入完成
                    setTimeout(() => {
                        loadCurrentSchedule();
                    }, 1000);
                } else {
                    alert('更新失敗: ' + response.data.message);
                }
            } catch (error) {
                alert('更新失敗: ' + (error.response?.data?.message || '格式錯誤'));
            }
        }

        // 顯示多檔案上傳表單
        function showMultiFileUploadForm() {
            const content = `
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">選擇課表檔案 (支援多檔案)</label>
                        <input type="file" id="scheduleFiles" multiple accept=".json" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md"
                               onchange="displaySelectedFiles()">
                        <p class="text-xs text-gray-500 mt-1">支援多選JSON檔案，最多10個檔案，每個檔案最大2MB</p>
                    </div>
                    <div id="selectedFiles" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">已選擇的檔案：</label>
                        <ul id="filesList" class="text-sm text-gray-600 bg-gray-50 p-2 rounded"></ul>
                    </div>
                    <div>
                        <label class="flex items-center">
                            <input type="checkbox" id="replaceExisting" class="mr-2">
                            <span class="text-sm">替換現有主要課表檔案 (僅當上傳單一檔案時)</span>
                        </label>
                    </div>
                    <div class="flex space-x-2">
                        <button onclick="uploadMultipleSchedules()" class="bg-purple-500 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded" id="uploadBtn" disabled>
                            開始上傳
                        </button>
                        <button onclick="loadUploadedFiles()" class="bg-indigo-500 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded">
                            查看已上傳檔案
                        </button>
                        <button onclick="loadCurrentSchedule()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                            取消
                        </button>
                    </div>
                    <div id="uploadProgress" class="hidden">
                        <div class="bg-gray-200 rounded-full h-2">
                            <div id="progressBar" class="bg-blue-600 h-2 rounded-full" style="width: 0%"></div>
                        </div>
                        <p id="uploadStatus" class="text-sm text-gray-600 mt-1">準備上傳...</p>
                    </div>
                </div>
            `;
            document.getElementById('scheduleContent').innerHTML = content;
        }

        // 顯示選中的檔案
        function displaySelectedFiles() {
            const fileInput = document.getElementById('scheduleFiles');
            const files = fileInput.files;
            const uploadBtn = document.getElementById('uploadBtn');
            const selectedFilesDiv = document.getElementById('selectedFiles');
            const filesList = document.getElementById('filesList');

            if (files.length > 0) {
                selectedFilesDiv.classList.remove('hidden');
                uploadBtn.disabled = false;

                let filesHtml = '';
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    const size = (file.size / 1024).toFixed(1) + ' KB';
                    filesHtml += `<li class="flex justify-between items-center py-1">
                        <span>${file.name}</span>
                        <span class="text-xs text-gray-400">${size}</span>
                    </li>`;
                }
                filesList.innerHTML = filesHtml;

                // 驗證檔案
                let validFiles = true;
                for (let i = 0; i < files.length; i++) {
                    if (files[i].size > 2 * 1024 * 1024) { // 2MB limit
                        alert(`檔案 ${files[i].name} 超過2MB限制`);
                        validFiles = false;
                        break;
                    }
                    if (!files[i].name.toLowerCase().endsWith('.json')) {
                        alert(`檔案 ${files[i].name} 不是JSON格式`);
                        validFiles = false;
                        break;
                    }
                }

                if (!validFiles) {
                    uploadBtn.disabled = true;
                    fileInput.value = '';
                    selectedFilesDiv.classList.add('hidden');
                }
            } else {
                selectedFilesDiv.classList.add('hidden');
                uploadBtn.disabled = true;
            }
        }

        // 上傳多個課表檔案
        async function uploadMultipleSchedules() {
            const fileInput = document.getElementById('scheduleFiles');
            const replaceExisting = document.getElementById('replaceExisting').checked;
            const files = fileInput.files;

            if (files.length === 0) {
                alert('請選擇至少一個檔案');
                return;
            }

            // 顯示進度條
            const progressDiv = document.getElementById('uploadProgress');
            const progressBar = document.getElementById('progressBar');
            const statusText = document.getElementById('uploadStatus');
            const uploadBtn = document.getElementById('uploadBtn');

            progressDiv.classList.remove('hidden');
            uploadBtn.disabled = true;
            statusText.textContent = '正在上傳檔案...';

            try {
                const formData = new FormData();
                
                // 添加所有檔案到 FormData
                for (let i = 0; i < files.length; i++) {
                    formData.append('schedule_files[]', files[i]);
                }
                
                formData.append('replace_existing', replaceExisting ? '1' : '0');

                const response = await axios.post('/admin/schedule/upload-multiple', formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    },
                    onUploadProgress: (progressEvent) => {
                        const percentCompleted = Math.round((progressEvent.loaded * 100) / progressEvent.total);
                        progressBar.style.width = percentCompleted + '%';
                        statusText.textContent = `上傳進度: ${percentCompleted}%`;
                    }
                });

                progressBar.style.width = '100%';
                statusText.textContent = '上傳完成，正在處理...';

                if (response.data.success) {
                    const result = response.data.sync_result;
                    let message = '檔案上傳並同步成功！\\n\\n';
                    message += `處理檔案總數: ${result.total_files}\\n`;
                    message += `成功處理: ${result.processed_files}\\n`;
                    message += `失敗檔案: ${result.failed_files}\\n`;
                    message += `新增課程: ${result.combined_stats.created}\\n`;
                    message += `更新課程: ${result.combined_stats.updated}\\n`;
                    message += `停用課程: ${result.combined_stats.deactivated}`;

                    alert(message);
                    loadCurrentSchedule();
                } else {
                    alert('部分檔案處理失敗: ' + response.data.message);
                    if (response.data.sync_result && response.data.sync_result.files_results) {
                        console.log('詳細結果:', response.data.sync_result);
                    }
                }

            } catch (error) {
                console.error('上傳失敗:', error);
                alert('上傳失敗: ' + (error.response?.data?.message || error.message));
            } finally {
                progressDiv.classList.add('hidden');
                uploadBtn.disabled = false;
                progressBar.style.width = '0%';
            }
        }

        // 載入已上傳的檔案列表
        async function loadUploadedFiles() {
            try {
                const response = await axios.get('/admin/schedule/uploaded-files');
                const files = response.data.files;

                let content = '<div class="space-y-4">';
                content += '<h3 class="text-lg font-medium text-gray-800 mb-4">已上傳的課表檔案</h3>';

                if (files.length === 0) {
                    content += '<p class="text-gray-500">沒有找到已上傳的檔案</p>';
                } else {
                    content += '<div class="overflow-x-auto">';
                    content += '<table class="w-full text-sm text-left text-gray-500">';
                    content += '<thead class="text-xs text-gray-700 uppercase bg-gray-50">';
                    content += '<tr><th class="px-4 py-2">檔案名稱</th><th class="px-4 py-2">大小</th><th class="px-4 py-2">上傳時間</th><th class="px-4 py-2">操作</th></tr>';
                    content += '</thead><tbody>';

                    files.forEach(file => {
                        const size = (file.size / 1024).toFixed(1) + ' KB';
                        const date = new Date(file.last_modified * 1000).toLocaleString('zh-TW');
                        content += `<tr class="bg-white border-b">
                            <td class="px-4 py-2 font-medium text-gray-900">${file.name}</td>
                            <td class="px-4 py-2">${size}</td>
                            <td class="px-4 py-2">${date}</td>
                            <td class="px-4 py-2">
                                <button onclick="deleteUploadedFile('${file.path}')" 
                                        class="text-red-600 hover:text-red-900 text-xs">刪除</button>
                            </td>
                        </tr>`;
                    });

                    content += '</tbody></table></div>';
                }

                content += '<div class="flex space-x-2 mt-4">';
                content += '<button onclick="showMultiFileUploadForm()" class="bg-purple-500 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded">返回上傳</button>';
                content += '<button onclick="loadCurrentSchedule()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">返回課表</button>';
                content += '</div></div>';

                document.getElementById('scheduleContent').innerHTML = content;

            } catch (error) {
                console.error('載入檔案列表失敗:', error);
                alert('載入檔案列表失敗: ' + (error.response?.data?.message || error.message));
            }
        }

        // 刪除已上傳的檔案
        async function deleteUploadedFile(filePath) {
            if (!confirm('確定要刪除這個檔案嗎？')) {
                return;
            }

            try {
                const response = await axios.delete('/admin/schedule/uploaded-file', {
                    data: { file_path: filePath }
                });

                if (response.data.success) {
                    alert('檔案刪除成功');
                    loadUploadedFiles(); // 重新載入列表
                } else {
                    alert('檔案刪除失敗: ' + response.data.message);
                }
            } catch (error) {
                console.error('刪除檔案失敗:', error);
                alert('刪除檔案失敗: ' + (error.response?.data?.message || error.message));
            }
        }

        // 手動同步課表
        async function syncSchedule() {
            if (!confirm('確定要手動同步課表嗎？這將從主要課表檔案同步到資料庫。')) {
                return;
            }

            try {
                const response = await axios.post('/admin/schedule/sync');

                if (response.data.success) {
                    const result = response.data.sync_result;
                    let message = '課表同步成功！\\n\\n';
                    message += `新增課程: ${result.created}\\n`;
                    message += `更新課程: ${result.updated}\\n`;
                    message += `停用課程: ${result.deactivated}`;

                    alert(message);
                } else {
                    alert('同步失敗: ' + response.data.message);
                }
            } catch (error) {
                console.error('同步失敗:', error);
                alert('同步失敗: ' + (error.response?.data?.message || error.message));
            }
        }

        // 載入同步狀態
        async function loadSyncStatus() {
            try {
                const response = await axios.get('/admin/schedule/status');
                const status = response.data.sync_status;

                let content = '<div class="space-y-4">';
                content += '<h3 class="text-lg font-medium text-gray-800 mb-4">課表同步狀態</h3>';
                
                content += '<div class="grid grid-cols-2 gap-4">';
                content += `<div class="bg-blue-50 p-3 rounded">
                    <div class="text-sm text-blue-600">總課程數</div>
                    <div class="text-2xl font-bold text-blue-800">${status.total_courses}</div>
                </div>`;
                content += `<div class="bg-green-50 p-3 rounded">
                    <div class="text-sm text-green-600">活躍課程</div>
                    <div class="text-2xl font-bold text-green-800">${status.active_courses}</div>
                </div>`;
                content += `<div class="bg-yellow-50 p-3 rounded">
                    <div class="text-sm text-yellow-600">停用課程</div>
                    <div class="text-2xl font-bold text-yellow-800">${status.inactive_courses}</div>
                </div>`;
                content += `<div class="bg-purple-50 p-3 rounded">
                    <div class="text-sm text-purple-600">最後同步</div>
                    <div class="text-sm font-medium text-purple-800">${status.last_sync_time ? new Date(status.last_sync_time).toLocaleString('zh-TW') : '未知'}</div>
                </div>`;
                content += '</div>';

                if (status.courses_by_weekday && Object.keys(status.courses_by_weekday).length > 0) {
                    content += '<div class="mt-4">';
                    content += '<h4 class="font-medium text-gray-700 mb-2">各星期課程分布</h4>';
                    content += '<div class="grid grid-cols-7 gap-2 text-center">';
                    
                    const weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
                    const weekdayNames = ['一', '二', '三', '四', '五', '六', '日'];
                    
                    weekdays.forEach((day, index) => {
                        const count = status.courses_by_weekday[day] || 0;
                        content += `<div class="bg-gray-50 p-2 rounded">
                            <div class="text-xs text-gray-600">週${weekdayNames[index]}</div>
                            <div class="font-bold text-gray-800">${count}</div>
                        </div>`;
                    });
                    
                    content += '</div></div>';
                }

                content += '<div class="flex space-x-2 mt-4">';
                content += '<button onclick="syncSchedule()" class="bg-yellow-500 hover:bg-yellow-700 text-white font-bold py-2 px-4 rounded">立即同步</button>';
                content += '<button onclick="loadCurrentSchedule()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">返回課表</button>';
                content += '</div></div>';

                document.getElementById('scheduleContent').innerHTML = content;

            } catch (error) {
                console.error('載入同步狀態失敗:', error);
                alert('載入同步狀態失敗: ' + (error.response?.data?.message || error.message));
            }
        }

        // 發送廣播
        async function sendBroadcast() {
            const message = document.getElementById('broadcastMessage').value;
            const type = document.getElementById('messageType').value;

            if (!message.trim()) {
                alert('請輸入訊息內容');
                return;
            }

            try {
                const response = await axios.post('/admin/broadcast', {
                    message: message,
                    type: type
                });

                alert('廣播發送成功！');
                document.getElementById('broadcastMessage').value = '';
            } catch (error) {
                alert('廣播發送失敗: ' + error.response?.data?.message);
            }
        }

        // 載入最近對話記錄
        async function loadRecentConversations() {
            try {
                const response = await axios.get('/admin/conversations');
                const logs = response.data;

                const html = logs.map(log =>
                    `<div class="mb-2 p-2 bg-white rounded border-l-4 border-blue-500">
                        <div class="text-xs text-gray-500">${log.timestamp}</div>
                        <div class="text-sm">${log.content}</div>
                    </div>`
                ).join('');

                document.getElementById('conversationLogs').innerHTML = html || '<p class="text-gray-500">沒有找到對話記錄</p>';
            } catch (error) {
                document.getElementById('conversationLogs').innerHTML =
                    '<p class="text-red-500">載入對話記錄失敗</p>';
            }
        }

        // 統一的錯誤處理
        function handleApiError(error) {
            if (error.response && error.response.status === 401) {
                alert('登入已過期，請重新登入');
                window.location.href = '/admin/login';
                return;
            }
            throw error;
        }

        // 設置 axios 攔截器來處理認證錯誤
        axios.interceptors.response.use(
            response => response,
            error => {
                if (error.response && error.response.status === 401) {
                    alert('登入已過期，請重新登入');
                    window.location.href = '/admin/login';
                    return Promise.reject(error);
                }
                return Promise.reject(error);
            }
        );

        // 頁面載入時執行
        document.addEventListener('DOMContentLoaded', function() {
            // 設置 axios 預設 CSRF token
            axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // 檢查登入狀態
            checkAuthStatus();
            loadStats();
        });

        // 檢查認證狀態
        async function checkAuthStatus() {
            try {
                const response = await axios.get('/admin/check-auth');
                if (!response.data.authenticated) {
                    window.location.href = '/admin/login';
                }
            } catch (error) {
                console.error('認證檢查失敗:', error);
                window.location.href = '/admin/login';
            }
        }

        // 全域變數儲存課程資料
        let courseData = [];

        // 載入課程選項
        async function loadCourseOptions(selectElementId) {
            try {
                const response = await axios.get('/admin/courses');
                courseData = response.data.data;
                const selectElement = document.getElementById(selectElementId);

                if (!selectElement) return;

                // 清空現有選項（保留第一個空選項）
                selectElement.innerHTML = '<option value="">請選擇課程</option>';

                // 群組化同名課程並添加課程選項
                const courseGroups = {};
                courseData.forEach(course => {
                    if (!courseGroups[course.name]) {
                        courseGroups[course.name] = [];
                    }
                    courseGroups[course.name].push(course);
                });

                // 首先新增「公告」選項
                const announcementOption = document.createElement('option');
                announcementOption.value = '公告';
                announcementOption.textContent = '📢 公告';
                selectElement.appendChild(announcementOption);

                // 為每個課程組創建選項
                Object.keys(courseGroups).forEach(courseName => {
                    const courses = courseGroups[courseName];
                    if (courses.length === 1) {
                        // 單一課程，直接顯示課程名稱
                        const option = document.createElement('option');
                        option.value = courseName;
                        option.textContent = courseName;
                        selectElement.appendChild(option);
                    } else {
                        // 多個同名課程，顯示課程名稱加教室
                        courses.forEach(course => {
                            const option = document.createElement('option');
                            option.value = courseName;
                            option.textContent = `${courseName} (${course.location})`;
                            option.dataset.courseId = course.id;
                            selectElement.appendChild(option);
                        });
                    }
                });
            } catch (error) {
                console.error('載入課程選項失敗:', error);
            }
        }

        // 根據選擇的課程更新節數選項
        function updateCoursePeriods() {
            const courseName = document.getElementById('courseName').value;
            const periodSelect = document.getElementById('coursePeriod');
            const periodContainer = periodSelect.closest('div');

            if (!courseName || !periodSelect) return;

            // 如果選擇公告，隱藏課程節次欄位
            if (courseName === '公告') {
                periodContainer.style.display = 'none';
                periodSelect.value = '';
                return;
            } else {
                periodContainer.style.display = 'block';
            }

            // 找到所有同名的課程
            const selectedCourses = courseData.filter(course => course.name === courseName);

            if (selectedCourses.length === 0) return;

            // 清空節數選項
            periodSelect.innerHTML = '<option value="">請選擇第幾堂課</option>';

            // 收集所有節數並去重
            const allPeriods = new Set();
            selectedCourses.forEach(course => {
                course.periods.forEach(period => {
                    allPeriods.add(period);
                });
            });

            // 排序並添加節數選項
            Array.from(allPeriods).sort((a, b) => a - b).forEach(period => {
                const option = document.createElement('option');
                option.value = period;
                option.textContent = `第${period}堂課`;
                
                // 如果有多個同名課程，顯示對應的教室
                if (selectedCourses.length > 1) {
                    const courseWithThisPeriod = selectedCourses.find(course => course.periods.includes(period));
                    if (courseWithThisPeriod) {
                        option.textContent += ` (${courseWithThisPeriod.location})`;
                    }
                }
                
                periodSelect.appendChild(option);
            });
        }

        // 課程筆記管理功能
        async function showCreateNoteForm() {
            console.log('showCreateNoteForm called');
            const content = `
                <form id="createNoteForm" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">課程名稱</label>
                        <select id="courseName" required class="w-full px-3 py-2 border border-gray-300 rounded-md" onchange="updateCoursePeriods()">
                            <option value="">請選擇課程</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">筆記標題</label>
                        <input type="text" id="noteTitle" required class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="輸入筆記標題">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">筆記類型</label>
                        <select id="noteType" class="w-full px-3 py-2 border border-gray-300 rounded-md" onchange="toggleNoteInputs()">
                            <option value="text">純文字筆記</option>
                            <option value="image">圖片筆記</option>
                            <option value="audio">錄音筆記</option>
                            <option value="file">檔案筆記</option>
                        </select>
                    </div>
                    <div id="textContent" class="block">
                        <label class="block text-sm font-medium text-gray-700 mb-2">文字內容</label>
                        <textarea id="noteContent" rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="輸入筆記內容..."></textarea>
                    </div>
                    <div id="fileUpload" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">上傳檔案 (支援多檔案)</label>
                        <input type="file" id="noteFile" multiple class="w-full px-3 py-2 border border-gray-300 rounded-md" 
                               accept="image/*,audio/*,.pdf,.doc,.docx,.txt" onchange="displaySelectedNoteFiles()">
                        <p class="text-xs text-gray-500 mt-1">支援多選檔案，圖片、音訊、PDF、Word文件等</p>
                        <div id="selectedNoteFiles" class="hidden mt-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">已選擇的檔案：</label>
                            <ul id="noteFilesList" class="text-sm text-gray-600 bg-gray-50 p-2 rounded max-h-32 overflow-y-auto"></ul>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">第幾堂課</label>
                        <select id="coursePeriod" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                            <option value="">請選擇第幾堂課</option>
                            <option value="1">第1堂課</option>
                            <option value="2">第2堂課</option>
                            <option value="3">第3堂課</option>
                            <option value="4">第4堂課</option>
                            <option value="5">第5堂課</option>
                            <option value="6">第6堂課</option>
                            <option value="7">第7堂課</option>
                            <option value="8">第8堂課</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">筆記日期</label>
                        <input type="date" id="noteDate" required class="w-full px-3 py-2 border border-gray-300 rounded-md">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">標籤 (用逗號分隔)</label>
                        <input type="text" id="noteTags" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="例如: 重要,考試,複習">
                    </div>
                    <div class="flex space-x-2">
                        <button type="button" onclick="createNote()" class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">新增筆記</button>
                        <button type="button" onclick="loadNotes()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">取消</button>
                    </div>
                </form>
            `;
            document.getElementById('notesContent').innerHTML = content;
            // 載入課程選項
            loadCourseOptions('courseName');
        }

        function toggleNoteInputs() {
            const noteType = document.getElementById('noteType').value;
            const textContent = document.getElementById('textContent');
            const fileUpload = document.getElementById('fileUpload');

            if (noteType === 'text') {
                textContent.classList.remove('hidden');
                textContent.classList.add('block');
                fileUpload.classList.remove('block');
                fileUpload.classList.add('hidden');
            } else {
                textContent.classList.remove('block');
                textContent.classList.add('hidden');
                fileUpload.classList.remove('hidden');
                fileUpload.classList.add('block');
            }
        }

        function displaySelectedNoteFiles() {
            const fileInput = document.getElementById('noteFile');
            const selectedFilesDiv = document.getElementById('selectedNoteFiles');
            const filesList = document.getElementById('noteFilesList');
            
            if (fileInput.files.length > 0) {
                filesList.innerHTML = '';
                Array.from(fileInput.files).forEach((file, index) => {
                    const li = document.createElement('li');
                    li.className = 'flex justify-between items-center py-1';
                    li.innerHTML = `
                        <span>${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)</span>
                        <button type="button" onclick="removeNoteFile(${index})" class="text-red-500 hover:text-red-700 text-sm">移除</button>
                    `;
                    filesList.appendChild(li);
                });
                selectedFilesDiv.classList.remove('hidden');
            } else {
                selectedFilesDiv.classList.add('hidden');
            }
        }

        function removeNoteFile(index) {
            const fileInput = document.getElementById('noteFile');
            const dt = new DataTransfer();
            
            Array.from(fileInput.files).forEach((file, i) => {
                if (i !== index) {
                    dt.items.add(file);
                }
            });
            
            fileInput.files = dt.files;
            displaySelectedNoteFiles();
        }

        async function createNote() {
            console.log('createNote function called');
            
            // 檢查必要字段
            const courseName = document.getElementById('courseName').value;
            const noteTitle = document.getElementById('noteTitle').value;
            const noteDate = document.getElementById('noteDate').value;
            
            console.log('Form values:', { courseName, noteTitle, noteDate });
            
            if (!courseName) {
                alert('請選擇課程');
                return;
            }
            
            if (!noteTitle) {
                alert('請輸入筆記標題');
                return;
            }
            
            if (!noteDate) {
                alert('請選擇筆記日期');
                return;
            }
            
            try {
                const formData = new FormData();
                formData.append('course_name', courseName);
                formData.append('title', noteTitle);
                formData.append('type', document.getElementById('noteType').value);
                formData.append('course_period', document.getElementById('coursePeriod').value);
                formData.append('note_date', noteDate);

                // 檢查是否為公告
                if (courseName === '公告') {
                    formData.append('is_announcement', '1');
                }

                const content = document.getElementById('noteContent').value;
                if (content) formData.append('content', content);

                const tags = document.getElementById('noteTags').value;
                if (tags) {
                    // 將逗號分隔的字串轉換為陣列
                    const tagsArray = tags.split(',').map(tag => tag.trim()).filter(tag => tag.length > 0);
                    tagsArray.forEach((tag, index) => {
                        formData.append(`tags[${index}]`, tag);
                    });
                }

                const fileInput = document.getElementById('noteFile');
                if (fileInput.files.length > 0) {
                    Array.from(fileInput.files).forEach((file, index) => {
                        formData.append(`files[${index}]`, file);
                    });
                }

                const response = await axios.post('/admin/notes', formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                });

                if (response.data.success) {
                    alert('筆記新增成功！');
                    // 清空表單
                    document.getElementById('courseName').value = '';
                    document.getElementById('noteTitle').value = '';
                    document.getElementById('noteContent').value = '';
                    document.getElementById('noteTags').value = '';
                    document.getElementById('noteFile').value = '';
                    document.getElementById('selectedNoteFiles').classList.add('hidden');
                    loadNotes();
                } else {
                    alert('新增失敗: ' + response.data.message);
                }
            } catch (error) {
                alert('新增失敗: ' + (error.response?.data?.message || '系統錯誤'));
            }
        }

        async function loadNotes() {
            console.log('loadNotes function called');
            try {
                const response = await axios.get('/admin/notes');
                console.log('API response:', response);
                // 修正數據路徑，因為有分頁包裝
                const notes = response.data.data.data;
                console.log('Notes data:', notes);

                const html = notes.map(note => {
                    const tags = note.tags ? note.tags.join(', ') : '';
                    
                    // 處理多檔案顯示
                    let fileInfo = '';
                    if (note.files && note.files.length > 0) {
                        fileInfo = `<div class="text-xs text-blue-600 mt-2">
                            <div class="font-medium mb-1">📁 附件檔案 (${note.files.length}個):</div>
                            ${note.files.map(file => `
                                <div class="ml-2 mb-1">
                                    <span class="inline-block bg-blue-50 px-2 py-1 rounded text-xs">
                                        ${file.file_name} (${file.formatted_size || (file.file_size / 1024 / 1024).toFixed(2) + ' MB'})
                                    </span>
                                </div>
                            `).join('')}
                        </div>`;
                    } else if (note.file_name) {
                        // 向後相容舊的單檔案格式
                        fileInfo = `<div class="text-xs text-blue-600">📁 ${note.file_name}</div>`;
                    }

                    return `
                        <div class="mb-4 p-4 bg-white rounded border-l-4 border-blue-500">
                            <div class="flex justify-between items-start mb-2">
                                <h4 class="font-semibold text-gray-800">${note.title}</h4>
                                <div class="flex space-x-2">
                                    <button onclick="editNote(${note.id})" class="text-blue-500 hover:text-blue-700 text-xs">編輯</button>
                                    <button onclick="deleteNote(${note.id})" class="text-red-500 hover:text-red-700 text-xs">刪除</button>
                                    ${note.file_path ? `<button onclick="downloadNote(${note.id})" class="text-green-500 hover:text-green-700 text-xs">下載</button>` : ''}
                                </div>
                            </div>
                            <div class="text-sm text-gray-600 mb-2">
                                <span class="bg-blue-100 px-2 py-1 rounded text-xs">${note.course_name}</span>
                                <span class="bg-gray-100 px-2 py-1 rounded text-xs ml-2">${note.type}</span>
                                ${note.course_period ? `<span class="bg-green-100 px-2 py-1 rounded text-xs ml-2">第${note.course_period}堂課</span>` : ''}
                            </div>
                            ${note.content ? `<div class="text-sm text-gray-700 mb-2">${note.content}</div>` : ''}
                            ${fileInfo}
                            ${tags ? `<div class="text-xs text-gray-500 mt-2">標籤: ${tags}</div>` : ''}
                            <div class="text-xs text-gray-400 mt-2">${note.created_at} ${note.note_date ? '| 筆記日期: ' + note.note_date : ''}</div>
                        </div>
                    `;
                }).join('');

                document.getElementById('notesContent').innerHTML = html || '<p class="text-gray-500">尚無課程筆記</p>';
            } catch (error) {
                console.error('loadNotes error:', error);
                document.getElementById('notesContent').innerHTML = '<p class="text-red-500">載入筆記失敗</p>';
            }
        }

        async function searchNotes() {
            const searchTerm = document.getElementById('noteSearchInput').value.trim();
            if (!searchTerm) {
                loadNotes();
                return;
            }

            try {
                const response = await axios.get('/admin/notes/search', {
                    params: { search: searchTerm }
                });
                const notes = response.data.data;

                const html = notes.map(note => {
                    const tags = note.tags ? note.tags.join(', ') : '';
                    const fileInfo = note.file_name ? `<div class="text-xs text-blue-600">📁 ${note.file_name}</div>` : '';

                    return `
                        <div class="mb-4 p-4 bg-white rounded border-l-4 border-yellow-500">
                            <div class="flex justify-between items-start mb-2">
                                <h4 class="font-semibold text-gray-800">${note.title}</h4>
                                <div class="flex space-x-2">
                                    <button onclick="editNote(${note.id})" class="text-blue-500 hover:text-blue-700 text-xs">編輯</button>
                                    <button onclick="deleteNote(${note.id})" class="text-red-500 hover:text-red-700 text-xs">刪除</button>
                                    ${note.file_path ? `<button onclick="downloadNote(${note.id})" class="text-green-500 hover:text-green-700 text-xs">下載</button>` : ''}
                                </div>
                            </div>
                            <div class="text-sm text-gray-600 mb-2">
                                <span class="bg-blue-100 px-2 py-1 rounded text-xs">${note.course_name}</span>
                                <span class="bg-gray-100 px-2 py-1 rounded text-xs ml-2">${note.type}</span>
                                ${note.course_period ? `<span class="bg-green-100 px-2 py-1 rounded text-xs ml-2">第${note.course_period}堂課</span>` : ''}
                            </div>
                            ${note.content ? `<div class="text-sm text-gray-700 mb-2">${note.content}</div>` : ''}
                            ${fileInfo}
                            ${tags ? `<div class="text-xs text-gray-500 mt-2">標籤: ${tags}</div>` : ''}
                            <div class="text-xs text-gray-400 mt-2">${note.created_at} ${note.note_date ? '| 筆記日期: ' + note.note_date : ''}</div>
                        </div>
                    `;
                }).join('');

                document.getElementById('notesContent').innerHTML = html || '<p class="text-gray-500">沒有找到符合的筆記</p>';
            } catch (error) {
                document.getElementById('notesContent').innerHTML = '<p class="text-red-500">搜尋失敗</p>';
            }
        }

        async function editNote(noteId) {
            try {
                const response = await axios.get(`/admin/notes`);
                // 修正數據路徑，因為有分頁包裝
                const notes = response.data.data.data;
                const note = notes.find(n => n.id === noteId);

                if (!note) {
                    alert('找不到筆記資料');
                    return;
                }

                const content = `
                    <form id="editNoteForm" class="space-y-4">
                        <input type="hidden" id="editNoteId" value="${note.id}">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">課程名稱</label>
                            <select id="editCourseName" required class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                <option value="">請選擇課程</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">筆記標題</label>
                            <input type="text" id="editNoteTitle" value="${note.title}" required class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">文字內容</label>
                            <textarea id="editNoteContent" rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-md">${note.content || ''}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">第幾堂課</label>
                            <select id="editCoursePeriod" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                <option value="">請選擇第幾堂課</option>
                                <option value="1" ${note.course_period === 1 ? 'selected' : ''}>第1堂課</option>
                                <option value="2" ${note.course_period === 2 ? 'selected' : ''}>第2堂課</option>
                                <option value="3" ${note.course_period === 3 ? 'selected' : ''}>第3堂課</option>
                                <option value="4" ${note.course_period === 4 ? 'selected' : ''}>第4堂課</option>
                                <option value="5" ${note.course_period === 5 ? 'selected' : ''}>第5堂課</option>
                                <option value="6" ${note.course_period === 6 ? 'selected' : ''}>第6堂課</option>
                                <option value="7" ${note.course_period === 7 ? 'selected' : ''}>第7堂課</option>
                                <option value="8" ${note.course_period === 8 ? 'selected' : ''}>第8堂課</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">筆記日期</label>
                            <input type="date" id="editNoteDate" value="${note.note_date || ''}" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">標籤 (用逗號分隔)</label>
                            <input type="text" id="editNoteTags" value="${note.tags ? note.tags.join(', ') : ''}" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        </div>
                        <div class="flex space-x-2">
                            <button type="button" onclick="updateNote()" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">更新筆記</button>
                            <button type="button" onclick="loadNotes()" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">取消</button>
                        </div>
                    </form>
                `;
                document.getElementById('notesContent').innerHTML = content;
                // 載入課程選項並設定當前值
                await loadCourseOptions('editCourseName');
                document.getElementById('editCourseName').value = note.course_name;
            } catch (error) {
                alert('載入筆記失敗: ' + error.message);
            }
        }

        async function updateNote() {
            try {
                const noteId = document.getElementById('editNoteId').value;
                
                // 處理tags：將字串轉換為陣列
                const tagsString = document.getElementById('editNoteTags').value;
                const tagsArray = tagsString ? tagsString.split(',').map(tag => tag.trim()).filter(tag => tag) : [];
                
                const data = {
                    course_name: document.getElementById('editCourseName').value,
                    title: document.getElementById('editNoteTitle').value,
                    content: document.getElementById('editNoteContent').value,
                    course_period: document.getElementById('editCoursePeriod').value,
                    note_date: document.getElementById('editNoteDate').value,
                    tags: tagsArray
                };

                const response = await axios.put(`/admin/notes/${noteId}`, data);

                if (response.data.success) {
                    alert('筆記更新成功！');
                    loadNotes();
                } else {
                    alert('更新失敗: ' + response.data.message);
                }
            } catch (error) {
                alert('更新失敗: ' + (error.response?.data?.message || '系統錯誤'));
            }
        }

        async function deleteNote(noteId) {
            if (!confirm('確定要刪除這筆筆記嗎？')) {
                return;
            }

            try {
                const response = await axios.delete(`/admin/notes/${noteId}`);

                if (response.data.success) {
                    alert('筆記刪除成功！');
                    loadNotes();
                } else {
                    alert('刪除失敗: ' + response.data.message);
                }
            } catch (error) {
                alert('刪除失敗: ' + (error.response?.data?.message || '系統錯誤'));
            }
        }

        async function downloadNote(noteId) {
            try {
                window.open(`/admin/notes/${noteId}/download`, '_blank');
            } catch (error) {
                alert('下載失敗: ' + error.message);
            }
        }
    </script>
</body>
</html>