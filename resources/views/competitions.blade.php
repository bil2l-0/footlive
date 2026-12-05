@extends('layouts.app')
@section('title', 'FootLive | البطولات')

@push('head')
<style>
.cl{display:grid;grid-template-columns:150px 1fr 50px;direction:ltr;align-items:center;min-height:120px;margin-bottom:14px;padding:12px 22px;background:linear-gradient(110deg,transparent 60%,rgba(0,230,118,.07)),var(--card);border:1px solid var(--border);border-radius:18px;transition:.2s}
.cl:hover{border-color:var(--green);box-shadow:0 0 22px rgba(0,230,118,.15)}
.cl-logo{display:grid;place-items:center;height:90px}.cl-logo img{max-width:120px;max-height:85px;object-fit:contain}
.cl-info{direction:rtl;text-align:center}.cl-info h2{font-size:clamp(20px,3vw,30px);font-weight:900;margin-bottom:8px}
.cl-count{display:inline-block;padding:3px 18px;border:1px solid var(--green);border-radius:20px;background:rgba(0,230,118,.1);color:var(--green);font-weight:700}
.cl-arrow{font-size:40px;text-align:center}
@media(max-width:650px){.cl{grid-template-columns:80px 1fr 24px;padding:10px;min-height:100px}.cl-logo img{max-width:70px}.cl-arrow{font-size:28px}}
</style>
@endpush

@section('hero')
    <h1 class="g">البطولات</h1>
    <p>اختر البطولة لعرض مبارياتها</p>
@endsection

@section('content')
    @forelse($competitions as $competition)
        <a href="{{ route('competition.show', $competition->id) }}" class="cl">
            <div class="cl-logo">
                @if($competition->logo)
                    <img src="{{ $competition->logo }}" alt="{{ $competition->name }}"
                         onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
                    <span style="display:none;font-size:50px">🏆</span>
                @else
                    <span style="font-size:50px">🏆</span>
                @endif
            </div>
            <div class="cl-info">
                <h2>{{ $competition->name }}</h2>
                <span class="cl-count">{{ $competition->matches_count }} مباريات</span>
            </div>
            <div class="cl-arrow">›</div>
        </a>
    @empty
        <div class="empty">
            <h3>لا توجد بطولات حالياً</h3>
            <p>ستظهر البطولات هنا عندما تتم إضافتها.</p>
        </div>
    @endforelse
@endsection