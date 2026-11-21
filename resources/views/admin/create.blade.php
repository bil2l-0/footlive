
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة بطولة | FootLive</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #0f172a;
            color: white;
        }

        .container {
            max-width: 650px;
            margin: 50px auto;
            padding: 25px;
            background: #1e293b;
            border-radius: 12px;
        }

        h1 { margin-top: 0; }

        label {
            display: block;
            margin: 18px 0 8px;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #475569;
            border-radius: 7px;
            background: #0f172a;
            color: white;
        }

        .checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkbox input {
            width: auto;
        }

        button, .back {
            display: inline-block;
            padding: 12px 18px;
            margin-top: 20px;
            border: 0;
            border-radius: 7px;
            background: #16a34a;
            color: white;
            text-decoration: none;
            cursor: pointer;
        }

        .back { background: #475569; }

        .error {
            color: #f87171;
            font-size: 14px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>🏆 إضافة بطولة جديدة</h1>

    @if($errors->any())
        <div class="error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.competitions.store') }}" method="POST">
        @csrf

        <label>اسم البطولة *</label>
        <input
            type="text"
            name="name"
            value="{{ old('name') }}"
            placeholder="مثال: UEFA Champions League"
            required
        >

        <label>الدولة</label>
        <input
            type="text"
            name="country"
            value="{{ old('country') }}"
            placeholder="مثال: أوروبا"
        >

        <label>رابط شعار البطولة</label>
        <input
            type="text"
            name="logo"
            value="{{ old('logo') }}"
            placeholder="https://example.com/logo.png"
        >

        <label class="checkbox">
            <input type="checkbox" name="is_active" value="1" checked>
            بطولة نشطة
        </label>

        <button type="submit">حفظ البطولة</button>

        <a href="{{ route('admin.competitions.index') }}" class="back">
            رجوع
        </a>
    </form>

</div>

</body>
</html>
