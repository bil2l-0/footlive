@extends('layouts.app')
@section('title', $competition->name . ' - FootLive')

@section('hero_img', 'hero-competitions.jpg')

@section('hero')
    <h1 class="g">{{ $competition->name }}</h1>
    <p>مباريات اليوم في هذه البطولة</p>
@endsection

@section('content')
    <h2 class="sec-title">مباريات {{ $competition->name }}</h2>

    @forelse($matches as $match)
        @include('partials.match-card', ['match' => $match])
    @empty
        <div class="empty">لا توجد مباريات لهذا الدوري اليوم.</div>
    @endforelse

    <a href="{{ route('competitions.index') }}" style="color:var(--green);font-weight:700">← العودة إلى البطولات</a>
@endsection