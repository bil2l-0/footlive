
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل المباراة - FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            background: #0f172a;
            color: white;
            font-family: Arial;
            padding: 30px;
        }

        .container {
            max-width: 800px;
            margin: 30px auto;
            background: #1e293b;
            padding: 25px;
            border-radius: 12px;
        }

        label {
            display: block;
            margin-top: 18px;
        }

        input, select {
            width: 100%;
            padding: 12px;
            margin: 10px 0;
            background: #0f172a;
            color: white;
            border: 1px solid #475569;
            border-radius: 6px;
        }

        button {
            background: #16a34a;
            color: white;
            padding: 12px 25px;
            border: 0;
            border-radius: 6px;
            cursor: pointer;
            margin-top: 20px;
        }

        a {
            color: white;
            margin-right: 15px;
        }

        .hint {
            color: #94a3b8;
            font-size: 12px;
        }

        .error {
            background: #7f1d1d;
            padding: 12px;
            border-radius: 7px;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>تعديل المباراة</h2>

    @if($errors->any())
        <div class="error">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form action="{{ route('admin.matches.update', $match) }}" method="POST">
        @csrf
        @method('PUT')

        <label>البطولة</label>
        <select name="competition_id">
            <option value="">بدون بطولة</option>
            @foreach($competitions as $competition)
                <option value="{{ $competition->id }}"
                    @selected(old('competition_id', $match->competition_id) == $competition->id)>
                    {{ $competition->name }}
                </option>
            @endforeach
        </select>

        <label>الفريق الأول</label>
        <select name="home_team_id" required>
            @foreach($teams as $team)
                <option value="{{ $team->id }}"
                    @selected(old('home_team_id', $match->home_team_id) == $team->id)>
                    {{ $team->name }}
                </option>
            @endforeach
        </select>

        <label>الفريق الثاني</label>
        <select name="away_team_id" required>
            @foreach($teams as $team)
                <option value="{{ $team->id }}"
                    @selected(old('away_team_id', $match->away_team_id) == $team->id)>
                    {{ $team->name }}
                </option>
            @endforeach
        </select>

        <label>تاريخ ووقت المباراة</label>
        <input type="datetime-local" name="starts_at"
            value="{{ old('starts_at', $match->starts_at->format('Y-m-d\TH:i')) }}"
            required>

        <label>حالة المباراة</label>
        <select name="status" required>
            <option value="scheduled" @selected(old('status', $match->status) == 'scheduled')>لم تبدأ</option>
            <option value="live" @selected(old('status', $match->status) == 'live')>مباشرة</option>
            <option value="finished" @selected(old('status', $match->status) == 'finished')>انتهت</option>
        </select>

        <label>نتيجة الفريق الأول</label>
        <input type="number" name="home_score" min="0"
            value="{{ old('home_score', $match->home_score) }}">

        <label>نتيجة الفريق الثاني</label>
        <input type="number" name="away_score" min="0"
            value="{{ old('away_score', $match->away_score) }}">

        <!-- رابط البث -->
        <label>رابط البث المباشر (Stream URL)</label>
        <input type="url"
            name="stream_url"
            value="{{ old('stream_url', $match->stream_url) }}"
            placeholder="https://example.com/video.mp4">

        <p class="hint">
            يمكنك تغيير رابط البث أو ترك الخانة فارغة لإزالته.
        </p>

        <button type="submit">حفظ التعديلات</button>

        <a href="{{ route('admin.matches.index') }}">إلغاء</a>

    </form>

</div>

</body>
</html>
