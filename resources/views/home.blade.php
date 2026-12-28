
@extends('layouts.app')
@section('title', 'FootLive | مباريات اليوم')

@php
    $day = $day ?? request('day', 'today');

    $titles = [
        'yesterday' => 'مباريات الأمس',
        'today' => 'مباريات اليوم',
        'tomorrow' => 'مباريات غداً'
    ];

    // ترتيب المباريات: مباشرة، مبرمجة، منتهية.
    $statusPriority = [
        'live' => 0,
        'scheduled' => 1,
        'finished' => 2,
    ];

    $matches = collect($matches)->sort(function ($a, $b) use ($statusPriority) {
        $aPriority = $statusPriority[$a->status] ?? 3;
        $bPriority = $statusPriority[$b->status] ?? 3;

        if ($aPriority !== $bPriority) {
            return $aPriority <=> $bPriority;
        }

        $aTime = $a->starts_at ? strtotime($a->starts_at) : 0;
        $bTime = $b->starts_at ? strtotime($b->starts_at) : 0;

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
