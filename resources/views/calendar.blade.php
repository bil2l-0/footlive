@extends('layouts.app')

@section('title', 'تقويم المباريات | FootLive')

@section('content')
<style>
.cal-wrap{max-width:920px;margin:0 auto}.cal-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.cal-date{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.cal-date input,.cal-date button,.cal-nav a{background:var(--card);border:1px solid var(--border);color:var(--text);border-radius:10px;padding:9px 13px;font:700 14px Cairo,Arial;cursor:pointer}
.cal-nav{display:flex;gap:8px}.cal-nav a{color:var(--green)}
.cal-list{display:grid;gap:10px}.cal-match{display:grid;grid-template-columns:74px 1fr auto;align-items:center;gap:12px;padding:13px;background:var(--card);border:1px solid var(--border);border-radius:14px}
.cal-time{text-align:center;color:var(--green);font-weight:900;direction:ltr}.cal-teams{display:grid;gap:8px}.cal-team{display:flex;align-items:center;gap:9px;font-weight:700}.cal-team img{width:25px;height:25px;object-fit:contain}.cal-score{font-weight:900;direction:ltr}.cal-state{font-size:12px;color:var(--muted);white-space:nowrap}.cal-state.live{color:var(--green)}
@media(max-width:520px){.cal-match{grid-template-columns:48px 1fr auto;gap:8px;padding:10px}.cal-team{font-size:13px}.cal-team img{width:22px;height:22px}.cal-state{font-size:10px}}
</style>
<div class="cal-wrap">
  <h1 class="sec-title">تقويم المباريات</h1>
  <div class="cal-head">
    <form class="cal-date" method="get" action="{{ route('calendar') }}">
      <input type="date" name="date" value="{{ $date->toDateString() }}" aria-label="اختر تاريخ المباريات">
      <button type="submit">عرض</button>
    </form>
    <div class="cal-nav">
      <a href="{{ route('calendar', ['date' => $date->copy()->subDay()->toDateString()]) }}">اليوم السابق</a>
      <a href="{{ route('calendar', ['date' => $date->copy()->addDay()->toDateString()]) }}">اليوم التالي</a>
      <a href="{{ route('calendar') }}">اليوم</a>
    </div>
  </div>
  <h2 style="font-size:17px;margin:0 0 14px;color:var(--muted)">{{ $date->isToday() ? 'مباريات اليوم' : $date->format('Y-m-d') }}</h2>
  @forelse($matches as $match)
    <div class="cal-list" style="margin-bottom:10px">
      <a class="cal-match" href="{{ route('match.show', $match) }}">
        <div class="cal-time">{{ $match->starts_at?->format('H:i') ?? '--:--' }}</div>
        <div class="cal-teams">
          <div class="cal-team">@if($match->homeTeam?->logo)<img src="{{ $match->homeTeam->logo }}" alt="">@endif<span>{{ $match->homeTeam?->name ?? 'Home' }}</span><span class="cal-score">{{ $match->home_score ?? '-' }}</span></div>
          <div class="cal-team">@if($match->awayTeam?->logo)<img src="{{ $match->awayTeam->logo }}" alt="">@endif<span>{{ $match->awayTeam?->name ?? 'Away' }}</span><span class="cal-score">{{ $match->away_score ?? '-' }}</span></div>
        </div>
        <div class="cal-state {{ $match->status === 'live' ? 'live' : '' }}">{{ $match->is_finished ? 'منتهية' : $match->display_status }}</div>
      </a>
    </div>
  @empty
    <div class="empty">لا توجد مباريات مسجلة في هذا التاريخ.</div>
  @endforelse
</div>
@endsection
