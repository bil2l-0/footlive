@extends('layouts.app')
@section('title', $match->homeTeam->name . ' ضد ' . $match->awayTeam->name . ' | FootLive')

@php
    $h = $match->homeTeam; $a = $match->awayTeam; $c = $match->competition;
    $others = \App\Models\MatchGame::with(['homeTeam', 'awayTeam', 'competition'])
        ->where('competition_id', $match->competition_id)
        ->where('id', '!=', $match->id)
        ->whereDate('starts_at', $match->starts_at)
        ->orderBy('starts_at')->get();
@endphp

@push('head')
<style>
.crumb{display:flex;align-items:center;gap:10px;color:var(--muted);font-size:15px;margin-bottom:16px}.crumb a:hover{color:var(--green)}
.banner{text-align:center;padding:22px 16px;border:1px solid var(--border);border-radius:20px;background:radial-gradient(circle at 50% 0,rgba(0,230,118,.12),transparent 60%),var(--card);margin-bottom:22px}
.banner .cn{font-weight:700;font-size:18px}.banner .cn small{display:block;color:var(--muted);font-weight:500}
.bt{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:10px;margin:18px 0}
.bt .tm{display:flex;flex-direction:column;align-items:center;gap:10px;font-size:clamp(17px,3vw,24px);font-weight:900}
.bt .tm img,.bt .tm .ph{width:clamp(70px,14vw,120px);height:clamp(70px,14vw,120px);font-size:40px}
.vs{font-size:clamp(34px,7vw,56px);font-weight:900;font-style:italic;color:var(--green);text-shadow:0 0 22px rgba(0,230,118,.6)}
.vs small{display:block;font-size:14px;font-style:normal;text-shadow:none}
.meta{display:inline-flex;gap:16px;flex-wrap:wrap;justify-content:center;padding:8px 22px;border:1px solid var(--border);border-radius:30px;color:var(--muted)}
.player{aspect-ratio:16/9;display:grid;place-items:center;text-align:center;border:1px solid var(--green);border-radius:20px;overflow:hidden;background:radial-gradient(circle at 50% 0,rgba(0,230,118,.14),transparent 60%),#050c18;color:#fff;margin-bottom:24px}
.player video{width:100%;height:100%;object-fit:contain;background:#000}
.play-ic{width:84px;height:84px;margin:0 auto 18px;display:grid;place-items:center;border:3px solid var(--green);border-radius:50%;color:var(--green);font-size:34px}
.player h2{font-size:clamp(18px,3vw,28px);margin-bottom:6px}.player p{color:#94a3b8}
.note{color:var(--muted);font-size:13px;margin:-14px 0 20px}
.oth{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:10px;padding:12px 18px;margin-bottom:10px;border:1px solid var(--border);border-radius:14px;background:var(--card)}
.oth:hover{border-color:var(--green)}.oth .t{font-size:17px}.oth .t img{width:40px;height:40px}
.oth .mid{font-size:18px;padding:4px 14px;min-width:90px}.oth .mid small{display:block;font-size:12px;color:var(--muted);font-weight:500}
@media(max-width:650px){.player{aspect-ratio:4/3}.oth .t{font-size:13px}}
</style>
@endpush

@section('content')
    <nav class="crumb">
        <a href="{{ url('/') }}">🏠</a> ›
        <a href="{{ route('competition.show', $match->competition_id) }}">{{ $c->name ?? 'البطولة' }}</a> ›
        <span>{{ $h->name }} ضد {{ $a->name }}</span>
    </nav>

    <section class="banner">
        <div class="cn">{{ $c->name ?? 'مباراة كرة القدم' }}</div>
        <div class="bt">
            <div class="tm">
                @if($h->logo)<img src="{{ $h->logo }}" alt="{{ $h->name }}">@else<span class="ph">{{ mb_substr($h->name, 0, 1) }}</span>@endif
                <span>{{ $h->name }}</span>
            </div>
            <div class="vs">
                @if($match->home_score !== null && $match->away_score !== null && $match->status !== 'scheduled')
                    {{ $match->home_score }} - {{ $match->away_score }}
                    <small>{{ $match->status === 'live' ? '● مباشر الآن' : 'انتهت المباراة' }}</small>
                @else
                    VS
                @endif
            </div>
            <div class="tm">
                @if($a->logo)<img src="{{ $a->logo }}" alt="{{ $a->name }}">@else<span class="ph">{{ mb_substr($a->name, 0, 1) }}</span>@endif
                <span>{{ $a->name }}</span>
            </div>
        </div>
        <div class="meta">
            <span>📅 {{ $match->starts_at->locale('ar')->translatedFormat('l، j F Y') }}</span>
            <span>🕘 {{ $match->starts_at->format('H:i') }} توقيت المغرب</span>
        </div>
    </section>

    <div class="player">
        @if($match->stream_url)
            <video id="match-video" controls playsinline preload="metadata"></video>
        @else
            <div>
                <div class="play-ic">▶</div>
                <h2>البث غير متوفر حالياً</h2>
                <p>سيتم توفير رابط البث عند توفره</p>
            </div>
        @endif
    </div>
    @if($match->stream_url)<p id="stream-status" class="note"></p>@endif

    @if($others->count())
        <h2 class="sec-title">مباريات أخرى في نفس البطولة</h2>
        @foreach($others as $o)
            <a href="{{ route('match.show', $o->id) }}" class="oth">
                <div class="t" style="justify-content:flex-end">
                    <span>{{ $o->homeTeam->name }}</span>
                    @if($o->homeTeam->logo)<img src="{{ $o->homeTeam->logo }}" alt="">@endif
                </div>
                <div class="mid">{{ $o->starts_at->format('H:i') }}<small>{{ $o->starts_at->isToday() ? 'اليوم' : $o->starts_at->format('m/d') }}</small></div>
                <div class="t" style="justify-content:flex-start">
                    @if($o->awayTeam->logo)<img src="{{ $o->awayTeam->logo }}" alt="">@endif
                    <span>{{ $o->awayTeam->name }}</span>
                </div>
            </a>
        @endforeach
    @endif
@endsection

@if($match->stream_url)
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
<script>
(function () {
    const video = document.getElementById('match-video');
    const statusText = document.getElementById('stream-status');
    const streamUrl = @json(trim($match->stream_url));
    if (!video || !streamUrl) return;
    const isHls = /\.m3u8($|\?)/i.test(streamUrl);
    if (isHls && window.Hls && window.Hls.isSupported()) {
        const hls = new window.Hls({ enableWorker: true, lowLatencyMode: true });
        hls.loadSource(streamUrl);
        hls.attachMedia(video);
        hls.on(window.Hls.Events.ERROR, function (e, data) {
            if (data.fatal && statusText) statusText.textContent = 'تعذر تشغيل بث HLS من هذا الرابط.';
        });
    } else {
        video.src = streamUrl;
        video.addEventListener('error', function () {
            if (statusText) statusText.textContent = 'تعذر تشغيل الفيديو، تأكد من أن الرابط مباشر ويدعمه المتصفح.';
        });
    }
})();
</script>
@endpush
@endif