
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $competition->name }} - FootLive</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #0f172a;
            color: white;
            font-family: Arial, sans-serif;
        }

        header {
            background: #111827;
            padding: 25px;
            text-align: center;
            border-bottom: 1px solid #263449;
        }

        header h1 {
            color: #22c55e;
            font-size: 30px;
        }

        .container {
            max-width: 1000px;
            margin: 40px auto;
            padding: 20px;
        }

        .back {
            display: inline-block;
            color: #22c55e;
            text-decoration: none;
            margin-bottom: 25px;
        }

        .match {
            display: block;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 15px;
            text-decoration: none;
            color: white;
            transition: 0.2s;
        }

        .match:hover {
            border-color: #22c55e;
            transform: translateY(-3px);
            background: #263449;
        }

        .teams {
            display: flex;
            justify-content: space-around;
            align-items: center;
            gap: 15px;
        }

        .team {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            flex: 1;
            text-align: center;
            font-weight: bold;
        }

        .team img {
            width: 55px;
            height: 55px;
            object-fit: contain;
        }

        .score {
            color: #22c55e;
            font-size: 25px;
            font-weight: bold;
        }

        .status {
            margin-top: 20px;
            text-align: center;
            color: #22c55e;
        }

        .time {
            margin-top: 10px;
            text-align: center;
            color: #9ca3af;
        }

        .empty {
            background: #1e293b;
            padding: 30px;
            border-radius: 12px;
            text-align: center;
            color: #9ca3af;
        }

        .watch {
            text-align: center;
            margin-top: 15px;
            color: #22c55e;
            font-weight: bold;
        }
    </style>
</head>

<body>

<header>
    <h1>FootLive ⚽</h1>
</header>

<main class="container">

    <a href="{{ url('/') }}" class="back">
        ← العودة إلى الدوريات
    </a>

    <h2 style="margin-bottom: 25px;">
        مباريات {{ $competition->name }}
    </h2>

    @if($matches->count() > 0)

        @foreach($matches as $match)

            <a href="{{ route('match.show', $match->id) }}" class="match">

                <div class="teams">

                    <div class="team">
                        @if($match->homeTeam->logo)
                            <img src="{{ $match->homeTeam->logo }}" alt="{{ $match->homeTeam->name }}">
                        @endif

                        <span>{{ $match->homeTeam->name }}</span>
                    </div>

                    <div class="score">
                        @if($match->home_score !== null && $match->away_score !== null)
                            {{ $match->home_score }} - {{ $match->away_score }}
                        @else
                            VS
                        @endif
                    </div>

                    <div class="team">
                        @if($match->awayTeam->logo)
                            <img src="{{ $match->awayTeam->logo }}" alt="{{ $match->awayTeam->name }}">
                        @endif

                        <span>{{ $match->awayTeam->name }}</span>
                    </div>

                </div>

                <div class="status">
                    @if($match->status === 'live')
                        🔴 مباشر
                    @elseif($match->status === 'finished')
                        انتهت المباراة
                    @else
                        لم تبدأ بعد
                    @endif
                </div>

                <div class="time">
                    {{ $match->starts_at->format('H:i') }}
                </div>

                <div class="watch">
                    📺 اضغط لمشاهدة المباراة
                </div>

            </a>

        @endforeach

    @else

        <div class="empty">
            لا توجد مباريات لهذا الدوري اليوم.
        </div>

    @endif

</main>

</body>
</html>
