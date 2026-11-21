
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل القناة - FootLive</title>
</head>
<body style="background:#0f172a;color:white;font-family:Arial;padding:30px">

<div style="max-width:750px;margin:30px auto;background:#1e293b;padding:25px;border-radius:12px">

    <h2 style="margin-bottom:25px">تعديل القناة</h2>

    @if($errors->any())
        <div style="background:#991b1b;padding:12px;border-radius:6px;margin-bottom:15px">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form action="{{ route('admin.channels.update', $channel) }}" method="POST">
        @csrf
        @method('PUT')

        <label>اسم القناة</label>
        <input type="text" name="name" value="{{ old('name', $channel->name) }}" required
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">

        <label>رابط شعار القناة</label>
        <input type="text" name="logo" value="{{ old('logo', $channel->logo) }}"
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">

        <label>رابط البث</label>
        <textarea name="stream_url" rows="3"
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">{{ old('stream_url', $channel->stream_url) }}</textarea>

        <label>نوع البث</label>
        <select name="stream_type" required
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">
            <option value="hls" @selected(old('stream_type', $channel->stream_type) == 'hls')>HLS</option>
            <option value="iframe" @selected(old('stream_type', $channel->stream_type) == 'iframe')>iframe</option>
            <option value="dash" @selected(old('stream_type', $channel->stream_type) == 'dash')>DASH</option>
        </select>

        <label>لغة القناة</label>
        <input type="text" name="language" value="{{ old('language', $channel->language) }}"
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">

        <label>حالة القناة</label>
        <select name="is_active" required
            style="width:100%;padding:12px;margin:10px 0 20px;box-sizing:border-box">
            <option value="1" @selected(old('is_active', (string) (int) $channel->is_active) == '1')>نشطة</option>
            <option value="0" @selected(old('is_active', (string) (int) $channel->is_active) == '0')>غير نشطة</option>
        </select>

        <button type="submit"
            style="background:#16a34a;color:white;padding:12px 25px;border:0;border-radius:6px;cursor:pointer">
            حفظ التعديلات
        </button>

        <a href="{{ route('admin.channels.index') }}" style="color:white;margin-right:15px">
            إلغاء
        </a>
    </form>

</div>
</body>
</html>
