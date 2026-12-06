@php
    $h = $match->homeTeam; $a = $match->awayTeam; $c = $match->competition;
    $cLocal = $c ? 'images/competitions/' . \Illuminate\Support\Str::slug($c->name) . '.png' : null;
    $cLogo = $c ? ($c->logo ?: (file_exists(public_path($cLocal)) ? asset($cLocal) : null)) : null;
    $hasScore = $match->home_score !== null && $match->away_score !== null;
@endphp
<a href="{{ route('match.show', $match->id) }}" class="mc">
    <div class="mc-head">
        <div class="mc-comp">
            @if($cLogo)<img src="{{ $cLogo }}" alt="{{ $c->name }}">@endif
            <span>{{ $c->name ?? '' }}</span>
        </div>
        @if($match->status === 'live')
            <span class="badge live">مباشر</span>
        @elseif($match->status === 'finished')
            <span class="badge">انتهت</span>
        @else
            <span class="badge">🕘 لم تبدأ بعد</span>
        @endif
    </div>
    <div class="mc-body">
        <div class="t" style="justify-content:flex-end">
            <span>{{ $h->name }}</span>
            @if($h->logo)<img src="{{ $h->logo }}" alt="{{ $h->name }}">@else<span class="ph">{{ mb_substr($h->name, 0, 1) }}</span>@endif
        </div>
        <div class="mid">
            @if($hasScore && $match->status !== 'scheduled')
                {{ $match->home_score }} - {{ $match->away_score }}
                <b>{{ $match->starts_at->format('H:i') }}</b>
            @else
                {{ $match->starts_at->format('H:i') }}
                <b>VS</b>
            @endif
        </div>
        <div class="t" style="justify-content:flex-start">
            @if($a->logo)<img src="{{ $a->logo }}" alt="{{ $a->name }}">@else<span class="ph">{{ mb_substr($a->name, 0, 1) }}</span>@endif
            <span>{{ $a->name }}</span>
        </div>
        <span class="chev">‹</span>
    </div>
</a>