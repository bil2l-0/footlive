<style>
@media (pointer:coarse){ .fl-swipe-area{touch-action:pan-y pinch-zoom} }
html.fl-swiping{overflow-x:hidden}
html.fl-swiping body{overflow-x:clip}
/* Fixed, clipped host: an off-screen page must never add scrollable width (it did in RTL). */
.fl-host{position:fixed;inset:0;overflow:hidden;z-index:5;pointer-events:none}
.fl-pane{position:absolute;left:0;width:100%;background:var(--bg)}
.tabs.fl-sliding{position:relative}
.tabs.fl-sliding a{position:relative;z-index:1}
.tabs.fl-sliding a.on{background:none;box-shadow:none;color:#fff}
.fl-pill{position:absolute;border-radius:30px;background:linear-gradient(90deg,#00e676,#00c26a);box-shadow:0 0 18px rgba(0,230,118,.45)}
.fl-spinner{width:34px;height:34px;margin:90px auto;border-radius:50%;border:3px solid rgba(128,128,128,.25);border-top-color:#00e676;animation:fl-spin .8s linear infinite}
@keyframes fl-spin{to{transform:rotate(360deg)}}
</style>
<script>
// Instagram-style horizontal swipe: the page follows the finger and the neighbour slides in beside it.
// start(step, target, side) returns null (no neighbour) or {els: [...], attach(cb), commit(), cleanup()}.
// commit() may return a promise: the preview stays on screen until it settles.
// Optional progress(p, animate) is told how far (0..1) the page has been dragged.
window.flPager = function (areaSelector, start) {
    var drag = null, busy = false;
    var EASE = 'transform .25s cubic-bezier(.25,.8,.3,1)';
    var rtl = function () { return document.documentElement.dir === 'rtl'; };

    function blocked(el) {
        if (el.closest('input,textarea,select,video,iframe')) return true;
        for (; el && el !== document.body; el = el.parentElement) {
            if (el.scrollWidth > el.clientWidth + 2 && /auto|scroll/.test(getComputedStyle(el).overflowX)) return true;
        }
        return false;
    }

    function paint(d) {
        var x = d.job.pane ? d.dx : d.dx / 4;
        d.job.els.forEach(function (el) { el.style.transform = 'translateX(' + x + 'px)'; });
        if (d.job.pane) d.job.pane.style.transform = 'translateX(' + (x - d.side * window.innerWidth) + 'px)';
        if (d.job.progress) d.job.progress(Math.min(1, Math.abs(x) / window.innerWidth), d.settling);
    }

    function clear(job) {
        job.els.forEach(function (el) { el.style.transition = ''; el.style.transform = ''; });
        document.documentElement.classList.remove('fl-swiping');
        job.cleanup();
    }

    // side: +1 when the finger moves right, -1 when it moves left.
    function begin(d, side) {
        if (d.job) clear(d.job);
        d.side = side;
        var job = start(side * (rtl() ? 1 : -1), d.target, side);
        d.job = job || { els: d.job ? d.job.els : [], cleanup: function () {} };
        if (!job) return;
        document.documentElement.classList.add('fl-swiping');
        job.attach(function (pane) {
            job.pane = pane;
            if (drag === d && d.job === job) paint(d);
        });
    }

    document.addEventListener('touchstart', function (e) {
        var t = e.touches[0];
        var area = e.target.closest && e.target.closest(areaSelector);
        // The screen edges belong to the browser's own "back" gesture.
        if (busy || !area || e.touches.length > 1 || t.clientX < 20 || t.clientX > window.innerWidth - 20 || blocked(e.target)) return;
        drag = { x: t.clientX, y: t.clientY, dx: 0, at: Date.now(), target: e.target, locked: false, job: null };
    }, { passive: true });

    document.addEventListener('touchmove', function (e) {
        if (!drag) return;
        var dx = e.touches[0].clientX - drag.x, dy = e.touches[0].clientY - drag.y;
        if (!drag.locked) {
            if (Math.abs(dx) < 10 && Math.abs(dy) < 10) return;
            if (e.touches.length > 1 || Math.abs(dx) < Math.abs(dy) * 1.2) { drag = null; return; }
            drag.locked = true;
        }
        if (e.cancelable) e.preventDefault();
        var side = dx > 0 ? 1 : -1;
        if (side !== drag.side) begin(drag, side);
        drag.dx = dx;
        paint(drag);
    }, { passive: false });

    function end(e) {
        var d = drag;
        drag = null;
        if (!d || !d.job) return;
        var speed = Math.abs(d.dx) / Math.max(1, Date.now() - d.at);
        var go = e.type === 'touchend' && d.job.pane &&
            (Math.abs(d.dx) > window.innerWidth * .25 || (speed > .4 && Math.abs(d.dx) > 30));
        busy = true;
        d.job.els.concat(d.job.pane ? [d.job.pane] : []).forEach(function (el) { el.style.transition = EASE; });
        d.dx = go ? d.side * window.innerWidth : 0;
        d.settling = true;
        paint(d);
        setTimeout(function () {
            var done = function () { clear(d.job); busy = false; };
            var wait = go && d.job.commit();
            if (wait) wait.then(done, done);
            else done();
        }, 260);
    }
    document.addEventListener('touchend', end);
    document.addEventListener('touchcancel', end);
};
</script>
