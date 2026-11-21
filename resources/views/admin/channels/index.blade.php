
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة القنوات - FootLive</title>
</head>
<body style="background:#0f172a;color:white;font-family:Arial;padding:30px">

<div style="max-width:1100px;margin:auto">

    <h1>إدارة القنوات</h1>

    @if(session('success'))
        <div style="background:#166534;padding:12px;border-radius:6px;margin-bottom:15px">
            {{ session('success') }}
        </div>
    @endif

    <a href="{{ route('admin.channels.create') }}"
       style="display:inline-block;background:#2563eb;color:white;padding:12px 20px;text-decoration:none;border-radius:6px;margin-bottom:20px">
        + إضافة قناة جديدة
    </a>

    <table style="width:100%;border-collapse:collapse;background:#1e293b">
        <thead>
            <tr style="background:#334155">
                <th style="padding:14px">الاسم</th>
                <th style="padding:14px">اللغة</th>
                <th style="padding:14px">نوع البث</th>
                <th style="padding:14px">الحالة</th>
                <th style="padding:14px">الإجراءات</th>
            </tr>
        </thead>

        <tbody>
            @forelse($channels as $channel)
                <tr style="border-bottom:1px solid #475569">
                    <td style="padding:14px">{{ $channel->name }}</td>
                    <td style="padding:14px">{{ $channel->language ?? '-' }}</td>
                    <td style="padding:14px">{{ strtoupper($channel->stream_type) }}</td>
                    <td style="padding:14px">
                        @if($channel->is_active)
                            <span style="color:#4ade80">نشطة</span>
                        @else
                            <span style="color:#f87171">غير نشطة</span>
                        @endif
                    </td>
                    <td style="padding:14px">
                        <a href="{{ route('admin.channels.edit', $channel) }}"
                           style="color:#60a5fa">تعديل</a>

                        <form action="{{ route('admin.channels.destroy', $channel) }}"
                              method="POST" style="display:inline"
                              onsubmit="return confirm('هل تريد حذف هذه القناة؟')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                style="background:#dc2626;color:white;border:0;padding:7px 12px;border-radius:5px;cursor:pointer;margin-right:8px">
                                حذف
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="padding:25px;text-align:center">
                        لا توجد قنوات حالياً
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:20px">
        {{ $channels->links() }}
    </div>

</div>
</body>
</html>
