
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الفرق | FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #101827;
            color: #fff;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        h1 {
            margin-bottom: 25px;
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 15px;
        }

        a, button {
            border: none;
            padding: 10px 16px;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .add {
            background: #16a34a;
            color: white;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #1e293b;
            border-radius: 10px;
            overflow: hidden;
        }

        th, td {
            padding: 15px;
            text-align: right;
            border-bottom: 1px solid #334155;
        }

        th {
            background: #263449;
        }

        .edit {
            background: #2563eb;
            color: white;
        }

        .delete {
            background: #dc2626;
            color: white;
        }

        .success {
            background: #14532d;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .error {
            background: #7f1d1d;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #cbd5e1;
        }
    </style>
</head>

<body>

<div class="container">

    <div class="top">
        <h1>إدارة الفرق</h1>

        <a href="{{ route('admin.teams.create') }}" class="add">
            + إضافة فريق
        </a>
    </div>

    @if(session('success'))
        <div class="success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="error">{{ session('error') }}</div>
    @endif

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>اسم الفريق</th>
                <th>الاسم المختصر</th>
                <th>الدولة</th>
                <th>الإجراءات</th>
            </tr>
        </thead>

        <tbody>
            @forelse($teams as $team)
                <tr>
                    <td>{{ $team->id }}</td>
                    <td>{{ $team->name }}</td>
                    <td>{{ $team->short_name ?? '-' }}</td>
                    <td>{{ $team->country ?? '-' }}</td>
                    <td>
                        <a href="{{ route('admin.teams.edit', $team) }}"
                           class="edit">
                            تعديل
                        </a>

                        <form action="{{ route('admin.teams.destroy', $team) }}"
                              method="POST"
                              style="display:inline;"
                              onsubmit="return confirm('هل أنت متأكد من حذف الفريق؟')">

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
                    <td colspan="5" class="empty">
                        لا توجد فرق حالياً
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:20px;">
        {{ $teams->links() }}
    </div>

</div>

</body>
</html>
