
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة مباراة | FootLive</title>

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
            max-width: 650px;
            margin: 30px auto;
            background: #1e293b;
            padding: 30px;
            border-radius: 12px;
        }

        label {
            display: block;
            margin: 18px 0 8px;
        }

        input, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #475569;
            border-radius: 7px;
            background: #0f172a;
            color: white;
            font-size: 15px;
        }

        button, a {
            display: inline-block;
            padding: 12px 18px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            margin-top: 22px;
            font-size: 14px;
        }

        button {
            background: #16a34a;
            color: white;
        }

        a {
            background: #475569;
            color: white;
        }

        .error {
            background: #7f1d1d;
            padding: 12px;
            border-radius: 7px;
        }

        .hint {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 6px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>إضافة مباراة جديدة</h1>

    @if($errors->any())
        <div class="error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.matches.store') }}" method="POST">
        @csrf

        <label>البطولة</label>
        <select name="competition_id">
            <option value="">بدون بطولة</option>

            @foreach($competitions as $competition)
                <option value="{{ $competition->id }}"
                    {{ old('competition_id') == $competition->id ? 'selected' : '' }}>
                    {{ $competition->name }}
                </option>
            @endforeach
        </select>

        <label>الفريق المستضيف *</label>
        <select name="home_team_id" required>
            <option value="">اختر الفريق الأول</option>

            @foreach($teams as $team)
                <option value="{{ $team->id }}"
                    {{ old('home_team_id') == $team->id ? 'selected' : '' }}>
                    {{ $team->name }}
                </option>
            @endforeach
        </select>

        <label>الفريق الضيف *</label>
        <select name="away_team_id" required>
            <option value="">اختر الفريق الثاني</option>

            @foreach($teams as $team)
                <option value="{{ $team->id }}"
                    {{ old('away_team_id') == $team->id ? 'selected' : '' }}>
                    {{ $team->name }}
                </option>
            @endforeach
        </select>

        <label>تاريخ ووقت المباراة *</label>
        <input type="datetime-local"
               name="starts_at"
               value="{{ old('starts_at') }}"
               required>

        <p class="hint">أدخل التاريخ والساعة حسب توقيت المغرب.</p>

        <label>حالة المباراة</label>
        <select name="status" required>
            <option value="scheduled">لم تبدأ</option>
            <option value="live">مباشرة</option>
            <option value="finished">انتهت</option>
        </select>

        <label>نتيجة الفريق المستضيف</label>
        <input type="number" name="home_score"
               min="0" value="{{ old('home_score') }}">

        <label>نتيجة الفريق الضيف</label>
        <input type="number" name="away_score"
               min="0" value="{{ old('away_score') }}">

        <!-- رابط البث الجديد -->
        <label>رابط البث المباشر (Stream URL)</label>
        <input type="url"
               name="stream_url"
               placeholder="https://example.com/video.mp4"
               value="{{ old('stream_url') }}">

        <p class="hint">
            أدخل رابط فيديو أو بث تملك حق استعماله. يمكن ترك الخانة فارغة.
        </p>

        <button type="submit">حفظ المباراة</button>

        <a href="{{ route('admin.matches.index') }}">رجوع</a>

    </form>

</div>

</body>
</html>
