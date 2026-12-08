
@extends('layouts.app')
@section('title', 'FootLive | مباريات اليوم')

@php
    $day = $day ?? request('day', 'today');
    $titles = ['yesterday' => 'مباريات الأمس', 'today' => 'مباريات اليوم', 'tomorrow' => 'مباريات غداً'];
@endphp

@section('hero')
    <h1>{{ $titles[$day] ?? $titles['today'] }}</h1>
    <p>تابع كل مباريات كرة القدم مباشرة</p>
    <nav class="tabs">
        @foreach($titles as $key => $label)
            <a href="{{ url('/') }}?day={{ $key }}" class="{{ $day === $key ? 'on' : '' }}"><span class="ic">📅</span> {{ $label }}</a>
        @endforeach
    </nav>
@endsection

@section('content')
    @forelse($matches as $match)
        @include('partials.match-card', ['match' => $match])
    @empty
        <div class="empty">
            <h3>لا توجد مباريات في هذا اليوم</h3>
            <p>لم تتم إضافة أي مباريات بعد. عد لاحقاً.</p>
        </div>
    @endforelse
@endsection
