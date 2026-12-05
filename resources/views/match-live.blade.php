<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $match->homeTeam->name }} ضد {{ $match->awayTeam->name }} | FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #0b1120;
            color: white;
            font-family: Arial, sans-serif;
        }

        header {
            background: #111b2e;
            padding: 20px 7%;
            border-bottom: 1px solid #26344d;
        }

        header h2 {
            margin: 0;
            color: #22c55e;
        }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .competition {
            text-align: center;
            color: #aab7cc;
            margin-bottom: 20px;
        }

        .scoreboard {
            background: #172238;
            padding: 25px;
            border-radius: 15px;
            display: flex;
            justify-content: space-around;
            align-items: center;
            text-align: center;
            margin-bottom: 25px;
        }

        .team {
            flex: 1;
        }

        .team h3 {
            font-size: 20px;
        }

        .score {
            font-size: 30px;
            font-weight: bold;
        }

        .status {
            color: #22c55e;
            font-weight: bold;
            margin-top: 8px;
        }

        /* مشغل الكمبيوتر - نفس الحجم السابق */
        .player {
            background: #080d18;
            width: 100%;
            aspect-ratio: 16 / 9;
            border: 1px solid #26344d;
            border-radius: 15px;
            overflow: hidden;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            box-shadow: 0 10px 35px rgba(0,0,0,0.3);
        }

        .player video {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
            background: black;
        }

        .empty-state {
            padding: 25px;
            max-width: 500px;
        }

        .play-icon {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background: #172b25;
            border: 2px solid #22c55e;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 22px;
            font-size: 35px;
            color: #22c55e;
        }

        .empty-state h2 {
            font-size: 24px;
            margin-bottom: 12px;
        }

        .empty-state p {
            color: #94a3b8;
            line-height: 1.8;
            font-size: 15px;
        }

        .waiting {
            display: inline-block;
            margin-top: 12px;
            padding: 9px 18px;
            background: #172b25;
            color: #4ade80;
            border-radius: 20px;
            font-size: 13px;
        }

        .stream-note {
            color: #94a3b8;
            font-size: 13px;
            margin-top: 10px;
        }

        .back {
            display: inline-block;
            margin-top: 25px;
            color: #22c55e;
            text-decoration: none;
        }

        /* الهاتف فقط */
        @media (max-width: 600px) {

            header {
                padding: 18px 15px;
            }

            .container {
                padding: 0 8px;
                margin: 25px auto;
            }

            .competition {
                font-size: 17px;
            }

            .scoreboard {
                padding: 20px 8px;
                border-radius: 12px;
            }

            .team h3 {
                font-size: 15px;
            }

            .score {
                font-size: 24px;
            }

            /* تكبير المشغل في الهاتف فقط */
            .player {
                width: 100%;
                aspect-ratio: 4 / 3;
                border-radius: 10px;
            }

            .empty-state {
                width: 100%;
                padding: 12px 8px;
            }

            .play-icon {
                width: 55px;
                height: 55px;
                font-size: 24px;
                margin-bottom: 10px;
            }

            .empty-state h2 {
                font-size: 17px;
                margin-bottom: 8px;
            }

            .empty-state p {
                font-size: 12px;
                line-height: 1.5;
                margin: 5px 0;
            }

            .waiting {
                margin-top: 5px;
                padding: 6px 12px;
                font-size: 11px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>FootLive ⚽</h2>
</header>

<div class="container">

    <div class="competition">
        {{ $match->competition->name ?? 'مباراة كرة القدم' }}
    </div>

    <div class="scoreboard">

        <div class="team">
            <h3>{{ $match->homeTeam->name }}</h3>
        </div>

        <div>
            <div class="score">
                {{ $match->home_score ?? 0 }}
                -
                {{ $match->away_score ?? 0 }}
            </div>

            <div class="status">
                @if($match->status === 'live')
                    ● مباشر الآن
                @elseif($match->status === 'finished')
                    انتهت المباراة
                @else
                    لم تبدأ المباراة بعد
                @endif
            </div>
        </div>

        <div class="team">
            <h3>{{ $match->awayTeam->name }}</h3>
        </div>

    </div>

    <h3>البث المباشر 📺</h3>

    <div class="player">

        @if($match->stream_url)

            <video id="match-video" controls playsinline preload="metadata"></video>

        @else

            <div class="empty-state">

                <div class="play-icon">▶</div>

                <h2>البث غير متوفر حالياً</h2>

                <p>
                    نعتذر منك! لم يتم إضافة رابط البث المباشر
                    لهذه المباراة بعد.
                    يرجى العودة لاحقاً لمشاهدة المباراة.
                </p>

                <span class="waiting">
                    ⏳ في انتظار توفير البث
                </span>

            </div>

        @endif

    </div>

    @if($match->stream_url)
        <p id="stream-status" class="stream-note"></p>
    @endif

    <a href="{{ route('competition.show', $match->competition_id) }}" class="back">
        ← العودة إلى مباريات الدوري
    </a>

</div>

@if($match->stream_url)
    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
    <script>
        (function () {
            const video = document.getElementById('match-video');
            const statusText = document.getElementById('stream-status');
            const streamUrl = @json(trim($match->stream_url));

            if (!video || !streamUrl) return;

            const isHls = /\.m3u8($|\?)/i.test(streamUrl);

            if (isHls && window.Hls && window.Hls.isSupported()) {
                const hls = new window.Hls({
                    enableWorker: true,
                    lowLatencyMode: true
                });

                hls.loadSource(streamUrl);
                hls.attachMedia(video);

                hls.on(window.Hls.Events.ERROR, function (event, data) {
                    if (data.fatal && statusText) {
                        statusText.textContent = 'تعذر تشغيل بث HLS من هذا الرابط.';
                    }
                });
            } else if (isHls && video.canPlayType('application/vnd.apple.mpegurl')) {
                video.src = streamUrl;
            } else {
                video.src = streamUrl;
                video.addEventListener('error', function () {
                    if (statusText) {
                        statusText.textContent = 'تعذر تشغيل الفيديو، تأكد من أن الرابط مباشر ويدعمه المتصفح.';
                    }
                });
            }
        })();
    </script>
@endif

</body>
</html>