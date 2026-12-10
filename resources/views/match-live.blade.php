
@extends('layouts.app')
@section('title', $match->homeTeam->name . ' ضد ' . $match->awayTeam->name . ' | FootLive')

@php
    $h = $match->homeTeam;
    $a = $match->awayTeam;
    $c = $match->competition;

    $logoUrl = static function ($logo) {
        if (!$logo) {
            return null;
        }

        if (\Illuminate\Support\Str::startsWith($logo, [
            'http://',
            'https://',
            '//',
            'data:'
        ])) {
            return $logo;
        }

        return asset(ltrim($logo, '/'));
    };

    $homeLogo = $logoUrl($h->logo);
    $awayLogo = $logoUrl($a->logo);

    $others = \App\Models\MatchGame::with(['homeTeam', 'awayTeam', 'competition'])
        ->where('competition_id', $match->competition_id)
        ->where('id', '!=', $match->id)
        ->whereDate('starts_at', $match->starts_at)
        ->orderBy('starts_at')
        ->get();
@endphp

@push('head')
<style>
.crumb {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--muted);
    font-size: 15px;
    margin-bottom: 16px;
}

.crumb a:hover {
    color: var(--green);
}

.banner {
    text-align: center;
    padding: 22px 16px;
    border: 1px solid var(--border);
    border-radius: 20px;
    background: radial-gradient(circle at 50% 0, rgba(0,230,118,.12), transparent 60%), var(--card);
    margin-bottom: 22px;
}

.banner .cn {
    font-weight: 700;
    font-size: 18px;
}

.banner .cn small {
    display: block;
    color: var(--muted);
    font-weight: 500;
}

.bt {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 10px;
    margin: 18px 0;
}

.bt .tm {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    font-size: clamp(17px, 3vw, 24px);
    font-weight: 900;
}

.bt .tm img,
.bt .tm .ph {
    width: clamp(70px, 14vw, 120px);
    height: clamp(70px, 14vw, 120px);
    font-size: 40px;
    object-fit: contain;
}

.vs {
    font-size: clamp(34px, 7vw, 56px);
    font-weight: 900;
    font-style: italic;
    color: var(--green);
    text-shadow: 0 0 22px rgba(0,230,118,.6);
}

.vs small {
    display: block;
    font-size: 14px;
    font-style: normal;
    text-shadow: none;
}

.meta {
    display: inline-flex;
    gap: 16px;
    flex-wrap: wrap;
    justify-content: center;
    padding: 8px 22px;
    border: 1px solid var(--border);
    border-radius: 30px;
    color: var(--muted);
}

/* PLAYER */
.player {
    position: relative;
    aspect-ratio: 16 / 9;
    display: grid;
    place-items: center;
    text-align: center;
    border: 1px solid var(--green);
    border-radius: 20px;
    overflow: hidden;
    background: #050c18;
    color: #fff;
    margin-bottom: 24px;
}

.player-fit {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    background: #000;
}

.player-stage {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 9;
    background: #000;
    overflow: hidden;
}

.player-stage iframe,
.player-stage video {
    display: block;
    width: 100%;
    height: 100%;
    border: 0;
    background: #000;
}

.player-stage video {
    object-fit: contain;
}

/* FOOTLIVE LOGO */
.player-brand {
    position: absolute;
    top: 14.3%;
    right: 6%;
    width: 22%;
    max-width: 190px;
    max-height: 60px;
    height: auto;
    object-fit: contain;
    z-index: 20;
    pointer-events: none;
    display: block;
}

/* FULLSCREEN BUTTON */
.player-fs {
    position: absolute;
    bottom: 10px;
    right: 34px;
    left: auto;
    z-index: 999999;
    width: 42px;
    height: 42px;
    opacity: 0;
    border: 1px solid var(--green);
    border-radius: 10px;
    background: rgba(5, 12, 24, .85);
    color: #fff;
    font-size: 22px;
    cursor: pointer;
    display: grid;
    place-items: center;
}

.player-fs:hover {
    background: var(--green);
    color: #050c18;
}

/* FULLSCREEN MODE */
.player:fullscreen,
.player:-webkit-full-screen {
    width: 100%;
    height: 100%;
    aspect-ratio: auto;
    border: 0;
    border-radius: 0;
    margin: 0;
    background: #000;
}

.player:fullscreen .player-fit,
.player:-webkit-full-screen .player-fit {
    width: 100%;
    height: 100%;
}

.player:fullscreen .player-stage,
.player:-webkit-full-screen .player-stage {
    width: min(100vw, 177.7778vh);
    height: min(100vh, 56.25vw);
    max-width: 100%;
    max-height: 100%;
    aspect-ratio: 16 / 9;
}

.player:fullscreen .player-brand,
.player:-webkit-full-screen .player-brand {
    display: block !important;
    position: absolute !important;
    top: 12.5% !important;
    right: 7% !important;
    width: 30% !important;
    max-width: 230px !important;
    max-height: 70px !important;
    z-index: 999999 !important;
    pointer-events: none !important;
}

.play-ic {
    width: 84px;
    height: 84px;
    margin: 0 auto 18px;
    display: grid;
    place-items: center;
    border: 3px solid var(--green);
    border-radius: 50%;
    color: var(--green);
    font-size: 34px;
}

.player h2 {
    font-size: clamp(18px, 3vw, 28px);
    margin-bottom: 6px;
}

.player p {
    color: #94a3b8;
}

.note {
    color: var(--muted);
    font-size: 13px;
    margin: -14px 0 20px;
}

.oth {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 10px;
    padding: 12px 18px;
    margin-bottom: 10px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--card);
}

.oth:hover {
    border-color: var(--green);
}

.oth .t {
    font-size: 17px;
}

.oth .t img {
    width: 40px;
    height: 40px;
    object-fit: contain;
}

.oth .mid {
    font-size: 18px;
    padding: 4px 14px;
    min-width: 90px;
}

.oth .mid small {
    display: block;
    font-size: 12px;
    color: var(--muted);
    font-weight: 500;
}

@media(max-width:650px) {
    .player {
        aspect-ratio: 16 / 9;
        border-radius: 14px;
    }

    .player.is-embed {
        aspect-ratio: auto;
        height: min(78vw, 70vh);
        min-height: 300px;
    }

    .player.is-embed .player-stage {
        aspect-ratio: auto;
        width: 100%;
        height: 100%;
    }

    .player.is-embed:fullscreen {
        height: 100%;
        min-height: 0;
    }

    .player.is-embed:fullscreen .player-stage {
        width: min(100vw, 177.7778vh);
        height: min(100vh, 56.25vw);
        aspect-ratio: 16 / 9;
    }

    .player.is-embed:-webkit-full-screen {
        height: 100%;
        min-height: 0;
    }

    .player.is-embed:-webkit-full-screen .player-stage {
        width: min(100vw, 177.7778vh);
        height: min(100vh, 56.25vw);
        aspect-ratio: 16 / 9;
    }

    .player-brand {
        display: none !important;
    }

    .player:fullscreen .player-brand,
    .player:-webkit-full-screen .player-brand {
        display: none !important;
    }

    .player-fs-overlay {
        position: absolute;
        left: 86.5%;
        top: 78.2%;
        width: 2.1%;
        height: 3.5%;
        z-index: 999999;
        opacity: 0;
        cursor: pointer;
        border: 0;
        padding: 0;
        background: transparent;
    }

    .oth .t {
        font-size: 13px;
    }
}
</style>
@endpush

@section('content')
    <nav class="crumb">
        <a href="{{ url('/') }}">🏠</a> ›
        <a href="{{ route('competition.show', $match->competition_id) }}">
            {{ $c->name ?? 'البطولة' }}
        </a> ›
        <span>{{ $h->name }} ضد {{ $a->name }}</span>
    </nav>

    <section class="banner">
        <div class="cn">{{ $c->name ?? 'مباراة كرة القدم' }}</div>

        <div class="bt">
            <div class="tm">
                @if($homeLogo)
                    <img src="{{ $homeLogo }}" alt="{{ $h->name }}">
                @else
                    <span class="ph">{{ mb_substr($h->name, 0, 1) }}</span>
                @endif
                <span>{{ $h->name }}</span>
            </div>

            <div class="vs">
                @if($match->home_score !== null && $match->away_score !== null && $match->status !== 'scheduled')
                    {{ $match->home_score }} - {{ $match->away_score }}
                    <small>
                        {{ $match->status === 'live' ? '● مباشر الآن' : 'انتهت المباراة' }}
                    </small>
                @else
                    VS
                @endif
            </div>

            <div class="tm">
                @if($awayLogo)
                    <img src="{{ $awayLogo }}" alt="{{ $a->name }}">
                @else
                    <span class="ph">{{ mb_substr($a->name, 0, 1) }}</span>
                @endif
                <span>{{ $a->name }}</span>
            </div>
        </div>

        <div class="meta">
            <span>📅 {{ $match->starts_at->locale('ar')->translatedFormat('l، j F Y') }}</span>
            <span>🕘 {{ $match->starts_at->format('H:i') }} توقيت المغرب</span>
        </div>
    </section>

    <div class="player" id="match-player">
        @if($match->stream_url)
            <div id="player-loading">
                <div class="play-ic">▶</div>
                <h2>جاري تحميل المشغّل...</h2>
            </div>
        @else
            <div>
                <div class="play-ic">▶</div>
                <h2>البث غير متوفر حالياً</h2>
                <p>سيتم توفير رابط البث عند توفره</p>
            </div>
        @endif
    </div>

    @if($match->stream_url)
        <p id="stream-status" class="note" role="status"></p>
    @endif

    @if($others->count())
        <h2 class="sec-title">مباريات أخرى في نفس البطولة</h2>

        @foreach($others as $o)
            @php
                $otherHomeLogo = $logoUrl($o->homeTeam->logo);
                $otherAwayLogo = $logoUrl($o->awayTeam->logo);
            @endphp

            <a href="{{ route('match.show', $o->id) }}" class="oth">
                <div class="t h">
                    <span>{{ $o->homeTeam->name }}</span>
                    @if($otherHomeLogo)
                        <img src="{{ $otherHomeLogo }}" alt="{{ $o->homeTeam->name }}">
                    @endif
                </div>

                <div class="mid">
                    {{ $o->starts_at->format('H:i') }}
                    <small>
                        {{ $o->starts_at->isToday() ? 'اليوم' : $o->starts_at->format('m/d') }}
                    </small>
                </div>

                <div class="t a">
                    @if($otherAwayLogo)
                        <img src="{{ $otherAwayLogo }}" alt="{{ $o->awayTeam->name }}">
                    @endif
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
    document.addEventListener('DOMContentLoaded', function () {
        const player = document.getElementById('match-player');
        const status = document.getElementById('stream-status');
        const streamUrl = @json($match->stream_url);

        if (!player || !streamUrl) return;

        const url = String(streamUrl).trim();
        const isHls = /\.m3u8(?:$|[?#])/i.test(url);
        const isMp4 = /\.(mp4|webm|ogg)(?:$|[?#])/i.test(url);

        function showError(message) {
            if (status) {
                status.textContent = message;
            }
        }

        function mountPlayer(media) {
            const fit = document.createElement('div');
            fit.className = 'player-fit';

            const stage = document.createElement('div');
            stage.className = 'player-stage';

            stage.appendChild(media);

            const brand = document.createElement('img');
            brand.src = '/images/footlive-logo.png?v=3';
            brand.alt = 'FootLive';
            brand.className = 'player-brand';

            brand.onerror = function () {
                showError('تعذر تحميل شعار FootLive. تأكد من وجود الملف public/images/footlive-logo.png');
            };

            stage.appendChild(brand);
            fit.appendChild(stage);

            const fs = document.createElement('button');
            fs.type = 'button';
            fs.className = 'player-fs';
            fs.setAttribute('aria-label', 'ملء الشاشة');
            fs.title = 'ملء الشاشة';
            fs.textContent = '⛶';

            fs.addEventListener('click', function () {
                if (document.fullscreenElement || document.webkitFullscreenElement) {
                    const exit = document.exitFullscreen || document.webkitExitFullscreen;

                    if (exit) {
                        const result = exit.call(document);

                        if (result && result.catch) {
                            result.catch(function (error) {
                                console.error('Fullscreen exit error:', error);
                            });
                        }
                    }

                    return;
                }

                const request = player.requestFullscreen || player.webkitRequestFullscreen;

                if (!request) {
                    showError('المتصفح لا يدعم ملء الشاشة.');
                    return;
                }

                try {
                    const result = request.call(player);

                    if (result && result.catch) {
                        result.catch(function (error) {
                            showError('تعذر تشغيل ملء الشاشة: ' + error.message);
                            console.error('Fullscreen error:', error);
                        });
                    }
                } catch (error) {
                    showError('تعذر تشغيل ملء الشاشة: ' + error.message);
                    console.error('Fullscreen error:', error);
                }
            });

            player.replaceChildren(fit, fs);
        }

        if (isHls || isMp4) {
            const video = document.createElement('video');

            video.controls = true;
            video.autoplay = false;
            video.playsInline = true;
            video.preload = 'metadata';
            video.setAttribute('controlsList', 'nodownload');

            mountPlayer(video);

            if (isMp4) {
                video.src = url;

                video.addEventListener('error', function () {
                    showError('تعذر تشغيل الفيديو. تأكد من صحة الرابط وأنه متاح للمشاهدة.');
                });

                return;
            }

            if (video.canPlayType('application/vnd.apple.mpegurl')) {
                video.src = url;

                video.addEventListener('error', function () {
                    showError('تعذر تشغيل البث. قد يكون الرابط غير متاح أو يتطلب صلاحية.');
                });

            } else if (window.Hls && Hls.isSupported()) {
                const hls = new Hls();

                hls.loadSource(url);
                hls.attachMedia(video);

                hls.on(Hls.Events.ERROR, function (event, data) {
                    if (data && data.fatal) {
                        showError('تعذر تشغيل البث. تحقق من الرابط أو من صلاحية الوصول إليه.');
                        hls.destroy();
                    }
                });

            } else {
                showError('المتصفح لا يدعم تشغيل صيغة HLS.');
            }

            return;
        }

        const frame = document.createElement('iframe');

        frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
        frame.src = url;
        frame.title = 'مشغل المباراة';
        frame.allow = 'fullscreen; autoplay; encrypted-media; picture-in-picture';
        frame.setAttribute('allowfullscreen', '');
        frame.referrerPolicy = 'strict-origin-when-cross-origin';

        player.classList.add('is-embed');
        mountPlayer(frame);
    });
    </script>
    @endpush
@endif
