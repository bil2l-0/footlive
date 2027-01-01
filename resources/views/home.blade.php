
@extends('layouts.app')
@section('title', 'FootLive | مباريات اليوم')

@php
    $day = $day ?? request('day', 'today');

    $titles = [
        'yesterday' => 'مباريات الأمس',
        'today' => 'مباريات اليوم',
        'tomorrow' => 'مباريات غداً'
    ];

    // Match groups: live first, stream-ready second, scheduled third, finished last.
    // A saved stream URL alone must not promote a match until 15 minutes before kickoff.
    $now = now();
    $matches = collect($matches)->sort(function ($a, $b) use ($now) {
        $priority = static function ($match) use ($now): int {
            if ($match->status === 'finished') {
                return 3;
            }

            $hasStream = !empty($match->stream_url);
            $kickoff = $match->starts_at;
            $kickoffReached = $kickoff && $kickoff->lte($now);

            if ($match->status === 'live' || ($hasStream && $kickoffReached)) {
                return 0;
            }

            if (
                $hasStream
                && $kickoff
                && !$kickoffReached
                && $kickoff->lte($now->copy()->addMinutes(15))
            ) {
                return 1;
            }

            return 2;
        };

        $aPriority = $priority($a);
        $bPriority = $priority($b);

        if ($aPriority !== $bPriority) {
            return $aPriority <=> $bPriority;
        }

        // Within each status group, earlier kickoff times appear first.
        $aTime = $a->starts_at ? $a->starts_at->getTimestamp() : PHP_INT_MAX;
        $bTime = $b->starts_at ? $b->starts_at->getTimestamp() : PHP_INT_MAX;

        return $aTime <=> $bTime;
    })->values();
@endphp

@section('hero')
    <h1>{{ $titles[$day] ?? $titles['today'] }}</h1>
    <p>تابع كل مباريات كرة القدم مباشرة</p>

    <nav class="tabs">
        @foreach($titles as $key => $label)
            <a href="{{ url('/') }}?day={{ $key }}"
               class="{{ $day === $key ? 'on' : '' }}">
                <span class="ic">📅</span> {{ $label }}
            </a>
        @endforeach
    </nav>
@endsection

@section('content')
    <div id="matches-list">
        @forelse($matches as $match)
            @include('partials.match-card', ['match' => $match])
        @empty
            <div class="empty">
                <h3>لا توجد مباريات في هذا اليوم</h3>
                <p>لم تتم إضافة أي مباريات بعد. عد لاحقاً.</p>
            </div>
        @endforelse
    </div>
@endsection
