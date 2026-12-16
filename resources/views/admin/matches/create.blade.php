
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<!-- FOOTLIVE-DEPLOY-CHECK-20261212 -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة مباراة | FootLive</title>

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
            max-width: 700px;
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

        .error {
            background: #7f1d1d;
            padding: 12px;
            border-radius: 7px;
        }

        .hint {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 6px;
            line-height: 1.7;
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
    </style>
</head>

<body>

<div class="container">

    <h1>إضافة مباراة جديدة</h1>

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

    <form action="{{ route('admin.matches.store') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="section">
            <h3>🏆 معلومات البطولة</h3>

            <label>اسم البطولة</label>
            <input
                type="text"
                name="competition_name"
                list="competitions-list"
                placeholder="اكتب اسم البطولة أو اختر بطولة قديمة"
                value="{{ old('competition_name') }}"
                autocomplete="off">

            <datalist id="competitions-list">
                @foreach($competitions as $competition)
                    <option value="{{ $competition->name }}">
                @endforeach
            </datalist>

            <p class="hint">
                يمكنك اختيار بطولة موجودة أو كتابة اسم بطولة جديدة.
            </p>

            <label>رابط لوغو البطولة</label>
            <input
                type="url"
                name="competition_logo"
                class="logo-input"
                placeholder="https://example.com/logo.png"
                value="{{ old('competition_logo') }}">

            <img class="preview" alt="معاينة لوغو البطولة">
            <label>لوغو البطولة (من ملفات الجهاز)</label>
            <input type="file" name="competition_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو البطولة" >
        </div>

        <div class="section">
            <h3>🏠 الفريق المستضيف</h3>

            <label>اسم الفريق *</label>
            <input
                type="text"
                name="home_team_name"
                list="teams-list"
                placeholder="اكتب اسم الفريق أو اختر فريقاً قديماً"
                value="{{ old('home_team_name') }}"
                autocomplete="off"
                required>

            <label>رابط لوغو الفريق</label>
            <input
                type="url"
                name="home_team_logo"
                class="logo-input"
                placeholder="https://example.com/team-logo.png"
                value="{{ old('home_team_logo') }}">

            <img class="preview" alt="معاينة لوغو الفريق المستضيف">

            <label>لوغو الفريق المستضيف (من ملفات الجهاز)</label>
            <input type="file" name="home_team_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو الفريق المستضيف" >
        </div>

        <div class="section">
            <h3>✈️ الفريق الضيف</h3>

            <label>اسم الفريق *</label>
            <input
                type="text"
                name="away_team_name"
                list="teams-list"
                placeholder="اكتب اسم الفريق أو اختر فريقاً قديماً"
                value="{{ old('away_team_name') }}"
                autocomplete="off"
                required>

            <label>رابط لوغو الفريق</label>
            <input
                type="url"
                name="away_team_logo"
                class="logo-input"
                placeholder="https://example.com/team-logo.png"
                value="{{ old('away_team_logo') }}">

            <img class="preview" alt="معاينة لوغو الفريق الضيف">
            <label>لوغو الفريق الضيف (من ملفات الجهاز)</label>
            <input type="file" name="away_team_logo_file" class="logo-file-input" accept="image/png,image/jpeg,image/webp">
            <p class="hint">الصيغ المقبولة: PNG أو JPG أو WEBP، الحجم الأقصى 5MB.</p>
            <img class="preview file-preview" alt="معاينة لوغو الفريق الضيف" >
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
                value="{{ old('starts_at') }}"
                required>

            <p class="hint">استعمل توقيت المغرب.</p>

            <label>حالة المباراة</label>
            <select name="status" required>
                <option value="scheduled" @selected(old('status', 'scheduled') == 'scheduled')>
                    لم تبدأ
                </option>

                <option value="starting_soon" @selected(old('status') == 'starting_soon')>
                    تبدأ قريباً
                </option>

                <option value="live" @selected(old('status') == 'live')>
                    مباشرة
                </option>

                <option value="finished" @selected(old('status') == 'finished')>
                    انتهت
                </option>
            </select>

            <p class="hint">
                تبدأ قريباً: ستظهر عندما يكون رابط البث موجوداً وموعد المباراة لم يصل بعد.
            </p>

            <label>نتيجة الفريق المستضيف</label>
            <input
                type="number"
                name="home_score"
                min="0"
                value="{{ old('home_score') }}">

            <label>نتيجة الفريق الضيف</label>
            <input
                type="number"
                name="away_score"
                min="0"
                value="{{ old('away_score') }}">
        </div>

        <div class="section">
            <h3>📺 البث المباشر</h3>

            <label>رفع فيديو من الحاسوب</label>
            <input
                type="file"
                name="stream_file"
                accept="video/mp4,video/webm,video/quicktime">

            <p class="hint">
                الصيغ المقبولة: MP4 وWEBM وMOV.
                الحد الأقصى في Laravel هو 200MB، وقد تفرض الاستضافة حداً أقل.
            </p>

            <div class="or">أو</div>

            <label>رابط البث المباشر</label>
            <input
                type="url"
                name="stream_url"
                placeholder="https://example.com/video.mp4"
                value="{{ old('stream_url') }}">

            <p class="hint">
                يمكنك رفع فيديو أو إدخال رابط مباشر. إذا اخترت فيديو، سيُستعمل بدل الرابط.
            </p>
        </div>

        <button type="submit">حفظ المباراة</button>

        <a class="back" href="{{ route('admin.matches.index') }}">
            رجوع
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

            preview.src = url;
            preview.style.display = 'block';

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
