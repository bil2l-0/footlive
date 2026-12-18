
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Matches | FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #0b1220;
            color: #e5e7eb;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        h1 {
            margin: 0;
            font-size: 25px;
        }

        .subtitle {
            color: #94a3b8;
            margin-top: 8px;
            font-size: 14px;
        }

        .back-btn {
            background: #1e293b;
            color: white;
            padding: 11px 17px;
            border-radius: 8px;
            text-decoration: none;
        }

        .message {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .success {
            background: #064e3b;
            color: #a7f3d0;
        }

        .error {
            background: #7f1d1d;
            color: #fecaca;
        }

        .match-card {
            background: #111c2e;
            border: 1px solid #263449;
            border-radius: 13px;
            padding: 20px;
            margin-bottom: 16px;
        }

        .competition {
            color: #22c55e;
            font-weight: bold;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .teams {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 25px;
            text-align: center;
            margin-bottom: 20px;
        }

        .team {
            width: 35%;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 9px;
            font-weight: bold;
        }

        .team img {
            width: 58px;
            height: 58px;
            object-fit: contain;
            background: white;
            border-radius: 10px;
            padding: 5px;
        }

        .vs {
            color: #22c55e;
            font-weight: bold;
            font-size: 18px;
        }

        .details {
            text-align: center;
            color: #94a3b8;
            font-size: 14px;
            line-height: 1.9;
            border-top: 1px solid #263449;
            padding-top: 14px;
        }

        .source {
            display: inline-block;
            color: #60a5fa;
            text-decoration: none;
            margin-top: 5px;
            direction: ltr;
        }

        .actions {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 18px;
        }

        .actions form {
            margin: 0;
        }

        button {
            border: none;
            border-radius: 8px;
            padding: 11px 23px;
            color: white;
            font-weight: bold;
            cursor: pointer;
            font-size: 14px;
        }

        .approve {
            background: #16a34a;
        }

        .reject {
            background: #dc2626;
        }

        button:hover {
            opacity: .85;
        }

        .empty {
            text-align: center;
            padding: 50px 15px;
            background: #111c2e;
            border-radius: 12px;
            color: #94a3b8;
        }

        .pagination {
            margin-top: 25px;
        }

        .pagination nav {
            display: flex;
            justify-content: center;
        }

        .pagination a,
        .pagination span {
            color: white;
            background: #1e293b;
            padding: 9px 13px;
            margin: 3px;
            border-radius: 6px;
            text-decoration: none;
        }

        @media (max-width: 550px) {
            body {
                padding: 13px;
            }

            h1 {
                font-size: 21px;
            }

            .match-card {
                padding: 15px 10px;
            }

            .teams {
                gap: 8px;
            }

            .team {
                font-size: 13px;
                overflow-wrap: anywhere;
            }

            .team img {
                width: 48px;
                height: 48px;
            }

            .actions button {
                padding: 10px 17px;
            }
        }
    </style>
</head>

<body>
<div class="container">

    <div class="header">
        <div>
            <h1>Pending Matches ⚽</h1>
            <div class="subtitle">Review and approve imported matches</div>
        </div>

        <a href="{{ route('admin.matches.index') }}" class="back-btn">
            إدارة المباريات
        </a>
    </div>

    @if(session('success'))
        <div class="message success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="message error">{{ session('error') }}</div>
    @endif

    @forelse($matches as $match)

        <div class="match-card">

            <div class="competition" style="display:flex;align-items:center;justify-content:center;gap:9px;">
                @if($match->competition_type === 'domestic' && $match->country_flag)
                    <img src="{{ $match->country_flag }}" alt="{{ $match->country ?: 'Country flag' }}" style="width:32px;height:22px;object-fit:cover;border-radius:4px;">
                @elseif($match->competition_logo)
                    <img src="{{ $match->competition_logo }}" alt="" style="width:32px;height:32px;object-fit:contain;background:#fff;border-radius:6px;padding:3px;">
                @else
                    <span>🏆</span>
                @endif
                <span>{{ $match->competition_name ?: ($match->competition_source_name ?: 'بطولة غير محددة') }}</span>
            </div>

            <div class="teams">

                <div class="team">
                    @if($match->home_team_logo)
                        <img src="{{ $match->home_team_logo }}" alt="">
                    @else
                        <div>⚽</div>
                    @endif

                    <span>{{ $match->home_team_name ?: $match->home_team_source_name ?: 'Unknown Team' }}</span>
                </div>

                <div class="vs">VS</div>

                <div class="team">
                    @if($match->away_team_logo)
                        <img src="{{ $match->away_team_logo }}" alt="">
                    @else
                        <div>⚽</div>
                    @endif

                    <span>{{ $match->away_team_name ?: $match->away_team_source_name ?: 'Unknown Team' }}</span>
                </div>

            </div>

            <div class="details">
               📅 {{ $match->starts_at?->timezone('Africa/Casablanca')->format('Y-m-d') }}
                      <br>
🕒                 {{ $match->starts_at?->timezone('Africa/Casablanca')->format('H:i') }}

                @if($match->source_url)
                    <br>
                    <a class="source"
                       href="{{ $match->source_url }}"
                       target="_blank"
                       rel="noopener noreferrer">
                        View Source Match
                    </a>
                @endif
            </div>

            <div class="actions">

                <form method="POST"
                      action="{{ route('admin.pending-matches.approve', $match) }}"
                      onsubmit="return confirm('واش متأكد بغيتي توافق على هاد المباراة؟')">
                    @csrf
                    <button type="submit" class="approve">
                        ✓ Approve
                    </button>
                </form>

                <form method="POST"
                      action="{{ route('admin.pending-matches.reject', $match) }}"
                      onsubmit="return confirm('واش متأكد بغيتي ترفض هاد المباراة؟')">
                    @csrf
                    <button type="submit" class="reject">
                        ✕ Reject
                    </button>
                </form>

            </div>

        </div>

    @empty

        <div class="empty">
            <h2>لا توجد مباريات معلقة حالياً</h2>
            <p>المباريات التي سيجدها البوت ستظهر هنا.</p>
        </div>

    @endforelse

    <div class="pagination">
        {{ $matches->links() }}
    </div>

</div>
</body>
</html>
