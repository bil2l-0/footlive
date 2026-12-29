@extends('layouts.app')

@section('title', 'مراقبة النظام | FootLive')

@section('content')
<style>
.monitor{max-width:1000px;margin:0 auto}.monitor-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:18px}
.monitor-card{background:var(--card);border:1px solid var(--border);border-radius:15px;padding:16px;min-width:0}
.monitor-card small{display:block;color:var(--muted);font-weight:700}.monitor-card strong{display:block;font-size:28px;color:var(--green);margin-top:5px}
.monitor-panel{background:var(--card);border:1px solid var(--border);border-radius:15px;padding:16px;margin-top:12px}
.monitor-row{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--border)}.monitor-row:last-child{border:0}
.monitor-note{color:var(--muted);font-size:12px;margin-top:12px;line-height:1.8}
@media(max-width:620px){.monitor-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.monitor-card{padding:12px}.monitor-card strong{font-size:23px}.monitor-row{font-size:13px}}
</style>
<div class="monitor">
  <h1 class="sec-title">لوحة مراقبة FootLive</h1>
  <div class="monitor-grid">
    <div class="monitor-card"><small>مباريات اليوم</small><strong>{{ $stats['today'] }}</strong></div>
    <div class="monitor-card"><small>مباريات مباشرة</small><strong>{{ $stats['live'] }}</strong></div>
    <div class="monitor-card"><small>مباريات قادمة</small><strong>{{ $stats['scheduled'] }}</strong></div>
    <div class="monitor-card"><small>مباريات منتهية</small><strong>{{ $stats['finished'] }}</strong></div>
    <div class="monitor-card"><small>مباريات لها رابط بث</small><strong>{{ $stats['with_stream'] }}</strong></div>
    <div class="monitor-card"><small>مباريات بدون بث (قادمة/مباشرة)</small><strong>{{ $stats['without_stream'] }}</strong></div>
  </div>
  <div class="monitor-panel">
    <h2 style="font-size:17px;margin-bottom:8px">حالة البيانات</h2>
    <div class="monitor-row"><span>آخر تحديث محفوظ من KoraFor</span><b>{{ $lastDataUpdate ? \Illuminate\Support\Carbon::parse($lastDataUpdate)->format('Y-m-d H:i:s') : 'لا يوجد تحديث مسجل' }}</b></div>
    <div class="monitor-row"><span>مباريات معلقة للمراجعة</span><b>{{ $stats['pending'] }}</b></div>
    <div class="monitor-row"><span>آخر مباراة تم تعديلها</span><b>{{ $lastMatch?->updated_at?->format('Y-m-d H:i:s') ?? '—' }}</b></div>
    @if($lastMatch)
      <div class="monitor-row"><span>المباراة</span><b>{{ $lastMatch->homeTeam?->name }} - {{ $lastMatch->awayTeam?->name }}</b></div>
    @endif
    <p class="monitor-note">هذه اللوحة تعرض مؤشرات قاعدة البيانات وآخر تحديث محفوظ. لا تعتبر فحصاً مباشراً لاتصال API أو حالة تشغيل GitHub Actions؛ ظهور وقت قديم يعني أن البيانات لم تُحدّث مؤخراً، وليس بالضرورة أن الخدمة متوقفة.</p>
  </div>
</div>
@endsection
