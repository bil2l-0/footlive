
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل المباراة | FootLive</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 20px;
            background: #101827;
            color: white;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 900px;
            margin: 25px auto;
            background: #1e293b;
            padding: 28px;
            border-radius: 12px;
        }

        h1 {
            font-size: 25px;
            margin-bottom: 25px;
        }

        .section {
            margin-top: 25px;
            padding: 18px;
            background: #172337;
            border-radius: 9px;
        }

        .section h3 {
            margin-top: 0;
            color: #22c55e;
        }

        label {
            display: block;
            margin: 17px 0 8px;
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

        input:focus, select:focus {
            outline: none;
            border-color: #22c55e;
        }

        input[type="file"] {
            padding: 10px;
        }

        button, .back {
            display: inline-block;
            padding: 13px 20px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            margin-top: 22px;
            font-size: 15px;
        }

        button {
            background: #16a34a;
            color: white;
            width: 100%;
            font-weight: bold;
        }

        .back {
            background: #475569;
            color: white;
        }

        .hint {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 6px;
            line-height: 1.7;
        }

        .error {
            background: #7f1d1d;
            padding: 12px;
            border-radius: 7px;
        }

        .preview {
            display: none;
            width: 65px;
            height: 65px;
            object-fit: contain;
            margin-top: 10px;
            background: #0f172a;
            border: 1px solid #64748b;
            border-radius: 8px;
            padding: 5px;
        }

        .or {
            text-align: center;
            color: #94a3b8;
            margin: 18px 0;
        }

        .current-video {
            color: #22c55e;
            font-size: 13px;
            margin-top: 10px;
            word-break: break-all;
        }

        /* المستضيف يسار والضيف يمين */
        .teams-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            direction: ltr;
            gap: 15px;
        }

        .team-section {
            direction: rtl;
            margin-top: 25px;
        }

        .home-title {
            color: #22c55e !important;
        }

        .away-title {
            color: #38bdf8 !important;
        }

        /* ترتيب النتائج */
        .scores-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            direction: ltr;
            gap: 15px;
        }

        .score-item {
            direction: rtl;
        }

        @media (max-width: 600px) {
            .container {
                padding: 18px;
            }

            .teams-grid,
            .scores-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h1>تعديل المباراة</h1>

    @if($errors->any())
        <div class="error">
            <strong>تأكد من المعلومات التالية:</strong>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.matches.update', $match) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="section">
            <h3>🏆 معلومات البطولة</h3>

            <label>اسم البطولة</label>
            <input
                type="text"
                name="competition_name"
                list="competitions-list"
                placeholder="اكتب اسم البطولة أو اختر بطولة قديمة"
                value="{{ old('competition_name', $match->competition?->name) }}"
                autocomplete="off">

            <datalist id="competitions-list">
                @foreach($competitions as $competition)
                    <option value="{{ $competition->name }}">
                @endforeach
            </datalist>

            <label>رابط لوغو البطولة</label>
            <input
                type="url"
                name="competition_logo"
                class="logo-input"
                placeholder="https://example.com/logo.png"
                value="{{ old('competition_logo', $match->competition?->logo) }}">

            <img class="preview" alt="لوغو البطولة">
            <label>لوغو البطولة (من ملفات الجهاز)</label>
            <input type="file" name="competition_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو البطولة">
        </div>

        <!-- المستضيف على اليسار والضيف على اليمين -->
        <div class="teams-grid">

            <div class="section team-section">
                <h3 class="home-title">🏠 الفريق المستضيف (Home)</h3>

                <label>اسم الفريق *</label>
                <input
                    type="text"
                    name="home_team_name"
                    list="teams-list"
                    placeholder="اسم الفريق المستضيف"
                    value="{{ old('home_team_name', $match->homeTeam->name) }}"
                    autocomplete="off"
                    required>

                <label>رابط لوغو الفريق</label>
                <input
                    type="url"
                    name="home_team_logo"
                    class="logo-input"
                    placeholder="https://example.com/logo.png"
                    value="{{ old('home_team_logo', $match->homeTeam->logo) }}">

                <img class="preview" alt="لوغو الفريق المستضيف">
            <label>لوغو الفريق المستضيف (من ملفات الجهاز)</label>
            <input type="file" name="home_team_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو الفريق المستضيف" >
            </div>

            <div class="section team-section">
                <h3 class="away-title">✈️ الفريق الضيف (Away)</h3>

                <label>اسم الفريق *</label>
                <input
                    type="text"
                    name="away_team_name"
                    list="teams-list"
                    placeholder="اسم الفريق الضيف"
                    value="{{ old('away_team_name', $match->awayTeam->name) }}"
                    autocomplete="off"
                    required>

                <label>رابط لوغو الفريق</label>
                <input
                    type="url"
                    name="away_team_logo"
                    class="logo-input"
                    placeholder="https://example.com/logo.png"
                    value="{{ old('away_team_logo', $match->awayTeam->logo) }}">

                <img class="preview" alt="لوغو الفريق الضيف">
            <label>لوغو الفريق الضيف (من ملفات الجهاز)</label>
            <input type="file" name="away_team_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو الفريق الضيف" >
            </div>

        </div>

        <datalist id="teams-list">
            @foreach($teams as $team)
                <option value="{{ $team->name }}">
            @endforeach
        </datalist>

        <div class="section">
            <h3>⚽ معلومات المباراة</h3>

            <label>تاريخ ووقت المباراة *</label>
            <input
                type="datetime-local"
                name="starts_at"
                value="{{ old('starts_at', $match->starts_at->format('Y-m-d\TH:i')) }}"
                required>

            @php
                $editStatus = old('status', (
                    $match->stream_url && $match->starts_at && $match->starts_at->isFuture()
                ) ? 'starting_soon' : $match->status);
            @endphp

            <label>حالة المباراة</label>
            <select name="status" required>
                <option value="scheduled" @selected($editStatus == 'scheduled')>
                    لم تبدأ
                </option>

                <option value="starting_soon" @selected($editStatus == 'starting_soon')>
                    تبدأ قريباً (قبل موعد المباراة عند توفر رابط البث)
                </option>

                <option value="live" @selected($editStatus == 'live')>
                    مباشرة
                </option>

                <option value="finished" @selected($editStatus == 'finished')>
                    انتهت
                </option>
            </select>

            <div class="scores-grid">
                <div class="score-item">
                    <label>نتيجة المستضيف (يسار)</label>
                    <input
                        type="number"
                        name="home_score"
                        min="0"
                        value="{{ old('home_score', $match->home_score) }}">
                </div>

                <div class="score-item">
                    <label>نتيجة الضيف (يمين)</label>
                    <input
                        type="number"
                        name="away_score"
                        min="0"
                        value="{{ old('away_score', $match->away_score) }}">
                </div>
            </div>
        </div>

        <div class="section">
            <h3>📺 البث المباشر</h3>

            @if($match->stream_url)
                <p class="current-video">
                    يوجد رابط بث محفوظ حالياً.
                </p>
            @endif

            <label>رفع فيديو جديد من الحاسوب</label>
            <input
                type="file"
                name="stream_file"
                accept="video/mp4,video/webm,video/quicktime">

            <p class="hint">
                الصيغ المقبولة: MP4 وWEBM وMOV.
                الحد الأقصى في Laravel هو 200MB، وقد تفرض الاستضافة حداً أقل.
                إذا اخترت فيديو جديداً، سيحل محل رابط البث الحالي.
            </p>

            <div class="or">أو</div>

            <label>رابط البث المباشر</label>
            <input
                type="url"
                name="stream_url"
                placeholder="https://example.com/video.mp4"
                value="{{ old('stream_url', $match->stream_url) }}">

            <p class="hint">
                اترك الرابط كما هو إذا لم ترغب في تغييره.
                امسحه إذا أردت إزالة رابط البث، أو ارفع فيديو جديداً.
            </p>
        </div>

        <button type="submit">حفظ التعديلات</button>

        <a class="back" href="{{ route('admin.matches.index') }}">
            إلغاء
        </a>

    </form>

</div>

<script>
    document.querySelectorAll('.logo-input').forEach(input => {
        const preview = input.nextElementSibling;

        function updatePreview() {
            const url = input.value.trim();

            if (!url) {
                preview.style.display = 'none';
                preview.removeAttribute('src');
                return;
            }

            preview.style.display = 'block';
            preview.src = url;

            preview.onerror = () => {
                preview.style.display = 'none';
            };
        }

        input.addEventListener('input', updatePreview);

        if (input.value.trim()) {
            updatePreview();
        }
    });

    document.querySelectorAll('.logo-file-input').forEach(input => {
        const preview = input.parentElement.querySelector('.file-preview');

        input.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) {
                preview.style.display = 'none';
                preview.removeAttribute('src');
                return;
            }

            if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
                preview.style.display = 'none';
                preview.removeAttribute('src');
                alert('اختار صورة PNG أو JPG أو WEBP صالحة.');
                this.value = '';
                return;
            }

            const objectUrl = URL.createObjectURL(file);
            preview.onload = () => {
                preview.style.display = 'block';
                URL.revokeObjectURL(objectUrl);
            };
            preview.onerror = () => {
                preview.style.display = 'none';
                preview.removeAttribute('src');
                URL.revokeObjectURL(objectUrl);
                alert('تعذر فتح الصورة. جرّب حفظها بصيغة PNG أو JPG ثم أعد اختيارها.');
            };
            preview.src = objectUrl;
        });
    });
</script>

</body>
</html>
