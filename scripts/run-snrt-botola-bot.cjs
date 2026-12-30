'use strict';

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const LIVE_URL = 'https://snrtnews.com/ar/live';
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

function normalize(value) {
    return String(value || '').toLowerCase().normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ـ/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

const ALIASES = {
    'wydadcasablanca': ['wydadac', 'wydadathletic', 'wydadathleticclub', 'wac', 'wydad', 'الوداد', 'الودادالرياضي'],
    'rajacasablanca': ['rajaclubathletic', 'rca', 'raja', 'الرجاء', 'الرجاءالرياضي'],
    'asfar': ['association sportiveroyaledesforcesarmees', 'association sportiveroyaledesforcesarmeesroyales', 'far', 'far rabat', 'الجيش', 'الجيشالملكي'],
    'renaissancesportivedeberkane': ['rsb', 'berkane', 'نهضةبركان'],
    'hassaniaagadir': ['hassaniaunionsportdagadir', 'husa', 'agadir', 'حسنيةاكادير'],
    'difaaeljadida': ['difaahassanieljadidi', 'dhj', 'eljadida', 'الدفاعالحسنيالجديدي'],
    'maghrebfes': ['mas', 'المغربالفاسي'],
    'codmeknes': ['codm', 'المكناسي', 'الناديالمكناسي'],
    'ittihadtanger': ['irt', 'tanger', 'اتحادطنجة'],
    'fus rabat': ['fus', 'الفتح', 'الفتحالرباطي'],
    'kawkabmarrakech': ['kacm', 'الكوكبالمراكشي'],
    'uniontouarga': ['uts', 'الاتحادالتواركي', 'الاتحادالتوركي'],
    'renaissancezemamra': ['rcaz', 'نهضةالزمامرة'],
    'moghrebtetouan': ['mat', 'المغربالتطواني'],
    'widadtemara': ['wydadtemara', 'widadathleticclubtemara', 'wst', 'ودادتمارة'],
    'amaltiznit': ['usatz', 'us at', 'أملتيزنيت', 'اتحاداملتيزنيت'],
    'olympicsafi': ['ocs', 'اولمبيكاسفي', 'أولمبيكآسفي'],
    'chababmohammedia': ['sccm', 'شبابالمحمدية'],
    'mouloudiaoujda': ['mco', 'مولوديةوجدة'],
    'olympicdcheira': ['od', 'أولمبيكالدشيرة'],
    'kac kenitra': ['kac', 'الناديالقنيطري']
};

const aliasGroups = Object.entries(ALIASES).map(([key, values]) =>
    [normalize(key), ...values.map(normalize)].filter(Boolean)
);

function teamVariants(name) {
    const n = normalize(name);
    const group = aliasGroups.find(items => items.includes(n) || items.some(x => x.length >= 5 && (x.includes(n) || n.includes(x))));
    return [...new Set([n, ...(group || [])].filter(x => x.length >= 3))];
}

function teamMatches(name, text) {
    const variants = teamVariants(name);
    const target = normalize(text);
    return variants.some(v => v.length >= 4 ? target.includes(v) : new RegExp('(^|[^\\p{L}\\p{N}])' + v + '([^\\p{L}\\p{N}]|$)', 'u').test(String(text || '').toLowerCase()));
}

function isOfficialHost(host) {
    host = String(host || '').toLowerCase();
    return host === 'snrtnews.com' || host.endsWith('.snrtnews.com')
        || host === 'snrt.ma' || host.endsWith('.snrt.ma')
        || host === 'snrtlive.ma' || host.endsWith('.snrtlive.ma')
        || host === 'youtube.com' || host.endsWith('.youtube.com')
        || host === 'youtube-nocookie.com' || host.endsWith('.youtube-nocookie.com');
}

function canonicalYoutubeEmbed(raw, base) {
    try {
        const u = new URL(raw, base);
        const host = u.hostname.toLowerCase();
        if (host === 'youtu.be') return 'https://www.youtube.com/embed/' + u.pathname.split('/').filter(Boolean)[0];
        if (host.endsWith('youtube.com') || host.endsWith('youtube-nocookie.com')) {
            if (u.pathname.startsWith('/embed/')) return u.href;
            const id = u.searchParams.get('v');
            if (id) return 'https://www.youtube.com/embed/' + id;
            const liveId = u.pathname.match(/^\/live\/([^/]+)/)?.[1];
            if (liveId) return 'https://www.youtube.com/embed/' + liveId;
        }
    } catch {}
    return null;
}

async function api(path, options = {}) {
    const response = await fetch(BASE_URL + path, {
        ...options,
        headers: {
            Authorization: 'Bearer ' + TOKEN,
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(options.headers || {})
        },
        signal: AbortSignal.timeout(45000)
    });
    const raw = await response.text();
    let data;
    try { data = JSON.parse(raw); }
    catch { throw new Error(path + ' returned invalid JSON (HTTP ' + response.status + '): ' + raw.slice(0, 250)); }
    if (!response.ok) throw new Error(path + ' returned HTTP ' + response.status + ': ' + (data.message || 'unknown error'));
    return data;
}

async function collectSnrtArticles(page) {
    const response = await page.goto(LIVE_URL, {waitUntil:'domcontentloaded', timeout:60000});
    await sleep(3000);
    const pageInfo = await page.evaluate(() => ({
        url: location.href,
        title: document.title,
        anchorCount: document.querySelectorAll('a[href]').length,
        bodyText: (document.body?.innerText || '').slice(0, 12000)
    }));
    console.log('SNRT live page HTTP: ' + (response?.status() ?? 'unknown')
        + '; URL: ' + pageInfo.url
        + '; title: ' + pageInfo.title
        + '; anchors: ' + pageInfo.anchorCount);

    const found = await page.evaluate(() => {
        const results = new Map();
        const add = (raw, text) => {
            try {
                const u = new URL(raw, location.href);
                const host = u.hostname.toLowerCase();
                if (!(host === 'snrtnews.com' || host.endsWith('.snrtnews.com'))) return;
                if (!/^\/ar\/live\/[^/]+/.test(u.pathname)) return;
                results.set(u.href, {url:u.href, text:String(text || '')});
            } catch {}
        };
        for (const node of document.querySelectorAll('a[href], [data-href], [data-url]')) {
            const raw = node.getAttribute('href') || node.getAttribute('data-href') || node.getAttribute('data-url');
            let context = '';
            let parent = node;
            for (let i = 0; i < 6 && parent; i++, parent = parent.parentElement) {
                const value = (parent.innerText || '').trim();
                if (value.length >= 10 && value.length <= 1000) { context = value; break; }
            }
            add(raw, (node.innerText || node.getAttribute('aria-label') || '') + ' ' + context);
        }
        return [...results.values()];
    });

    // Fallback for SNRT pages whose cards are present in the HTML but not exposed
    // as normal anchors by the browser DOM (lazy-loaded/image-linked cards).
    if (!found.length) {
        const html = await page.content();
        const bodyText = pageInfo.bodyText || '';
        const pattern = /(?:href|data-href|data-url)\\s*=\\s*["']([^"']*\\/ar\\/live\\/[^"']+)["']/gi;
        let match;
        while ((match = pattern.exec(html)) !== null) {
            const raw = match[1].replace(/&amp;/g, '&').replace(/&#x2F;/gi, '/');
            try {
                const u = new URL(raw, LIVE_URL);
                const host = u.hostname.toLowerCase();
                if ((host === 'snrtnews.com' || host.endsWith('.snrtnews.com')) && /^\\/ar\\/live\\/[^/]+/.test(u.pathname)) {
                    found.push({url:u.href, text:bodyText});
                }
            } catch {}
        }
    }

    const unique = [...new Map(found.map(item => [item.url, item])).values()];
    console.log('Official SNRT live article links found: ' + unique.length);
    if (!unique.length) {
        console.log('SNRT live page diagnostic: ' + JSON.stringify({
            http: response?.status() ?? null,
            url: pageInfo.url,
            title: pageInfo.title,
            anchors: pageInfo.anchorCount,
            bodyPreview: pageInfo.bodyText.slice(0, 500)
        }));
    }
    return unique;
}

async function extractOfficialPlayer(page, articleUrl) {
    const hls = new Set();
    const youtubeEmbeds = new Set();
    const addHls = raw => {
        try {
            const u = new URL(raw);
            if (u.protocol === 'https:' && isOfficialHost(u.hostname) && /\.m3u8(?:$|[?#])/i.test(u.href)) hls.add(u.href);
        } catch {}
    };
    const onRequest = request => {
        const raw = request.url();
        addHls(raw);
        const youtube = canonicalYoutubeEmbed(raw, articleUrl);
        if (youtube) youtubeEmbeds.add(youtube);
    };
    page.on('request', onRequest);
    try {
        await page.goto(articleUrl, {waitUntil:'domcontentloaded', timeout:60000});
        await sleep(3500);
        const media = await page.evaluate(() => {
            const values = [];
            for (const el of document.querySelectorAll('iframe, video, source')) {
                for (const attr of ['src','data-src','data-url','data-href']) {
                    const value = el.getAttribute(attr);
                    if (value) values.push(value);
                }
            }
            for (const script of document.querySelectorAll('script')) {
                const body = script.textContent || '';
                const matches = body.match(/https?:[^"'\\s<>]+(?:m3u8|youtube\.com\/embed\/[^"'\\s<>]+)/gi) || [];
                values.push(...matches);
            }
            return values;
        });
        for (const value of media) {
            try {
                const u = new URL(value, articleUrl);
                if (u.protocol !== 'https:') continue;
                if (/\.m3u8(?:$|[?#])/i.test(u.href) && isOfficialHost(u.hostname)) addHls(u.href);
                const youtube = canonicalYoutubeEmbed(u.href, articleUrl);
                if (youtube) return youtube;
                if (isOfficialHost(u.hostname) && (
                    u.hostname.endsWith('snrtnews.com') || u.hostname.endsWith('snrt.ma') || u.hostname.endsWith('snrtlive.ma')
                )) {
                    if (u.pathname.includes('/embed/') || u.pathname.includes('/player/')) return u.href;
                }
            } catch {}
        }
        // Some SNRT players create the YouTube iframe dynamically; inspect child frames too.
        for (const frame of page.frames()) {
            const youtube = canonicalYoutubeEmbed(frame.url(), articleUrl);
            if (youtube) youtubeEmbeds.add(youtube);
        }
        if (youtubeEmbeds.size) return [...youtubeEmbeds][0];
        if (hls.size) return [...hls][0];
        return null;
    } finally {
        page.off('request', onRequest);
    }
}

function canonicalYoutube(raw) {
    try {
        const u = new URL(raw);
        const host = u.hostname.toLowerCase();
        if (host === 'youtu.be') return 'https://www.youtube.com/embed/' + u.pathname.split('/').filter(Boolean)[0];
        if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtube-nocookie.com' || host.endsWith('.youtube-nocookie.com')) {
            if (u.pathname.startsWith('/embed/')) return u.href;
            const id = u.searchParams.get('v') || u.pathname.match(/^\/live\/([^/]+)/)?.[1];
            if (id) return 'https://www.youtube.com/embed/' + id;
        }
    } catch {}
    return null;
}

async function main() {
    if (!TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN.');
    console.log('SNRT Botola Pro stream bot started. Official SNRTnews/Arryadia player only.');

    const cleanup = await api('/api/bot/clear-botola-clean-player-streams', {method:'POST', body:'{}'});
    console.log('Legacy Clean Player URLs cleared from Botola Pro fixtures: ' + (cleanup.cleared || 0));

    const {matches = []} = await api('/api/bot/botola-stream-candidates');
    console.log('Botola Pro FootLive matches in search window: ' + matches.length);
    if (!matches.length) return;

    const browser = await require('puppeteer').launch({
        headless:true,
        args:['--no-sandbox','--disable-setuid-sandbox','--disable-dev-shm-usage']
    });
    try {
        const page = await browser.newPage();
        page.setDefaultNavigationTimeout(60000);
        const articles = await collectSnrtArticles(page);
        console.log('Official SNRT live article links found: ' + articles.length);
        let saved = 0;

        for (const match of matches) {
            const label = match.home_team_name + ' vs ' + match.away_team_name;
            const kickoff = Date.parse(match.starts_at || '');
            if (!Number.isFinite(kickoff)) continue;
            const age = Date.now() - kickoff;
            if (age < -90*60*1000 || age > 4*60*60*1000) continue;

            const possible = articles
                .filter(article => teamMatches(match.home_team_name, article.text) && teamMatches(match.away_team_name, article.text))
                .sort((a,b) => a.url.length - b.url.length);
            if (!possible.length) {
                console.log('No matching SNRT live article: ' + label);
                continue;
            }

            let streamUrl = null;
            let sourcePage = null;
            for (const article of possible.slice(0,3)) {
                streamUrl = await extractOfficialPlayer(page, article.url);
                if (streamUrl) { sourcePage = article.url; break; }
            }
            if (!streamUrl) {
                console.log('SNRT article found, but no public official embed/HLS URL is exposed yet: ' + label);
                continue;
            }

            if (match.stream_url === streamUrl) {
                console.log('Official SNRT stream already saved: ' + label);
                continue;
            }

            const result = await api('/api/bot/save-botola-snrt-stream', {
                method:'POST',
                body:JSON.stringify({
                    match_game_id:match.match_game_id,
                    stream_url:streamUrl,
                    source_page_url:sourcePage
                })
            });
            saved++;
            console.log('SAVED OFFICIAL SNRT STREAM: ' + label + ' -> MatchGame #' + result.match_game_id);
        }
        console.log('SNRT Botola cycle complete. Official streams saved: ' + saved);
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
