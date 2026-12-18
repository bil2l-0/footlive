
@extends('layouts.app')
@section('title', 'FootLive | البطولات')
@section('hero_img', 'hero-competitions.jpg')

@push('head')
<style>
.cl{display:grid;grid-template-columns:110px 1fr 36px;direction:ltr;align-items:center;min-height:92px;margin-bottom:12px;padding:10px 20px;background:linear-gradient(110deg,transparent 60%,rgba(0,230,118,.07)),var(--card);border:1px solid var(--border);border-radius:16px;transition:.2s}
.cl:hover{border-color:var(--green);box-shadow:0 0 22px rgba(0,230,118,.15)}
.cl-logo{display:grid;place-items:center;height:68px;position:relative}
.cl-logo-box{display:flex;align-items:center;justify-content:center;width:76px;height:64px;padding:7px;background:#fff;border-radius:10px;flex-shrink:0}
.cl-logo img{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain}
.cl-info{direction:rtl;text-align:center}
.cl-info h2{font-size:clamp(17px,2.4vw,22px);font-weight:900;margin-bottom:6px}
.cl-count{display:inline-block;padding:2px 14px;border:1px solid var(--green);border-radius:20px;background:rgba(0,230,118,.1);color:var(--green);font-weight:700;font-size:14px}
.cl-arrow{font-size:30px;text-align:center}
@media(max-width:650px){
    .cl{grid-template-columns:70px 1fr 20px;padding:8px 10px;min-height:84px}
    .cl-logo-box{width:58px;height:56px;padding:6px}
    .cl-arrow{font-size:24px}
}
</style>
@endpush

@section('hero')
    <h1 class="g">البطولات</h1>
    <p>اختر البطولة لعرض مبارياتها</p>
@endsection

@section('content')
    @forelse($competitions as $competition)
        @php
            $logo = $competition->logo;
            $countryFlag = $competition->country_flag;

            if ($logo && !\Illuminate\Support\Str::startsWith($logo, ['http://', 'https://', '//', 'data:'])) {
                $logo = asset(ltrim($logo, '/'));
            }

            // Local flags are stored as relative public paths (storage/...)
            // and must be converted to absolute application URLs before rendering.
            if ($countryFlag && !\Illuminate\Support\Str::startsWith($countryFlag, ['http://', 'https://', '//', 'data:'])) {
                $countryFlag = asset(ltrim($countryFlag, '/'));
            }
        @endphp

        <a href="{{ route('competition.show', $competition->id) }}" class="cl">
            <div class="cl-logo">
                @if($competition->competition_type === 'domestic')
                    @if($countryFlag)
                        <img src="{{ $countryFlag }}" alt="{{ $competition->country }}" style="width:58px;height:40px;object-fit:cover;border-radius:6px;">
                    @else
                        <span style="font-size:36px">🌍</span>
                    @endif
                @elseif($logo)
                    <span class="cl-logo-box">
                        <img src="{{ $logo }}" alt="{{ $competition->name }}"
                             onerror="this.parentElement.style.display='none';this.parentElement.nextElementSibling.style.display='block'">
                    </span>
                    <span style="display:none;font-size:36px">🏆</span>
                @else
                    <span style="font-size:36px">🏆</span>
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
