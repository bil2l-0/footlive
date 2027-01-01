<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FootLive AI Doctor</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;padding:22px;background:#081321;color:#eef5ff;font-family:Arial,sans-serif}
        .wrap{max-width:1100px;margin:auto}
        .top{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:20px}
        h1{font-size:25px;margin:0}.muted{color:#9aacc2}
        a,button{border:0;border-radius:9px;padding:11px 15px;text-decoration:none;font-weight:700;cursor:pointer}
        .back{background:#26384f;color:#fff}.run{background:#00d978;color:#062319}
        .panel{background:#122238;border:1px solid #263b55;border-radius:14px;padding:18px;margin-bottom:16px}
        .notice{padding:12px 14px;border-radius:9px;margin-bottom:14px;background:#173d2d;color:#c9ffe1}
        .notice.error{background:#54252a;color:#ffe0e3}
        .grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
        .stat{background:#0b192a;border:1px solid #263b55;border-radius:11px;padding:14px}
        .stat strong{display:block;font-size:26px;margin-bottom:5px}
        .stat span{font-size:13px;color:#9aacc2}
        .status{display:inline-block;border-radius:20px;padding:5px 10px;font-size:12px;font-weight:700}
        .passed{background:#124a35;color:#a7f3d0}.warning{background:#604512;color:#fde68a}
        .failed{background:#632b31;color:#fecaca}.healthy{color:#a7f3d0}.issues_found{color:#fecaca}
        .check{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;padding:13px 0;border-bottom:1px solid #263b55}
        .check:last-child{border-bottom:0}.check p{margin:6px 0 0;color:#a9b9cc;line-height:1.6;font-size:13px}
        .finding{border:1px solid #344b66;border-radius:10px;padding:13px;margin-top:10px}
        .finding h3{font-size:15px;margin:0 0 7px}.finding p{font-size:13px;line-height:1.6;color:#b8c6d7;margin:6px 0}
        table{width:100%;border-collapse:collapse}td,th{text-align:right;padding:11px;border-bottom:1px solid #263b55;font-size:13px}
        th{color:#a9b9cc}
        .empty{color:#9aacc2;text-align:center;padding:20px}
        @media(max-width:650px){body{padding:13px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.top{align-items:stretch}.top a,.top button{width:100%;text-align:center}.check{gap:8px}.check>div:first-child{min-width:0}}
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div>
            <h1>🩺 FootLive AI Doctor</h1>
            <p class="muted">فحص تشخيصي آمن للمشروع — لا يغيّر ملفات الكود.</p>
        </div>
        <div style="display:flex;gap:9px;flex-wrap:wrap">
            <a class="back" href="{{ route('admin.matches.index') }}">العودة لإدارة المباريات</a>
            <form method="POST" action="{{ route('admin.ai-doctor.scan') }}">
                @csrf
                <button class="run" type="submit" @disabled(!config('ai-doctor.enabled'))>بدء الفحص الآن</button>
            </form>
        </div>
    </div>

    @if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="notice error">{{ session('error') }}</div>@endif

    <section class="panel">
        <h2 style="font-size:17px;margin-top:0">حالة النظام</h2>
        <p class="muted" style="line-height:1.7;margin-bottom:0">
            وضع Hybrid مفعّل كسياسة تصميم. الإصدار الأول للقراءة والتشخيص فقط؛ لا توجد تعديلات تلقائية على الملفات أو قاعدة البيانات.
            تحليل AI: <strong>{{ $aiEnabled ? 'مفعّل' : 'غير مُعدّ' }}</strong>.
        </p>
    </section>

    @if($report)
        <section class="panel">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">
                <h2 style="font-size:17px;margin:0">آخر تقرير</h2>
                <span class="status {{ $report['status'] === 'healthy' ? 'passed' : ($report['status'] === 'issues_found' ? 'failed' : 'warning') }}">
                    {{ $report['status'] === 'healthy' ? 'سليم' : ($report['status'] === 'issues_found' ? 'تم العثور على أخطاء' : 'تحذيرات') }}
                </span>
            </div>
            <p class="muted" style="font-size:12px;margin-bottom:14px">وقت الفحص: {{ $report['completed_at'] ?? '—' }}</p>
            <div class="grid">
                <div class="stat"><strong>{{ data_get($report, 'summary.total', 0) }}</strong><span>إجمالي الفحوصات</span></div>
                <div class="stat"><strong style="color:#6ee7b7">{{ data_get($report, 'summary.passed', 0) }}</strong><span>ناجحة</span></div>
                <div class="stat"><strong style="color:#fcd34d">{{ data_get($report, 'summary.warnings', 0) }}</strong><span>تحذيرات</span></div>
                <div class="stat"><strong style="color:#fca5a5">{{ data_get($report, 'summary.failed', 0) }}</strong><span>أخطاء</span></div>
            </div>
        </section>

        <section class="panel">
            <h2 style="font-size:17px;margin-top:0">نتائج الفحص</h2>
            @foreach(($report['checks'] ?? []) as $check)
                <div class="check">
                    <div>
                        <strong>{{ $check['name'] ?? 'Check' }}</strong>
                        <p>{{ $check['message'] ?? '' }}</p>
                        @if(!empty($check['invalid_files']))
                            <p>ملفات تحتاج مراجعة: {{ implode('، ', $check['invalid_files']) }}</p>
                        @endif
                    </div>
                    <span class="status {{ $check['status'] ?? 'warning' }}">
                        {{ ($check['status'] ?? '') === 'passed' ? 'ناجح' : ((($check['status'] ?? '') === 'failed') ? 'خطأ' : 'تحذير') }}
                    </span>
                </div>
            @endforeach
        </section>

        <section class="panel">
            <h2 style="font-size:17px;margin-top:0">تحليل الذكاء الاصطناعي</h2>
            <p class="muted" style="line-height:1.7">{{ data_get($report, 'ai.summary', 'لم يتم التحليل.') }}</p>
            @forelse(data_get($report, 'ai.findings', []) as $finding)
                <article class="finding">
                    <h3>{{ $finding['title'] ?? 'ملاحظة' }}</h3>
                    <span class="status {{ ($finding['severity'] ?? '') === 'high' ? 'failed' : ((($finding['severity'] ?? '') === 'medium') ? 'warning' : 'passed') }}">{{ $finding['severity'] ?? 'medium' }}</span>
                    <p>{{ $finding['explanation'] ?? '' }}</p>
                    <p><strong>الإجراء المقترح:</strong> {{ $finding['recommended_action'] ?? '' }}</p>
                </article>
            @empty
                <p class="empty">لا توجد ملاحظات من AI أو أن مزود الذكاء الاصطناعي غير مُعدّ.</p>
            @endforelse
        </section>
    @else
        <section class="panel empty">لم يتم تشغيل أي فحص بعد. اضغط على «بدء الفحص الآن» لإنشاء أول تقرير.</section>
    @endif


    <section class="panel">
        <h2 style="font-size:17px;margin-top:0">مقترحات الإصلاح الذكي</h2>
        <p class="muted" style="line-height:1.7">Ollama يحلل أخطاء PHP النحوية فقط في هذه النسخة. يتم اختبار الملف المقترح بـ PHP lint، ثم يُرسل الإصلاح إلى GitHub كـ Pull Request. لا يتم تعديل نسخة الموقع مباشرة.</p>
        @if(!$githubReady)
            <div class="notice error">GitHub Token غير مضبوط. أضف AI_DOCTOR_GITHUB_TOKEN في إعدادات السيرفر لتفعيل إرسال الإصلاحات.</div>
        @endif
        @forelse($proposals as $proposal)
            <article class="finding">
                <h3>{{ $proposal['file_path'] ?? 'ملف غير معروف' }}</h3>
                <span class="status {{ ($proposal['risk'] ?? '') === 'low' ? 'passed' : ((($proposal['risk'] ?? '') === 'medium') ? 'warning' : 'failed') }}">المخاطر: {{ $proposal['risk'] ?? 'high' }}</span>
                <span class="status {{ ($proposal['status'] ?? '') === 'pending' ? 'warning' : 'passed' }}">{{ ($proposal['status'] ?? '') === 'pending' ? 'بانتظار القرار' : ($proposal['status'] ?? '') }}</span>
                <p>{{ $proposal['explanation'] ?? '' }}</p>
                <p>PHP lint: {{ data_get($proposal, 'validation.php_lint', 'غير معروف') }} | الاختبارات الكاملة: {{ data_get($proposal, 'validation.full_test_suite', 'لم تُشغّل') }}</p>
                @if(!empty($proposal['pull_request_url']))
                    <p><a href="{{ $proposal['pull_request_url'] }}" target="_blank" rel="noopener noreferrer" style="color:#6ee7b7">فتح Pull Request على GitHub</a></p>
                @elseif(($proposal['status'] ?? '') === 'pending')
                    <details style="margin-top:10px"><summary style="cursor:pointer;color:#a9b9cc">عرض الكود المقترح</summary>
                        <pre style="white-space:pre-wrap;overflow:auto;max-height:360px;direction:ltr;text-align:left;background:#071321;padding:12px;border-radius:8px;font-size:11px">{{ $proposal['proposed_content'] ?? '' }}</pre>
                    </details>
                    <div style="display:flex;gap:9px;flex-wrap:wrap;margin-top:12px">
                        <form method="POST" action="{{ route('admin.ai-doctor.proposals.approve', $proposal['id']) }}">@csrf
                            <button class="run" type="submit" @disabled(!$githubReady)>موافقة وإرسال إلى GitHub</button>
                        </form>
                        <form method="POST" action="{{ route('admin.ai-doctor.proposals.reject', $proposal['id']) }}">@csrf
                            <button class="back" type="submit">رفض المقترح</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <p class="empty">لا توجد مقترحات بعد. يتم إنشاؤها عند اكتشاف أخطاء PHP النحوية.</p>
        @endforelse
    </section>

    <section class="panel">
        <h2 style="font-size:17px;margin-top:0">سجل الفحوصات السابقة</h2>
        @if(count($history))
            <table>
                <thead><tr><th>التاريخ</th><th>الحالة</th><th>أخطاء</th><th>تحذيرات</th></tr></thead>
                <tbody>
                @foreach($history as $item)
                    <tr>
                        <td>{{ $item['completed_at'] ?? '—' }}</td>
                        <td>{{ $item['status'] ?? '—' }}</td>
                        <td>{{ data_get($item, 'summary.failed', 0) }}</td>
                        <td>{{ data_get($item, 'summary.warnings', 0) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">لا يوجد سجل سابق.</p>
        @endif
    </section>
</div>
</body>
</html>
