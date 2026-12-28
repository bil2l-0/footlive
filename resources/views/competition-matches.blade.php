@extends('layouts.app')
@section('title', 'FootLive | ' . $competition->name)
@section('hero_img', 'hero-competitions.jpg')

@section('hero')
    <h1 class="g">{{ $competition->name }}</h1>
    <p>مباريات البطولة</p>
@endsection

@section('content')
    @forelse($matches as $match)
@php
    $h = $match->homeTeam;
    $a = $match->awayTeam;
    $c = $match->competition;

    $cLocal = $c
        ? 'images/competitions/' . \Illuminate\Support\Str::slug($c->name) . '.png'
        : null;

    $cLogo = $c
        ? ($c->emblem ?: (file_exists(public_path($cLocal)) ? asset($cLocal) : null))
        : null;

    if ($cLogo && !\Illuminate\Support\Str::startsWith($cLogo, ['http://', 'https://', '//', 'data:'])) {
        $cLogo = asset(ltrim($cLogo, '/'));
    }

    $isLive = $match->status === 'live';
    $isFinished = $match->status === 'finished';
    $isLiveOrFinished = $isLive || $isFinished;

    // ألوان مربع النتيجة والتوقيت حسب حالة المباراة.
    if ($isLive) {
        $midStyle = 'background:#052e24;color:#4ade80;border:1px solid #22c55e;box-shadow:0 0 12px rgba(34,197,94,.20);';
    } elseif ($isFinished) {
        $midStyle = 'background:#172033;color:#cbd5e1;border:1px solid #64748b;box-shadow:none;';
    } else {
        $midStyle = 'background:#10243b;color:#93c5fd;border:1px solid #3b82f6;box-shadow:0 0 12px rgba(59,130,246,.15);';
    }
@endphp

<a href="{{ route('match.watch', $match->id) }}" class="mc">

    <div class="mc-head">
        <div class="mc-comp">
            @if($cLogo)
                <span style="display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;padding:5px;background:#fff;border-radius:8px;flex-shrink:0;">
                    <img src="{{ $cLogo }}" alt="{{ $c->name }}" style="width:100%;height:100%;object-fit:contain;">
                </span>
            @endif

            <span>{{ $c->name ?? '' }}</span>
        </div>

        @if($isLive)
            <span class="badge live">مباشر</span>
        @elseif($isFinished)
            <span class="badge">انتهت</span>
        @else
            <span class="badge">🕘 لم تبدأ بعد</span>
        @endif
    </div>

    <div class="mc-body" style="direction:ltr;display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr) auto;align-items:center;">

        {{-- الفريق المستضيف --}}
        <div class="t h" style="direction:rtl;">
            <span>{{ $h->name }}</span>

            @if($h->logo)
                <img src="{{ $h->logo }}" alt="{{ $h->name }}">
            @else
                <span class="ph">{{ mb_substr($h->name, 0, 1) }}</span>
            @endif
        </div>

        {{-- النتيجة أو التوقيت --}}
        <div class="mid" style="direction:ltr;text-align:center;{{ $midStyle }}">
            @if($isLiveOrFinished)
                {{ $match->home_score ?? ($isLive ? 0 : '—') }} - {{ $match->away_score ?? ($isLive ? 0 : '—') }}
            @else
                {{ $match->starts_at ? $match->starts_at->format('H:i') : '--:--' }}
                <b>VS</b>
            @endif
        </div>

        {{-- الفريق الضيف --}}
        <div class="t a" style="direction:rtl;">
            @if($a->logo)
                <img src="{{ $a->logo }}" alt="{{ $a->name }}">
            @else
                <span class="ph">{{ mb_substr($a->name, 0, 1) }}</span>
            @endif

            <span>{{ $a->name }}</span>
        </div>

        <span class="chev">‹</span>
    </div>
</a>
    @empty
        <div class="empty">
            <h3>لا توجد مباريات لهذه البطولة اليوم</h3>
            <p>عد لاحقاً للاطلاع على المباريات القادمة.</p>
        </div>
    @endforelse
@endsection
