
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FootLive | مباريات اليوم</title>

    <style>
        :root {
            --bg: #0f172a;
            --panel: #111c30;
            --card: #1e293b;
            --border: #334155;
            --green: #22c55e;
            --muted: #94a3b8;
            --white: #f8fafc;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--bg);
            color: var(--white);
            font-family: Arial, sans-serif;
            min-height: 100vh;
        }

        a {
            text-decoration: none;
        }

        .topbar {
            background: #111827;
            border-bottom: 1px solid #263449;
        }

        .navbar {
            max-width: 1250px;
            margin: auto;
            min-height: 76px;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
        }

        .brand {
            color: var(--white);
            font-size: 27px;
            font-weight: 900;
            letter-spacing: -.8px;
            white-space: nowrap;
        }

        .brand span {
            color: var(--green);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .nav-links a {
            color: #cbd5e1;
            font-size: 14px;
            transition: .2s;
        }

        .nav-links a:hover {
            color: var(--green);
        }

        .nav-admin {
            background: var(--green);
            color: #052e16 !important;
            padding: 11px 18px;
            border-radius: 7px;
            font-weight: bold;
        }

        .page {
            max-width: 1250px;
            margin: 30px auto 70px;
            padding: 0 24px;
        }

        .hero {
            min-height: 310px;
            padding: 48px;
            border-radius: 15px;
            border: 1px solid #334155;
            background:
                radial-gradient(ellipse at 12% 50%, rgba(34,197,94,.12), transparent 38%),
                linear-gradient(110deg, #172b35, #172238 55%, #1e293b);
            display: flex;
            align-items: center;
            justify-content: space-between;
            overflow: hidden;
            position: relative;
        }

        .hero-content {
            max-width: 650px;
            position: relative;
            z-index: 2;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #4ade80;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 20px;
        }

        .live-dot {
            width: 8px;
            height: 8px;
            background: #22c55e;
            border-radius: 50%;
            box-shadow: 0 0 12px #22c55e;
        }

        .hero h1 {
            font-size: clamp(30px, 4vw, 48px);
            line-height: 1.35;
            margin-bottom: 18px;
            font-weight: 900;
        }

        .hero h1 span {
            color: var(--green);
        }

        .hero p {
            color: #b6c2d3;
            font-size: 15px;
            line-height: 2;
            max-width: 560px;
        }

        .hero-art {
            position: absolute;
            left: 7%;
            top: 50%;
            transform: translateY(-50%) rotate(-13deg);
            font-size: 175px;
            opacity: .13;
            filter: grayscale(1);
        }

        .hero-bottom {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 28px;
        }

        .hero-link {
            display: inline-block;
            background: var(--green);
            color: #052e16;
            padding: 13px 22px;
            border-radius: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        .hero-note {
            color: #94a3b8;
            font-size: 12px;
        }

        .section {
            margin-top: 42px;
        }

        .section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #29364b;
            padding-bottom: 17px;
            margin-bottom: 22px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .title-mark {
            width: 4px;
            height: 25px;
            border-radius: 5px;
            background: var(--green);
        }

        .section-title h2 {
            font-size: 22px;
            font-weight: 800;
        }

        .date-label {
            color: var(--muted);
            font-size: 13px;
            direction: ltr;
        }

        .competitions {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 17px;
        }

        .competition {
            min-height: 155px;
            padding: 23px;
            border-radius: 11px;
            background: linear-gradient(145deg, #202e43, #172338);
            border: 1px solid #334155;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: var(--white);
            transition: .25s;
            position: relative;
            overflow: hidden;
        }

        .competition::after {
            content: "";
            position: absolute;
            width: 110px;
            height: 110px;
            left: -35px;
            bottom: -55px;
            border: 1px solid rgba(34,197,94,.13);
            border-radius: 50%;
            box-shadow: 0 0 0 15px rgba(34,197,94,.025),
                        0 0 0 30px rgba(34,197,94,.02);
        }

        .competition:hover {
            transform: translateY(-5px);
            border-color: var(--green);
            background: linear-gradient(145deg, #263b4a, #1b2b40);
        }

        .competition-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .cup {
            width: 42px;
            height: 42px;
            border-radius: 9px;
            background: rgba(34,197,94,.12);
            color: #4ade80;
            display: grid;
            place-items: center;
            font-size: 21px;
        }

        .competition-arrow {
            color: #64748b;
            font-size: 20px;
        }

        .competition h3 {
            font-size: 18px;
            margin-top: 22px;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }

        .competition-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: var(--muted);
            font-size: 12px;
            position: relative;
            z-index: 1;
        }

        .competition-bottom strong {
            color: #4ade80;
            font-size: 13px;
        }

        .empty {
            background: #172338;
            border: 1px solid #334155;
            border-radius: 11px;
            padding: 65px 20px;
            text-align: center;
        }

        .empty-icon {
            font-size: 42px;
            margin-bottom: 17px;
        }

        .empty h3 {
            font-size: 19px;
            margin-bottom: 10px;
        }

        .empty p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.8;
        }

        .footer {
            background: #111827;
            border-top: 1px solid #263449;
            padding: 28px 20px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
        }

        .footer strong {
            color: var(--green);
        }

        @media (max-width: 850px) {
            .competitions {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .hero {
                min-height: 280px;
            }

            .hero-art {
                left: 2%;
                font-size: 130px;
            }
        }

        @media (max-width: 600px) {
            .navbar {
                min-height: 65px;
                padding: 0 15px;
            }

            .brand {
                font-size: 23px;
            }

            .nav-links {
                gap: 12px;
            }

            .nav-links a {
                font-size: 12px;
            }

            .nav-links a:nth-child(2) {
                display: none;
            }

            .nav-admin {
                padding: 9px 11px;
            }

            .page {
                padding: 0 13px;
                margin-top: 18px;
            }

            .hero {
                min-height: 270px;
                padding: 29px 22px;
                border-radius: 12px;
            }

            .hero h1 {
                font-size: 30px;
            }

            .hero p {
                font-size: 13px;
            }

            .hero-art {
                left: -15px;
                font-size: 100px;
            }

            .hero-bottom {
                flex-wrap: wrap;
                margin-top: 20px;
            }

            .hero-link {
                padding: 11px 15px;
                font-size: 13px;
            }

            .section {
                margin-top: 32px;
            }

            .section-title h2 {
                font-size: 19px;
            }

            .competitions {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .competition {
                min-height: 140px;
                padding: 19px;
            }

            .empty {
                padding: 45px 15px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <nav class="navbar">
        <a href="{{ url('/') }}" class="brand">Foot<span>Live</span> ⚽</a>

        <div class="nav-links">
            <a href="{{ url('/') }}">الرئيسية</a>
            <a href="#competitions">دوريات اليوم</a>
            <a href="{{ route('admin.matches.index') }}" class="nav-admin">لوحة الإدارة</a>
        </div>
    </nav>
</header>

<main class="page">

    <section class="hero">
        <div class="hero-content">
            <div class="eyebrow">
                <span class="live-dot"></span>
                منصة متابعة كرة القدم
            </div>

            <h1>
                كل كرة القدم<br>
                <span>في مكان واحد</span>
            </h1>

            <p>
                تابع مباريات اليوم، اكتشف الدوريات والفرق،
                وابقَ على اطلاع بكل تفاصيل المواجهات في FootLive.
            </p>

            <div class="hero-bottom">
                <a href="#competitions" class="hero-link">اكتشف مباريات اليوم ←</a>
                <span class="hero-note">كل ما يهمك في عالم كرة القدم</span>
            </div>
        </div>

        <div class="hero-art">⚽</div>
    </section>

    <section class="section" id="competitions">

        <div class="section-head">
            <div class="section-title">
                <span class="title-mark"></span>
                <h2>دوريات اليوم</h2>
            </div>

            <span class="date-label">{{ now()->format('Y/m/d') }}</span>
        </div>

        @if($competitions->count() > 0)

            <div class="competitions">

                @foreach($competitions as $competition)

                    <a href="{{ route('competition.show', $competition->id) }}"
                       class="competition">

                        <div class="competition-top">
                            <div class="cup">🏆</div>
                            <span class="competition-arrow">←</span>
                        </div>

                        <h3>{{ $competition->name }}</h3>

                        <div class="competition-bottom">
                            <span><strong>{{ $competition->matches_count }}</strong> مباريات اليوم</span>
                            <span>عرض المباريات</span>
                        </div>

                    </a>

                @endforeach

            </div>

        @else

            <div class="empty">
                <div class="empty-icon">⚽</div>
                <h3>لا توجد مباريات اليوم</h3>
                <p>لم تتم إضافة أي مباريات لهذا اليوم حتى الآن.<br>عد لاحقاً لمتابعة جديد المباريات.</p>
            </div>

        @endif

    </section>

</main>

<footer class="footer">
    <strong>FootLive ⚽</strong>
    <p style="margin-top: 9px;">منصة متابعة مباريات كرة القدم</p>
</footer>

</body>
</html>
