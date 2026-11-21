
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول | FootLive</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #0b1120;
            color: white;
            font-family: Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
            background: #172238;
            padding: 35px;
            border-radius: 16px;
            border: 1px solid #26344d;
            box-shadow: 0 15px 40px rgba(0,0,0,0.3);
        }

        .logo {
            text-align: center;
            color: #22c55e;
            font-size: 30px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        h2 {
            text-align: center;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #94a3b8;
            margin-bottom: 30px;
            font-size: 14px;
        }

        label {
            display: block;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 14px;
            margin-bottom: 20px;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 8px;
            color: white;
            outline: none;
        }

        input:focus {
            border-color: #22c55e;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            color: #cbd5e1;
            font-size: 14px;
        }

        .remember input {
            width: auto;
            margin: 0;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #16a34a;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #15803d;
        }

        .error {
            background: #7f1d1d;
            color: #fecaca;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .back {
            display: block;
            text-align: center;
            margin-top: 25px;
            color: #22c55e;
            text-decoration: none;
            font-size: 14px;
        }
    </style>
</head>

<body>

<div class="login-container">

    <div class="logo">FootLive ⚽</div>

    <h2>تسجيل دخول المسؤول</h2>

    <p class="subtitle">
        مرحباً بك في لوحة التحكم
    </p>

    @if($errors->any())
        <div class="error">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form action="{{ route('login.submit') }}" method="POST">
        @csrf

        <label>البريد الإلكتروني</label>
        <input
            type="email"
            name="email"
            value="{{ old('email') }}"
            placeholder="admin@footlive.com"
            required
        >

        <label>كلمة المرور</label>
        <input
            type="password"
            name="password"
            placeholder="أدخل كلمة المرور"
            required
        >

        <label class="remember">
            <input type="checkbox" name="remember" value="1">
            تذكرني
        </label>

        <button type="submit">
            تسجيل الدخول
        </button>
    </form>

    <a href="/" class="back">العودة إلى الموقع</a>

</div>

</body>
</html>
