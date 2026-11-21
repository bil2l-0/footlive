
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة فريق | FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #101827;
            color: white;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            background: #1e293b;
            padding: 30px;
            border-radius: 12px;
        }

        h1 {
            margin-top: 0;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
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
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>إضافة فريق جديد</h1>

    @if($errors->any())
        <div class="error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.teams.store') }}" method="POST">
        @csrf

        <label>اسم الفريق *</label>
        <input type="text" name="name"
               value="{{ old('name') }}"
               placeholder="مثلاً: Real Madrid" required>

        <label>الاسم المختصر</label>
        <input type="text" name="short_name"
               value="{{ old('short_name') }}"
               placeholder="مثلاً: RMA">

        <label>الدولة</label>
        <input type="text" name="country"
               value="{{ old('country') }}"
               placeholder="مثلاً: Spain">

        <label>رابط شعار الفريق</label>
        <input type="url" name="logo"
               value="{{ old('logo') }}"
               placeholder="https://example.com/logo.png">

        <button type="submit">حفظ الفريق</button>

        <a href="{{ route('admin.teams.index') }}">رجوع</a>
    </form>

</div>

</body>
</html>
