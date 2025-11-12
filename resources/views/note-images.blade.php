<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $note->course_name }} - {{ $note->title }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: #f5f5f5;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: #333;
        }
        
        .header {
            background: #1DB446;
            color: white;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .header h1 {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }
        
        .header p {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .gallery {
            max-width: 800px;
            margin: 0 auto;
            padding: 1rem;
        }
        
        .image-container {
            background: white;
            border-radius: 8px;
            margin-bottom: 1rem;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .image-container img {
            width: 100%;
            height: auto;
            display: block;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .image-container img:hover {
            transform: scale(1.02);
        }
        
        .image-info {
            padding: 0.75rem;
            font-size: 0.85rem;
            color: #666;
            border-top: 1px solid #eee;
        }
        
        /* 燈箱效果 */
        .lightbox {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.9);
            cursor: pointer;
        }
        
        .lightbox.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .lightbox img {
            max-width: 95%;
            max-height: 95%;
            object-fit: contain;
            border-radius: 4px;
        }
        
        .lightbox-nav {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            font-size: 2rem;
            padding: 1rem;
            cursor: pointer;
            border-radius: 50%;
            transition: background 0.2s;
        }
        
        .lightbox-nav:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .lightbox-prev {
            left: 2rem;
        }
        
        .lightbox-next {
            right: 2rem;
        }
        
        .lightbox-close {
            position: absolute;
            top: 2rem;
            right: 2rem;
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            font-size: 2rem;
            padding: 0.5rem 1rem;
            cursor: pointer;
            border-radius: 4px;
        }
        
        .lightbox-counter {
            position: absolute;
            bottom: 2rem;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
        }
        
        .no-images {
            text-align: center;
            padding: 3rem 1rem;
            color: #666;
        }
        
        .no-images .icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
        
        @media (max-width: 768px) {
            .lightbox-nav {
                font-size: 1.5rem;
                padding: 0.75rem;
            }
            
            .lightbox-prev {
                left: 1rem;
            }
            
            .lightbox-next {
                right: 1rem;
            }
            
            .lightbox-close {
                top: 1rem;
                right: 1rem;
                font-size: 1.5rem;
                padding: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $note->course_name }}</h1>
        <p>{{ $note->title }}</p>
        @if($note->note_date)
            <p>{{ $note->note_date->format('Y年m月d日') }}</p>
        @endif
    </div>
    
    <div class="gallery">
        @if($images->count() > 0)
            @foreach($images as $index => $image)
                <div class="image-container">
                    <img src="{{ secure_url('/storage/course_notes/' . basename($image->file_path)) }}" 
                         alt="圖片 {{ $index + 1 }}"
                         data-index="{{ $index }}"
                         onclick="openLightbox({{ $index }})">
                    <div class="image-info">
                        📷 圖片 {{ $index + 1 }} / {{ $images->count() }}
                        @if($image->original_name)
                            <br>檔名：{{ $image->original_name }}
                        @endif
                        @if($image->created_at)
                            <br>上傳時間：{{ $image->created_at->format('Y/m/d H:i') }}
                        @endif
                    </div>
                </div>
            @endforeach
        @else
            <div class="no-images">
                <div class="icon">📷</div>
                <h3>沒有圖片</h3>
                <p>此筆記目前沒有圖片檔案</p>
            </div>
        @endif
    </div>
    
    <!-- 燈箱 -->
    <div class="lightbox" id="lightbox" onclick="closeLightbox(event)">
        <button class="lightbox-close" onclick="closeLightbox()">&times;</button>
        <button class="lightbox-nav lightbox-prev" onclick="prevImage(event)">&lt;</button>
        <img id="lightbox-img" src="" alt="">
        <button class="lightbox-nav lightbox-next" onclick="nextImage(event)">&gt;</button>
        <div class="lightbox-counter" id="lightbox-counter"></div>
    </div>
    
    <script>
        const images = @json($images->map(function($img) {
            return [
                'url' => secure_url('/storage/course_notes/' . basename($img->file_path)),
                'name' => $img->original_name ?? '圖片'
            ];
        }));
        
        let currentIndex = 0;
        
        function openLightbox(index) {
            currentIndex = index;
            updateLightboxImage();
            document.getElementById('lightbox').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeLightbox(event) {
            if (event && event.target !== event.currentTarget) return;
            document.getElementById('lightbox').classList.remove('active');
            document.body.style.overflow = '';
        }
        
        function prevImage(event) {
            event.stopPropagation();
            currentIndex = (currentIndex - 1 + images.length) % images.length;
            updateLightboxImage();
        }
        
        function nextImage(event) {
            event.stopPropagation();
            currentIndex = (currentIndex + 1) % images.length;
            updateLightboxImage();
        }
        
        function updateLightboxImage() {
            if (images.length === 0) return;
            
            const lightboxImg = document.getElementById('lightbox-img');
            const counter = document.getElementById('lightbox-counter');
            
            lightboxImg.src = images[currentIndex].url;
            lightboxImg.alt = images[currentIndex].name;
            counter.textContent = `${currentIndex + 1} / ${images.length}`;
        }
        
        // 鍵盤快捷鍵
        document.addEventListener('keydown', function(e) {
            if (!document.getElementById('lightbox').classList.contains('active')) return;
            
            switch(e.key) {
                case 'Escape':
                    closeLightbox();
                    break;
                case 'ArrowLeft':
                    prevImage(e);
                    break;
                case 'ArrowRight':
                    nextImage(e);
                    break;
            }
        });
        
        // 觸控滑動支援
        let startX = 0;
        const lightbox = document.getElementById('lightbox');
        
        lightbox.addEventListener('touchstart', function(e) {
            startX = e.touches[0].clientX;
        });
        
        lightbox.addEventListener('touchend', function(e) {
            const endX = e.changedTouches[0].clientX;
            const diff = startX - endX;
            
            if (Math.abs(diff) > 50) {
                if (diff > 0) {
                    nextImage(e);
                } else {
                    prevImage(e);
                }
            }
        });
    </script>
</body>
</html>
