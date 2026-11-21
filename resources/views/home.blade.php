
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>FootLive - الدوريات</title>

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
            font-size: 32px;
        }

        header p {
            color: #9ca3af;
            margin-top: 10px;
        }

        .container {
            max-width: 1100px;
            margin: 40px auto;
            padding: 20px;
        }

        .container h2 {
            margin-bottom: 25px;
            font-size: 24px;
        }

        .competitions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .competition {
            display: block;
            background: #1e293b;
            padding: 30px 20px;
            border-radius: 12px;
            text-align: center;
            border: 1px solid #334155;
            transition: 0.3s;
            text-decoration: none;
            color: white;
            cursor: pointer;
        }

        .competition:hover {
            transform: translateY(-5px);
            border-color: #22c55e;
        }

        .competition h3 {
            font-size: 20px;
            margin-bottom: 12px;
        }

        .competition span {
            color: #22c55e;
            font-size: 14px;
        }

        .empty {
            background: #1e293b;
            padding: 30px;
            border-radius: 12px;
            text-align: center;
            color: #9ca3af;
        }
    </style>
</head>

<body>

    <header>
        <h1>FootLive ⚽</h1>
        <p>جميع مباريات كرة القدم في مكان واحد</p>
    </header>

    <main class="container">

        <h2>دوريات اليوم</h2>

        @if($competitions->count() > 0)

            <div class="competitions">

                @foreach($competitions as $competition)

                    <a href="{{ route('competition.show', $competition->id) }}"
                       class="competition">

                        <h3>{{ $competition->name }}</h3>

                        <span>
                            {{ $competition->matches_count }} مباريات اليوم
                        </span>

                    </a>

                @endforeach

            </div>

        @else

            <div class="empty">
                لا توجد مباريات اليوم حالياً.
            </div>

        @endif

    </main>

</body>
</html>
