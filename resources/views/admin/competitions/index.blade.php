
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>البطولات | FootLive</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #0f172a;
            color: white;
        }
        .container {
            max-width: 1100px;
            margin: 50px auto;
            padding: 20px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            gap: 15px;
        }
        h1 { margin: 0; }
        .btn {
            display: inline-block;
            background: #16a34a;
            color: white;
            padding: 12px 18px;
            text-decoration: none;
            border-radius: 8px;
            border: 0;
            cursor: pointer;
        }
        .message {
            background: #166534;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 15px;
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
        th { background: #263449; }
        .active { color: #4ade80; }
        .inactive { color: #f87171; }
        .delete {
            background: #dc2626;
            color: white;
            padding: 8px 12px;
            border: 0;
            border-radius: 6px;
            cursor: pointer;
        }
        @media(max-width: 600px) {
            .container { margin: 15px auto; padding: 10px; }
            th, td { padding: 9px; font-size: 13px; }
            .header { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>

<div class="container">

    <div class="header">
        <h1>🏆 البطولات</h1>
        <a href="{{ route('admin.competitions.create') }}" class="btn">
            + إضافة بطولة
        </a>
    </div>

    @if(session('success'))
        <div class="message">
            {{ session('success') }}
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>اسم البطولة</th>
                <th>الدولة</th>
                <th>الحالة</th>
                <th>الإجراءات</th>
            </tr>
        </thead>

        <tbody>
            @forelse($competitions as $competition)
                <tr>
                    <td>{{ $competition->id }}</td>
                    <td>{{ $competition->name }}</td>
                    <td>{{ $competition->country ?? 'غير محدد' }}</td>
                    <td>
                        @if($competition->is_active)
                            <span class="active">نشطة</span>
                        @else
                            <span class="inactive">غير نشطة</span>
                        @endif
                    </td>
                    <td>
                        <a href="{{ route('admin.competitions.edit', $competition) }}">
                            تعديل
                        </a>

                        <form action="{{ route('admin.competitions.destroy', $competition) }}"
                              method="POST"
                              style="display:inline"
                              onsubmit="return confirm('هل تريد حذف هذه البطولة؟')">
                            @csrf
                            @method('DELETE')
                            <button class="delete" type="submit">حذف</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">لا توجد بطولات حالياً.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:20px">
        {{ $competitions->links() }}
    </div>

</div>
</body>
</html>
