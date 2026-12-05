<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'FootLive')</title>
<script>try{if(localStorage.getItem('footlive-theme')==='light')document.documentElement.classList.add('light')}catch(e){}</script>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;700;900&display=swap" rel="stylesheet">
<style>
:root{--bg:#04101f;--panel:#061628;--card:#07192c;--border:#12546a;--green:#00e676;--text:#f8fafc;--muted:#8fa3ba;--tabbg:rgba(4,12,24,.78);--herotext:#fff}
html.light{--bg:#eef3f8;--panel:#fff;--card:#fff;--border:#c5d3e0;--green:#00a85a;--text:#0b1b2b;--muted:#5b6b7f;--tabbg:#fff;--herotext:#0b1b2b}
*{margin:0;padding:0;box-sizing:border-box}
body{background:var(--bg);color:var(--text);font-family:'Cairo',Arial,sans-serif;min-height:100vh;display:flex;flex-direction:column}
a{text-decoration:none;color:inherit}
main{flex:1;width:100%;max-width:1100px;margin:0 auto;padding:26px 18px 50px}
.nav{display:flex;align-items:center;gap:22px;padding:12px 3%;background:var(--panel);border-bottom:2px solid var(--green)}
.logo{font-size:28px;font-weight:900;direction:ltr;white-space:nowrap}.logo span{color:var(--green)}
.links{display:flex;align-items:center;gap:6px}
.links a{padding:9px 20px;border-radius:30px;font-weight:700}
.links a.on{background:rgba(0,230,118,.12);border:1px solid var(--green);box-shadow:0 0 14px rgba(0,230,118,.3)}
.sw{margin-inline-start:auto;display:flex;align-items:center;gap:10px;background:none;border:0;cursor:pointer;color:var(--text);font-size:18px}
.sw i{width:50px;height:28px;border-radius:20px;background:var(--green);position:relative}
.sw i::after{content:"";position:absolute;top:3px;inset-inline-end:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:.2s}
html.light .sw i{background:#94a3b8}html.light .sw i::after{inset-inline-end:auto;inset-inline-start:3px}
.hero{padding:44px 16px 56px;text-align:center;border-bottom:1px solid var(--green);background:radial-gradient(circle at 12% 0,rgba(120,190,255,.38),transparent 26%),radial-gradient(circle at 88% 0,rgba(120,190,255,.38),transparent 26%),linear-gradient(180deg,#06142a,#0a2540 58%,#0b3d2a)}
html.light .hero{background:linear-gradient(180deg,#dbeafe,#d1fae5)}
.hero h1{font-size:clamp(34px,6vw,58px);font-weight:900;color:var(--herotext)}.hero h1.g{color:var(--green)}
.hero p{font-size:clamp(16px,2.4vw,21px);color:var(--herotext);opacity:.9;margin-top:6px}
.tabs{display:inline-flex;margin-top:26px;padding:6px;gap:4px;border:1px solid var(--border);border-radius:40px;background:var(--tabbg)}
.tabs a{padding:10px 24px;border-radius:30px;font-weight:700;color:var(--herotext)}
.tabs a.on{background:linear-gradient(90deg,#00e676,#00c26a);color:#03221a;box-shadow:0 0 18px rgba(0,230,118,.45)}
.mc{display:block;background:var(--card);border:1px solid var(--border);border-radius:18px;overflow:hidden;margin-bottom:16px;transition:.2s}
.mc:hover{border-color:var(--green);box-shadow:0 0 22px rgba(0,230,118,.15)}
.mc-head{display:flex;align-items:center;justify-content:space-between;padding:12px 18px;border-bottom:1px solid var(--border)}
.mc-comp{display:flex;align-items:center;gap:10px;font-weight:700;font-size:18px}.mc-comp img{width:34px;height:34px;object-fit:contain}
.badge{display:inline-flex;align-items:center;gap:6px;padding:4px 14px;border-radius:20px;border:1px solid var(--border);font-size:14px;color:var(--muted)}
.badge.live{color:var(--green);border-color:var(--green);background:rgba(0,230,118,.1)}
.badge.live::before{content:"";width:9px;height:9px;border-radius:50%;background:var(--green)}
.mc-body{display:grid;grid-template-columns:1fr auto 1fr 24px;align-items:center;gap:12px;padding:18px 20px}
.t{display:flex;align-items:center;gap:14px;font-weight:700;font-size:19px}
.t img,.ph{width:58px;height:58px;object-fit:contain;flex-shrink:0}
.ph{display:grid;place-items:center;border-radius:50%;background:rgba(0,230,118,.12);color:var(--green);font-size:24px}
.mid{min-width:112px;text-align:center;padding:6px 18px;border:1px solid var(--green);border-radius:16px;box-shadow:0 0 14px rgba(0,230,118,.25);font-size:22px;font-weight:900}
.mid b{display:block;color:var(--green);font-size:24px;line-height:1.1}
.chev{color:var(--muted);font-size:30px}
.sec-title{font-size:21px;font-weight:700;padding-inline-start:12px;border-inline-start:4px solid var(--green);margin-bottom:18px}
.empty{padding:50px 20px;text-align:center;background:var(--card);border:1px solid var(--border);border-radius:16px;color:var(--muted)}
.foot{display:flex;align-items:center;justify-content:space-around;flex-wrap:wrap;gap:16px;padding:24px 20px;background:var(--panel);border-top:1px solid var(--border);color:var(--muted);font-size:14px}
.foot a{color:var(--green);font-weight:700;direction:ltr}
@media(max-width:650px){.nav{flex-wrap:wrap;gap:10px;padding:12px}.logo{font-size:23px}.links{order:3;width:100%;justify-content:center}.links a{padding:8px 14px;font-size:14px}
.tabs a{padding:9px 12px;font-size:13px}.mc-body{grid-template-columns:1fr auto 1fr;padding:14px 10px}.chev{display:none}
.t{flex-direction:column;gap:8px;font-size:14px;text-align:center}.t img,.ph{width:42px;height:42px}.mid{min-width:80px;padding:5px 10px;font-size:18px}.mid b{font-size:18px}.foot{flex-direction:column;text-align:center}}
</style>
@stack('head')
</head>
<body>
<header class="nav">
  <a href="{{ url('/') }}" class="logo">Foot<span>Live</span> ⚽</a>
  <nav class="links">
    <a href="{{ url('/') }}" class="{{ request()->is('/') ? 'on' : '' }}">⚽ جميع المباريات</a>
    <a href="{{ route('competitions.index') }}" class="{{ request()->routeIs('competitions.index') ? 'on' : '' }}">🏆 البطولات</a>
  </nav>
  <button class="sw" onclick="toggleTheme()" aria-label="تبديل المظهر"><span>☀️</span><i></i><span>🌙</span></button>
</header>

@hasSection('hero')
<section class="hero"><div>@yield('hero')</div></section>
@endif

<main>@yield('content')</main>

<footer class="foot">
  <span>© 2026 FootLive - جميع الحقوق محفوظة</span>
  <span>تواصل معنا</span>
  <a href="mailto:bilalselmani483@gmail.com">bilalselmani483@gmail.com</a>
  <span class="logo">Foot<span>Live</span> ⚽</span>
</footer>

<script>
function toggleTheme(){var l=document.documentElement.classList.toggle('light');try{localStorage.setItem('footlive-theme',l?'light':'dark')}catch(e){}}
</script>
@stack('scripts')
</body>
</html>