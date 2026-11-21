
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

        .back {
            display: inline-block;
            margin-top: 25px;
            color: #22c55e;
            text-decoration: none;
        }

        @media(max-width: 600px) {
            .team h3 {
                font-size: 15px;
            }

            .score {
                font-size: 24px;
            }

            .empty-state h2 {
                font-size: 19px;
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

            <video controls playsinline>
                <source src="{{ $match->stream_url }}" type="video/mp4">
                المتصفح ديالك لا يدعم تشغيل الفيديو.
            </video>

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

    <a href="{{ route('competition.show', $match->competition_id) }}" class="back">
        ← العودة إلى مباريات الدوري
    </a>

</div>

</body>
</html>
