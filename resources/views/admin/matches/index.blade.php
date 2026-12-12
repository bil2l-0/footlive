
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المباريات | FootLive</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 30px;
            background: #101827;
            color: white;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        a, button {
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .add { background: #16a34a; color: white; }
        .pending { background: #d97706; color: white; }
        .edit { background: #2563eb; color: white; }
        .delete { background: #dc2626; color: white; }

        .logout {
            background: #dc2626;
            color: white;
        }

        .logout:hover, .delete:hover {
            background: #b91c1c;
        }

        .add:hover { background: #15803d; }
        .pending:hover { background: #b45309; }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #1e293b;
        }

        th, td {
            padding: 15px;
            text-align: right;
            border-bottom: 1px solid #334155;
        }

        th { background: #263449; }

        .success, .error {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .success { background: #14532d; }
        .error { background: #7f1d1d; }

        .empty {
            text-align: center;
            padding: 25px;
            color: #cbd5e1;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .scheduled {
            background: #854d0e;
            color: white;
        }

        .starting-soon {
            background: #d97706;
            color: white;
        }

        .live {
            background: #991b1b;
            color: white;
        }

        .finished {
            background: #475569;
            color: white;
        }

        @media (max-width: 700px) {
            body { padding: 15px; }

            .top {
                align-items: flex-start;
            }

            .top-actions {
                flex-wrap: wrap;
            }

            table {
                min-width: 850px;
            }

            .table-wrapper {
                overflow-x: auto;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="top">
        <h1>إدارة المباريات</h1>

        <div class="top-actions">

            <a href="{{ route('admin.matches.create') }}" class="add">
                + إضافة مباراة
            </a>

            <a href="{{ route('admin.pending-matches.index') }}" class="pending">
                Pending Matches
            </a>

            <form action="{{ route('logout') }}" method="POST"
                  onsubmit="return confirm('هل تريد تسجيل الخروج؟')">
                @csrf

                <button type="submit" class="logout">
                    تسجيل الخروج
                </button>
            </form>

        </div>
    </div>

    @if(session('success'))
        <div class="success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="error">{{ session('error') }}</div>
    @endif

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>البطولة</th>
                    <th>المباراة</th>
                    <th>التاريخ والوقت</th>
                    <th>الحالة</th>
                    <th>النتيجة</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>

            <tbody>
                @forelse($matches as $match)

                    @php
                        if ($match->status === 'finished') {
                            $statusClass = 'finished';
                        } elseif (
                            !empty($match->stream_url) &&
                            $match->starts_at &&
                            $match->starts_at->isFuture()
                        ) {
                            $statusClass = 'starting-soon';
                        } elseif (
                            !empty($match->stream_url) &&
                            $match->starts_at &&
                            $match->starts_at->lte(now())
                        ) {
                            $statusClass = 'live';
                        } else {
                            $statusClass = 'scheduled';
                        }
                    @endphp

                    <tr>
                        <td>{{ $match->id }}</td>

                        <td>
                            {{ $match->competition?->name ?? 'بدون بطولة' }}
                        </td>

                        <td>
                            {{ $match->homeTeam?->name ?? 'غير محدد' }}
                            VS
                            {{ $match->awayTeam?->name ?? 'غير محدد' }}
                        </td>

                        <td>
                            {{ $match->starts_at?->format('Y-m-d H:i') ?? '-' }}
                        </td>

                        <td>
                            <span class="status {{ $statusClass }}">
                                {{ $match->display_status }}
                            </span>
                        </td>

                        <td>
                            {{ $match->home_score ?? '-' }}
                            :
                            {{ $match->away_score ?? '-' }}
                        </td>

                        <td>
                            <a href="{{ route('admin.matches.edit', $match) }}"
                               class="edit">
                                تعديل
                            </a>

                            <form action="{{ route('admin.matches.destroy', $match) }}"
                                  method="POST"
                                  style="display:inline;"
                                  onsubmit="return confirm('هل أنت متأكد من حذف المباراة؟')">
                                @csrf
                                @method('DELETE')

                                <button type="submit" class="delete">
                                    حذف
                                </button>
                            </form>
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td colspan="7" class="empty">
                            لا توجد مباريات حالياً
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:20px;">
        {{ $matches->links() }}
    </div>

</div>

</body>
</html>
