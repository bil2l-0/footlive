<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="google-site-verification" content="a8FE5S7xiAEG3ZvXYLxRXaqEuRNDpxQdHXhDyOwui2Y" />
<title>@yield('title', 'FootLive')</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('images/footlive-icon.svg') }}">
<link rel="apple-touch-icon" href="{{ asset('images/footlive-icon.svg') }}">
<script>try{if(localStorage.getItem('footlive-theme')==='light')document.documentElement.classList.add('light')}catch(e){}</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;700;900&display=swap" rel="stylesheet">
<style>
:root{--bg:#04101f;--panel:#061628;--card:#07192c;--border:#12546a;--green:#00e676;--text:#f8fafc;--muted:#8fa3ba;--herotext:#fff}
html.light{--bg:#eef3f8;--panel:#fff;--card:#fff;--border:#c5d3e0;--green:#00a85a;--text:#0b1b2b;--muted:#5b6b7f;--herotext:#0b1b2b}
*{margin:0;padding:0;box-sizing:border-box}
body{background:var(--bg);color:var(--text);font-family:'Cairo',Arial,sans-serif;min-height:100vh;display:flex;flex-direction:column}
a{text-decoration:none;color:inherit}
main{flex:1;width:100%;max-width:1100px;margin:0 auto;padding:26px 18px 50px}
.nav{position:relative;padding:14px 3% 0;background:var(--panel);border-bottom:2px solid var(--green);text-align:center}
.logo{display:inline-flex;align-items:center;gap:8px;font-size:26px;font-weight:900;direction:ltr;white-space:nowrap}.logo span{color:var(--green)}
.logo img{height:40px;width:auto;display:block}
.links{display:flex;justify-content:center;gap:34px;padding-top:6px}
.links a{padding:6px 2px 10px;font-weight:700;font-size:16px;color:var(--muted);border-bottom:3px solid transparent}
.links a.on{color:var(--green);border-bottom-color:var(--green)}
.lang-switch{position:absolute;right:3%;top:14px;display:inline-flex;align-items:center;justify-content:center;min-width:82px;padding:6px 12px;gap:6px;border:1px solid var(--border);border-radius:20px;background:var(--card);color:var(--text);font:700 13px 'Cairo',Arial,sans-serif;cursor:pointer}
.sw{position:absolute;left:3%;top:14px;display:flex;align-items:center;gap:8px;background:none;border:0;cursor:pointer;color:var(--text);font-size:16px}
.sw i{width:50px;height:28px;border-radius:20px;background:var(--green);position:relative}
.sw i::after{content:"";position:absolute;top:3px;inset-inline-end:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:.2s}
html.light .sw i{background:#94a3b8}html.light .sw i::after{inset-inline-end:auto;inset-inline-start:3px}
.hero{width:calc(100% - 36px);max-width:1200px;min-height:190px;margin:18px auto 0;padding:30px 16px 34px;display:flex;align-items:center;justify-content:center;text-align:center;border:1px solid var(--border);border-radius:20px;overflow:hidden;background:linear-gradient(180deg,rgba(4,16,31,.2),rgba(4,16,31,.45)),var(--hero) center/cover no-repeat,#06142a}

.hero h1{font-size:clamp(26px,4.2vw,40px);font-weight:900;color:#fff}.hero h1.g{color:#00e676}
.hero p{font-size:clamp(14px,2vw,17px);color:#fff;opacity:.9;margin-top:4px}
.tabs{display:inline-flex;margin-top:18px;padding:5px;gap:4px;border:1px solid var(--border);border-radius:40px;background:rgba(4,12,24,.78)}
.tabs a{white-space:nowrap;padding:8px 22px;border-radius:30px;font-weight:700;color:#fff;font-size:15px}
.tabs a.on{background:linear-gradient(90deg,#00e676,#00c26a);color:#03221a;box-shadow:0 0 18px rgba(0,230,118,.45)}
.mc{position:relative;display:block;background:var(--card);border:1px solid var(--border);border-radius:18px;overflow:hidden;margin-bottom:16px;transition:.2s}
.mc:hover{border-color:var(--green);box-shadow:0 0 22px rgba(0,230,118,.15)}
.mc-head{display:flex;align-items:center;justify-content:space-between;padding:12px 18px;border-bottom:1px solid var(--border)}
.mc-comp{display:flex;align-items:center;gap:10px;font-weight:700;font-size:18px}.mc-comp img{width:34px;height:34px;object-fit:contain}
.badge{display:inline-flex;align-items:center;gap:6px;padding:4px 14px;border-radius:20px;border:1px solid var(--border);font-size:14px;color:var(--muted)}
.badge.live{color:var(--green);border-color:var(--green);background:rgba(0,230,118,.1)}
.badge.live::before{content:"";width:9px;height:9px;border-radius:50%;background:var(--green)}
.mc-body{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:18px;padding:18px 56px}
.t{display:flex;align-items:center;gap:14px;font-weight:700;font-size:19px}.t.h{justify-content:flex-end}.t.a{justify-content:flex-start}
.t img,.ph{width:58px;height:58px;object-fit:contain;flex-shrink:0}
.ph{display:grid;place-items:center;border-radius:50%;background:rgba(0,230,118,.12);color:var(--green);font-size:24px}
.mid{min-width:112px;text-align:center;padding:6px 18px;border:1px solid var(--green);border-radius:16px;box-shadow:0 0 14px rgba(0,230,118,.25);font-size:22px;font-weight:900}
.mid b{display:block;color:var(--green);font-size:24px;line-height:1.1}
.chev{position:absolute;left:20px;top:calc(50% + 22px);transform:translateY(-50%);color:var(--muted);font-size:30px}
.sec-title{font-size:21px;font-weight:700;padding-inline-start:12px;border-inline-start:4px solid var(--green);margin-bottom:18px}
.empty{padding:50px 20px;text-align:center;background:var(--card);border:1px solid var(--border);border-radius:16px;color:var(--muted)}
.foot{display:flex;align-items:center;justify-content:space-around;flex-wrap:wrap;gap:16px;padding:24px 20px;background:var(--panel);border-top:1px solid var(--border);color:var(--muted);font-size:14px}
.foot a{color:var(--green);font-weight:700;direction:ltr}
@media(max-width:650px){.logo{font-size:22px}.logo img{height:32px}.links{gap:22px}.links a{font-size:14px}.hero{width:calc(100% - 20px);margin-top:10px;border-radius:14px;min-height:160px}
.tabs{display:flex;width:100%;max-width:400px}.tabs a{flex:1;text-align:center;padding:9px 4px;font-size:12px}.tabs .ic{display:none}
.mc-body{grid-template-columns:1fr auto 1fr;padding:14px 10px;gap:8px}.chev{display:none}.mc-comp{font-size:15px}.mc-comp img{width:28px;height:28px}
.t,.t.h,.t.a{flex-direction:column;justify-content:center;gap:8px;font-size:14px;text-align:center}.t.h{flex-direction:column-reverse}.t img,.ph{width:42px;height:42px}.mid{min-width:80px;padding:5px 10px;font-size:18px}.mid b{font-size:18px}.foot{flex-direction:column;text-align:center}}
/* تصغير اسم البطولة وشارة حالة المباراة داخل بطاقة المباراة */
.mc-head{gap:8px;padding:9px 12px;min-width:0}
.mc-comp{flex:1;min-width:0;gap:7px;font-size:13px;line-height:1.25}
.mc-comp>span:last-child{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mc-comp>span:first-child:not(:only-child){width:30px!important;height:30px!important;padding:4px!important}
.mc-comp>span:first-child img{width:100%;height:100%}
.mc-head>.badge{flex:0 0 auto;max-width:48%;padding:3px 8px;font-size:10px;line-height:1.3;gap:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mc-head>.badge.live::before{width:6px;height:6px;flex:0 0 6px}
@media(max-width:650px){
 .mc-head{padding:7px 9px;gap:6px}
 .mc-comp{font-size:11px;gap:5px}
 .mc-comp>span:first-child:not(:only-child){width:25px!important;height:25px!important;padding:3px!important}
 .mc-head>.badge{font-size:9px;padding:3px 6px;max-width:52%}
}
/* تكبير خفيف لإطار البطولة والحالة على الحاسوب فقط */
@media(min-width:651px){
 .mc-head{padding:11px 16px}
 .mc-comp{font-size:15px;gap:8px}
 .mc-comp>span:first-child:not(:only-child){width:34px!important;height:34px!important;padding:4px!important}
 .mc-head>.badge{font-size:14px;padding:6px 13px;min-height:32px}
}

/* انتقال سلس بين الصفحات (بدون مكتبات) */
@view-transition{navigation:auto}
html{scrollbar-gutter:stable}
.nav{view-transition-name:site-nav}
::view-transition-old(root),::view-transition-new(root){animation-duration:.22s}
::view-transition-group(tab-pill){animation-duration:.3s;animation-timing-function:cubic-bezier(.3,.7,.2,1)}
::view-transition-old(tab-pill),::view-transition-new(tab-pill){height:100%}
@media(prefers-reduced-motion:reduce){@view-transition{navigation:none}}
/* إطار حول الصفحة المختارة */
.links{display:flex;width:max-content;max-width:100%;margin:10px auto;padding:4px;gap:4px;border:1px solid var(--border);border-radius:40px;background:var(--card)}
.links a{position:relative;padding:6px 22px;border:0;border-radius:30px;white-space:nowrap}
.links a.on{color:var(--green)}
.links a.on::after{content:none}
.links .pill{display:none;position:absolute;inset:0;border:2px solid var(--green);border-radius:30px;background:rgba(0,230,118,.12);box-shadow:0 0 14px rgba(0,230,118,.35);pointer-events:none}
.links a.on .pill{display:block;view-transition-name:tab-pill}
@media(max-width:650px){.links{gap:4px}.links a{padding:6px 16px}}
@media(max-width:650px){
  .hero:has(.tabs){min-height:0;padding:14px 12px 16px}
}
</style>
<link rel="preload" as="image" href="{{ asset('images/hero-home.jpg') }}">
<link rel="preload" as="image" href="{{ asset('images/hero-competitions.jpg') }}">


@stack('head')
</head>
<body>
<header class="nav">
  <a href="{{ url('/') }}" class="logo"><img src="{{ asset('images/footlive-icon.svg') }}" alt="FootLive">Foot<span>Live</span></a>
  <a class="lang-switch" href="{{ route('language.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}">@if(app()->getLocale() === 'ar')<img src="https://flagcdn.com/w40/gb.png" width="20" height="15" alt="UK"> EN @else <img src="https://flagcdn.com/w40/sa.png" width="20" height="15" alt="Saudi Arabia"> العربية @endif</a>
  <button class="sw" onclick="toggleTheme()" aria-label="تبديل المظهر"><span>☀️</span><i></i><span>🌙</span></button>
  <nav class="links">
    <a href="{{ url('/') }}" data-section="matches" class="{{ request()->is('/') ? 'on' : '' }}"><i class="pill"></i>{{ app()->getLocale() === 'ar' ? 'جميع المباريات' : 'All Matches' }}</a>
    <a href="{{ route('competitions.index') }}" data-section="competitions" class="{{ request()->routeIs('competitions.index', 'competition.show') ? 'on' : '' }}"><i class="pill"></i>{{ app()->getLocale() === 'ar' ? 'البطولات' : 'Competitions' }}</a>
  </nav>
</header>
<script>
// صفحة المباراة تحتفظ بإشارة القسم الذي جئت منه
(function () {
    var isMatch = @json(request()->routeIs('match.show', 'match.watch'));
    var active = document.querySelector('.links a.on');
    var section = 'matches';
    try {
        if (isMatch) section = sessionStorage.getItem('footlive-section') || section;
        else if (active) sessionStorage.setItem('footlive-section', active.dataset.section);
    } catch (e) {}
    if (isMatch) document.querySelector('.links a[data-section="' + section + '"]')?.classList.add('on');
})();
</script>

@hasSection('hero')
<section class="hero" style="--hero:url('{{ asset('images/' . (trim($__env->yieldContent('hero_img')) ?: 'hero-home.jpg')) }}')"><div>@yield('hero')</div></section>
@endif

<main>@yield('content')</main>

<footer class="foot">
  <span>© 2026 FootLive - {{ app()->getLocale() === 'ar' ? 'جميع الحقوق محفوظة' : 'All rights reserved' }}</span>
  <span>{{ app()->getLocale() === 'ar' ? 'تواصل معنا' : 'Contact us' }}</span>
<a href="mailto:support.footlive@gmail.com">support.footlive@gmail.com</a>
  <span class="logo">Foot<span>Live</span> ⚽</span>
</footer>

<script>
function toggleTheme(){var l=document.documentElement.classList.toggle('light');try{localStorage.setItem('footlive-theme',l?'light':'dark')}catch(e){}}

// بدّل اللغة باستبدال صفحة المباراة الحالية في تاريخ المتصفح، وليس بإضافة خطوة جديدة.
document.addEventListener('click', function(e) {
    const link = e.target.closest('a.lang-switch');
    if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    window.location.replace(link.href);
});
</script>
@include('partials.pager')
<script>
// التنقل بين "جميع المباريات" و"البطولات" وأيام المباريات بلا إعادة تحميل الصفحة
(function () {
    var isList = function (u) { return u.origin === location.origin && (u.pathname === '/' || u.pathname === '/competitions'); };
    if (!isList(location)) return;
    var cache = {}, docs = {}, latest = 0;

    function load(url) {
        var hit = cache[url];
        if (hit && Date.now() - hit.at < 15000) return hit.page;
        var page = fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
            .then(function (html) { return (docs[url] = new DOMParser().parseFromString(html, 'text/html')); });
        cache[url] = { at: Date.now(), page: page };
        page.catch(function () { delete cache[url]; });
        return page;
    }

    function addStyles(doc) {
        // تنسيقات خاصة بالصفحة الجديدة (مثلاً صفحة البطولات)
        var have = Array.from(document.querySelectorAll('style'), function (s) { return s.textContent; });
        doc.querySelectorAll('head style').forEach(function (s) {
            if (have.indexOf(s.textContent) === -1) document.head.appendChild(s.cloneNode(true));
        });
    }

    function apply(doc, url, push) {
        addStyles(doc);
        ['.hero', 'main'].forEach(function (sel) {
            document.querySelector(sel).replaceWith(document.importNode(doc.querySelector(sel), true));
        });
        markSwipeAreas();
        document.title = doc.title;
        var path = new URL(url).pathname;
        var section = path === '/' ? 'matches' : 'competitions';
        document.querySelectorAll('.links a').forEach(function (a) {
            a.classList.toggle('on', a.dataset.section === section);
        });
        try { sessionStorage.setItem('footlive-section', section); } catch (e) {}
        if (push) {
            if (path !== location.pathname) window.scrollTo(0, 0);
            history.pushState(null, '', url);
        }
    }

    function show(url, push) {
        var id = ++latest;
        load(url).then(function (doc) {
            if (id !== latest) return;
            if (document.startViewTransition) document.startViewTransition(function () { apply(doc, url, push); });
            else apply(doc, url, push);
        }).catch(function () { location.assign(url); });
    }

    // السحب بالإصبع: على جدول المباريات ننتقل بين الأيام فقط، وعلى الإطار الكبير بين المباريات والبطولات
    var pages = ['/?day=yesterday', '/?day=today', '/?day=tomorrow', '/competitions'].map(function (p) { return location.origin + p; });
    var COMPETITIONS = 3;
    var position = function () {
        if (location.pathname === '/competitions') return COMPETITIONS;
        var day = new URLSearchParams(location.search).get('day');
        return day === 'yesterday' ? 0 : (day === 'tomorrow' ? 2 : 1);
    };
    var markSwipeAreas = function () {
        document.querySelectorAll('.hero, main').forEach(function (el) { el.classList.add('fl-swipe-area'); });
    };
    markSwipeAreas();
    // نجلب الصفحات المجاورة مسبقاً، وإلا تأخّر السحب على الشبكة البطيئة
    function preload() {
        var at = position();
        var near = at === COMPETITIONS ? [1] : [at - 1, at + 1, COMPETITIONS];
        near.forEach(function (i) { if (pages[i]) load(pages[i]).catch(function () {}); });
    }
    if (document.readyState === 'complete') preload();
    else window.addEventListener('load', preload);
    document.addEventListener('touchstart', function (e) {
        if (e.target.closest('.hero, main')) preload();
    }, { passive: true });

    // المؤشر الأخضر ينزلق مع الإصبع من يوم إلى آخر بينما يبقى الإطار ثابتاً
    function dayIndicator(from, to) {
        var bar = document.querySelector('.hero .tabs');
        if (!bar) return null;
        var links = bar.querySelectorAll('a'), a = links[from], z = links[to];
        bar.classList.add('fl-sliding');
        var pill = document.createElement('span');
        pill.className = 'fl-pill';
        bar.appendChild(pill);
        function mark(link) { links.forEach(function (l) { l.classList.toggle('on', l === link); }); }
        function move(p, animate) {
            pill.style.transition = animate ? 'left .25s, width .25s' : '';
            pill.style.top = a.offsetTop + 'px';
            pill.style.height = a.offsetHeight + 'px';
            pill.style.left = (a.offsetLeft + (z.offsetLeft - a.offsetLeft) * p) + 'px';
            pill.style.width = (a.offsetWidth + (z.offsetWidth - a.offsetWidth) * p) + 'px';
            mark(p > .5 ? z : a);
        }
        move(0);
        return {
            move: move,
            end: function (done) { pill.remove(); bar.classList.remove('fl-sliding'); mark(done ? z : a); }
        };
    }

    window.flPager('.hero, main', function (step, touched, side) {
        var at = position(), to = null;
        var onHero = !!touched.closest('.hero');
        if (onHero) {
            // سحب الإطار لليسار يفتح البطولات، ولليمين يعيدك إلى مباريات اليوم
            if (at !== COMPETITIONS && side < 0) to = COMPETITIONS;
            else if (at === COMPETITIONS && side > 0) to = 1;
        } else if (at !== COMPETITIONS && at + step >= 0 && at + step < COMPETITIONS) {
            to = at + step;
        }
        if (to === null) return null;

        var url = pages[to];
        var parts = onHero ? ['.hero', 'main'] : ['main'];
        var els = parts.map(function (sel) { return document.querySelector(sel); });
        var host = null, pane = null, loading = null, indicator = null, committed = false;
        function fill(d) {
            addStyles(d);
            pane.textContent = '';
            parts.forEach(function (sel) { pane.appendChild(document.importNode(d.querySelector(sel), true)); });
        }
        function headerBottom() {
            var h = document.querySelector('header');
            return h ? Math.max(h.getBoundingClientRect().bottom, 0) : 0;
        }
        return {
            els: els,
            progress: function (p, animate) { if (indicator) indicator.move(p, animate); },
            attach: function (ready) {
                if (!onHero) indicator = dayIndicator(at, to);
                host = document.createElement('div');
                host.className = 'fl-host';
                host.style.top = headerBottom() + 'px';
                pane = document.createElement('div');
                pane.className = 'fl-pane';
                var top = els[0].getBoundingClientRect().top - parseFloat(getComputedStyle(els[0]).marginTop);
                pane.style.top = Math.max(top - headerBottom(), 0) + 'px';
                pane.style.minHeight = (els[els.length - 1].getBoundingClientRect().bottom - top) + 'px';
                // آخر نسخة محمّلة تظهر فوراً، وإلا مؤشر تحميل حتى تصل الصفحة
                if (docs[url]) fill(docs[url]);
                else pane.innerHTML = '<div class="fl-spinner"></div>';
                host.appendChild(pane);
                document.body.appendChild(host);
                ready(pane);
                loading = load(url);
                loading.then(function (d) { if (host.isConnected) fill(d); }).catch(function () {});
            },
            commit: function () {
                var id = ++latest;
                committed = true;
                var swap = function (d) {
                    if (id !== latest) return;
                    var top = els[0].getBoundingClientRect().top + window.scrollY - headerBottom();
                    if (onHero) apply(d, url, false);
                    else applyDay(d);
                    history.pushState(null, '', url);
                    if (window.scrollY > top) window.scrollTo(0, Math.max(top, 0));
                    preload();
                    // النسخة المعروضة قد تكون قديمة: نحدّث النتائج بعد وصول الجديدة
                    load(url).then(function (fresh) {
                        var now = document.getElementById('matches-list'), next = fresh.getElementById('matches-list');
                        if (now && next && fresh !== d && location.href === url) now.innerHTML = next.innerHTML;
                    }).catch(function () {});
                };
                if (docs[url]) { swap(docs[url]); return; }
                return loading.then(swap, function () { location.assign(url); });
            },
            cleanup: function () {
                if (host) host.remove();
                if (indicator) indicator.end(committed);
            }
        };
    });

    // تبديل اليوم: الجدول وعنوان الإطار فقط، والإطار نفسه لا يتغير
    function applyDay(doc) {
        addStyles(doc);
        document.querySelector('main').replaceWith(document.importNode(doc.querySelector('main'), true));
        var title = doc.querySelector('.hero h1');
        if (title) document.querySelector('.hero h1').textContent = title.textContent;
        document.title = doc.title;
        markSwipeAreas();
    }

    function target(e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target || a.classList.contains('lang-switch')) return null;
        var u = new URL(a.href);
        return isList(u) ? u.href : null;
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var url = target(e);
        if (!url) return;
        e.preventDefault();
        if (url !== location.href) show(url, true);
    });
    // نحمّل الصفحة مسبقاً عند المرور أو اللمس حتى تظهر فوراً
    ['pointerover', 'touchstart'].forEach(function (type) {
        document.addEventListener(type, function (e) {
            var url = target(e);
            if (url && url !== location.href) load(url);
        }, { passive: true });
    });
    window.addEventListener('popstate', function () { show(location.href, false); });

    // تحديث بطاقات المباريات كل دقيقة
    setInterval(function () {
        var current = document.getElementById('matches-list');
        if (document.hidden || !current || location.pathname !== '/') return;
        var url = location.href;
        delete cache[url];
        load(url).then(function (doc) {
            var fresh = doc.getElementById('matches-list');
            if (fresh && url === location.href && current.isConnected) current.innerHTML = fresh.innerHTML;
        }).catch(function () {});
    }, 60000);
})();
</script>
@stack('scripts')
</body>
</html>
