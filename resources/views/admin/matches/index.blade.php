<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المباريات | FootLive</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 24px;
            background: #0b1220; color: #f8fafc;
            font-family: Arial, sans-serif;
        }
        .container { max-width: 1250px; margin: auto; }
        .top {
            display: flex; justify-content: space-between; align-items: center;
            gap: 14px; flex-wrap: wrap; margin-bottom: 22px;
        }
        h1 { margin: 0; font-size: 25px; }
        .top-actions { display: flex; align-items: center; gap: 9px; flex-wrap: wrap; }
        a, button {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 10px 14px; border: 0; border-radius: 9px;
            text-decoration: none; cursor: pointer; font-size: 14px;
            font-weight: 700; color: white;
        }
        .add { background: #16a34a; }
        .pending { background: #b45309; }
        .doctor { background: #0f766e; }
        .logout, .delete { background: #dc2626; }
        .edit { background: #2563eb; }
        .day-nav {
            display: grid; grid-template-columns: 1fr auto 1fr; align-items: center;
            gap: 12px; padding: 15px; margin-bottom: 18px;
            background: #172337; border: 1px solid #26364e; border-radius: 14px;
        }
        .day-nav a { background: #26364e; min-width: 105px; }
        .day-nav a:hover { background: #334963; }
        .day-nav .next { justify-self: start; }
        .day-nav .previous { justify-self: end; }
        .day-title { text-align: center; }
        .day-title strong { display: block; font-size: 19px; }
        .day-title small { color: #9fb0c5; display: block; margin-top: 5px; }
        .success, .error {
            padding: 12px 15px; border-radius: 9px; margin-bottom: 15px;
        }
        .success { background: #14532d; }
        .error { background: #7f1d1d; }
        .table-wrapper {
            overflow: hidden; border: 1px solid #26364e;
            border-radius: 13px; background: #172337;
        }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 14px 12px; text-align: right; border-bottom: 1px solid #2a3a50; }
        th { background: #22334b; color: #dbeafe; font-size: 13px; }
        tbody tr:hover { background: #1d2c42; }
        tbody tr:last-child td { border-bottom: 0; }
        .status {
            display: inline-block; padding: 6px 10px; border-radius: 20px;
            font-size: 12px; font-weight: 700; white-space: nowrap;
        }
        .scheduled { background: #854d0e; color: #fff; }
        .starting-soon { background: #991b1b; color: #fff; }
        .live { background: #991b1b; color: #fff; }
        .finished { background: #475569; color: #fff; }
        .match-name { font-weight: 700; line-height: 1.5; }
        .match-teams {
            display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
            align-items: center; gap: 8px; min-width: 0; width: 100%;
        }
        .team-side {
            display: flex; align-items: center; justify-content: center;
            gap: 7px; min-width: 0;
        }
        .team-logo, .team-logo-placeholder {
            width: 34px; height: 34px; flex: 0 0 34px;
            object-fit: contain;
        }
        .team-logo-placeholder {
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 50%; background: #26364e; font-size: 18px;
        }
        .team-name {
            min-width: 0; overflow-wrap: anywhere;
            line-height: 1.35; display: -webkit-box;
            -webkit-box-orient: vertical; -webkit-line-clamp: 2;
            overflow: hidden;
        }
        .versus {
            color: #91a4bd; font-size: 11px; font-weight: 800;
            white-space: nowrap; padding: 3px 6px;
            border-radius: 6px; background: #26364e;
        }
        .score { font-weight: 800; direction: ltr; white-space: nowrap; }
        .actions { display: flex; gap: 7px; flex-wrap: wrap; align-items: center; }
        .actions form { margin: 0; }
        .empty { text-align: center; padding: 35px 15px; color: #b8c5d6; }
        .count {
            display: inline-block; margin-bottom: 12px; color: #a8b8cc;
            font-size: 13px;
        }
        @media (max-width: 760px) {
            body { padding: 13px; }
            .top { align-items: stretch; }
            h1 { font-size: 21px; }
            .top-actions { display: grid; grid-template-columns: 1fr 1fr; }
            .top-actions a, .top-actions form, .top-actions button { width: 100%; }
            .top-actions form { grid-column: 1 / -1; }
            .day-nav { gap: 6px; padding: 10px 8px; }
            .day-nav a { min-width: 0; padding: 10px 8px; font-size: 12px; }
            .day-title strong { font-size: 15px; }
            .day-title small { font-size: 11px; }
            .table-wrapper { overflow: visible; border: 0; background: transparent; }
            table, tbody { display: block; width: 100%; }
            thead { display: none; }
            tbody tr {
                display: grid; grid-template-columns: 1fr 1fr;
                gap: 0 12px; margin-bottom: 12px; padding: 9px 12px;
                border: 1px solid #2a3a50; border-radius: 12px;
                background: #172337;
            }
            tbody td {
                display: flex; flex-direction: column; gap: 5px;
                padding: 9px 2px; border-bottom: 1px solid #2a3a50;
                min-width: 0; overflow-wrap: anywhere; font-size: 13px;
            }
            tbody td::before {
                content: attr(data-label); color: #91a4bd;
                font-size: 11px; font-weight: 700;
            }
            tbody td:nth-last-child(1) { grid-column: 1 / -1; border-bottom: 0; }
            tbody td[data-label="المباراة"] {
                grid-column: 1 / -1; align-items: stretch;
                padding: 12px 2px; border-bottom: 1px solid #2a3a50;
            }
            tbody td[data-label="المباراة"]::before { margin-bottom: 7px; }
            .match-teams { gap: 5px; }
            .team-side { flex-direction: column; gap: 5px; text-align: center; }
            .team-logo, .team-logo-placeholder {
                width: 38px; height: 38px; flex-basis: 38px;
            }
            .team-name {
                width: 100%; font-size: 12px; text-align: center;
                min-height: 30px; overflow-wrap: break-word;
            }
            .versus { font-size: 10px; padding: 3px 5px; }
            tbody td.empty { grid-column: 1 / -1; display: block; }
            tbody td.empty::before { content: none; }
            .actions { gap: 7px; }
            .actions a, .actions button { padding: 9px 12px; }
        }
        @media (max-width: 380px) {
            .day-nav a { font-size: 11px; }
            .day-title strong { font-size: 13px; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="top">
        <h1>إدارة المباريات</h1>
        <div class="top-actions">
            <a href="{{ route('admin.matches.create') }}" class="add">+ إضافة مباراة</a>
            <a href="{{ route('admin.pending-matches.index') }}" class="pending">Pending Matches</a>
            <a href="{{ route('admin.ai-doctor.index') }}" class="doctor">🩺 AI Doctor</a>
            <form action="{{ route('logout') }}" method="POST" onsubmit="return confirm('هل تريد تسجيل الخروج؟')">
                @csrf
                <button type="submit" class="logout">تسجيل الخروج</button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="error">{{ session('error') }}</div>
    @endif

    <div class="day-nav">
        <a class="next" href="{{ route('admin.matches.index', ['date' => $date->copy()->subDay()->toDateString()]) }}">← Previous · اليوم السابق</a>
        <div class="day-title">
            <strong>{{ $dayLabel }}</strong>
            <small>{{ $date->format('Y-m-d') }}</small>
        </div>
        <a class="previous" href="{{ route('admin.matches.index', ['date' => $date->copy()->addDay()->toDateString()]) }}">Next · اليوم التالي →</a>
    </div>

    <div class="count">عدد المباريات: {{ $matches->count() }}</div>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>#</th><th>البطولة</th><th>المباراة</th>
                    <th>التاريخ والوقت</th><th>الحالة</th><th>النتيجة</th><th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($matches as $match)
                    @php
                        if ($match->status === 'finished') {
                            $statusClass = 'finished';
                        } elseif ($match->status === 'live') {
                            $statusClass = 'live';
                        } elseif ($match->status === 'starting_soon') {
                            $statusClass = 'starting-soon';
                        } else {
                            $statusClass = 'scheduled';
                        }
                    @endphp
                    <tr>
                        <td data-label="#"> {{ $match->id }} </td>
                        <td data-label="البطولة">{{ $match->competition?->name ?? 'بدون بطولة' }}</td>
                        <td data-label="المباراة" class="match-name">
                            <div class="match-teams">
                                <span class="team-side">
                                    @if($match->homeTeam?->logo)
                                        <img class="team-logo" src="{{ $match->homeTeam->logo }}" alt="{{ $match->homeTeam->name }}" loading="lazy">
                                    @else
                                        <span class="team-logo-placeholder">⚽</span>
                                    @endif
                                    <span class="team-name">{{ $match->homeTeam?->name ?? 'غير محدد' }}</span>
                                </span>
                                <span class="versus">VS</span>
                                <span class="team-side">
                                    @if($match->awayTeam?->logo)
                                        <img class="team-logo" src="{{ $match->awayTeam->logo }}" alt="{{ $match->awayTeam->name }}" loading="lazy">
                                    @else
                                        <span class="team-logo-placeholder">⚽</span>
                                    @endif
                                    <span class="team-name">{{ $match->awayTeam?->name ?? 'غير محدد' }}</span>
                                </span>
                            </div>
                        </td>
                        <td data-label="التاريخ والوقت">{{ $match->starts_at?->format('Y-m-d H:i') ?? '-' }}</td>
                        <td data-label="الحالة"><span class="status {{ $statusClass }}">{{ $match->display_status }}</span></td>
                        <td data-label="النتيجة" class="score">{{ $match->home_score ?? ($match->status === 'live' ? 0 : '-') }} : {{ $match->away_score ?? ($match->status === 'live' ? 0 : '-') }}</td>
                        <td data-label="الإجراءات">
                            <div class="actions">
                                <a href="{{ route('admin.matches.edit', $match) }}" class="edit">تعديل</a>
                                <form action="{{ route('admin.matches.destroy', $match) }}" method="POST"
                                      onsubmit="return confirm('هل أنت متأكد من حذف المباراة؟')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="delete">حذف</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">ما كايناش مباريات فهاد النهار.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
