
@php
    $h = $match->homeTeam;
    $a = $match->awayTeam;
    $c = $match->competition;

    $cLocal = $c ? 'images/competitions/' . \Illuminate\Support\Str::slug($c->name) . '.png' : null;
    $cLogo = $c ? ($c->logo ?: (file_exists(public_path($cLocal)) ? asset($cLocal) : null)) : null;

    if ($cLogo && !\Illuminate\Support\Str::startsWith($cLogo, ['http://', 'https://', '//', 'data:'])) {
        $cLogo = asset(ltrim($cLogo, '/'));
    }

    // KoraFor full-time is authoritative even if the scheduled bot missed this fixture.
    $koraGame = data_get($match->korafor_data, 'game', []);
    $koraStatusId = (int) data_get($koraGame, 'statusId', 0);
    $koraStatusText = mb_strtolower((string) data_get($koraGame, 'statusText', ''));
    $koraShortStatus = mb_strtolower((string) data_get($koraGame, 'shortStatusText', ''));
    $koraFinished = $koraStatusId === 3
        || str_contains($koraStatusText, 'انتهت')
        || str_contains($koraStatusText, 'نهاية المباراة')
        || str_contains($koraStatusText, 'finished')
        || str_contains($koraStatusText, 'full time')
        || in_array($koraShortStatus, ['ft', 'finished', 'ended', 'انتهت'], true);
    $hasStream = !empty($match->stream_url);
    $isFinished = $match->status === 'finished' || $koraFinished;
    $kickoffReached = $match->starts_at && $match->starts_at->lte(now());
    $isLive = !$isFinished && $hasStream && $kickoffReached;
    $isReady = $hasStream && !$kickoffReached && !$isFinished;
    $isLiveOrFinished = $isLive || $isFinished;

    $goalScorers = $match->goal_scorers ?? ['home' => [], 'away' => []];
    $renderGoalBalls = static fn ($count) => str_repeat('⚽', min(5, max(0, (int) $count)));

    if ($isLive) {
        $midStyle = 'background:#052e24 !important; border:1px solid #22c55e !important; color:#4ade80 !important; box-shadow:0 0 12px rgba(34,197,94,.20) !important;';
        $vsStyle = 'color:#4ade80 !important;';
    } elseif ($isReady) {
        $midStyle = 'background:#33230b !important; border:1px solid #f59e0b !important; color:#fbbf24 !important; box-shadow:0 0 12px rgba(245,158,11,.16) !important;';
        $vsStyle = 'color:#fbbf24 !important;';
    } elseif ($isFinished) {
        $midStyle = 'background:#172033 !important; border:1px solid #64748b !important; color:#cbd5e1 !important; box-shadow:none !important;';
        $vsStyle = 'color:#cbd5e1 !important;';
    } else {
        $midStyle = 'background:#10243b !important; border:1px solid #3b82f6 !important; color:#93c5fd !important; box-shadow:none !important;';
        $vsStyle = 'color:#93c5fd !important;';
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
        @elseif($isReady)
            <span class="badge" style="color:#fbbf24;border-color:#f59e0b;background:rgba(245,158,11,.10)">البث جاهز · تبدأ قريباً</span>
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
            @if(!empty($goalScorers['home']))
                <small class="mc-scorers">@foreach($goalScorers['home'] as $scorer)<span>{{ $scorer['name'] }} <b>{{ $renderGoalBalls($scorer['count']) }}</b></span>@endforeach</small>
            @endif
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
                <b style="{{ $vsStyle }}">VS</b>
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
            @if(!empty($goalScorers['away']))
                <small class="mc-scorers">@foreach($goalScorers['away'] as $scorer)<span>{{ $scorer['name'] }} <b>{{ $renderGoalBalls($scorer['count']) }}</b></span>@endforeach</small>
            @endif
        </div>

        <span class="chev">‹</span>
    </div>
</a>


<style>
.mc-scorers { display:flex; flex-direction:column; gap:2px; margin-top:3px; color:#cbd5e1; font-size:clamp(8px,1vw,10px); line-height:1.25; font-weight:600; }
.mc-scorers span { display:block; overflow-wrap:anywhere; }
.mc-scorers b { color:#4ade80; font-size:10px; white-space:nowrap; }
</style>
