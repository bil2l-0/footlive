const puppeteer = require('puppeteer');

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

function normalizeText(value) {
    return String(value || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

function isLivePage(value) {
    try {
        const u = new URL(value);
        return /^\/hard\/[^/]+\.html$/i.test(u.pathname);
    } catch {
        return false;
    }
}

function safeUrl(value) {
    try {
        const u = new URL(value);
        return `${u.origin}${u.pathname}`;
    } catch {
        return 'invalid-url';
    }
}

function normalizeUrl(value, base) {
    try {
        const url = new URL(value, base);
        return isLivePage(url.href) ? url.href : null;
    } catch {
        return null;
    }
}

// قبول رابط مشغل SirTV فقط
function isAllowedPlayer(value, base) {
    try {
        const u = new URL(value, base);
        const host = u.hostname.toLowerCase();

        const allowedHost =
            host === 'sirtv.info' ||
            host.endsWith('.sirtv.info') ||
            host === 'siiir.online' ||
            host.endsWith('.siiir.online');

        return allowedHost &&
            /^\/playerv5\.php$/i.test(u.pathname) &&
            Boolean(u.searchParams.get('match')) &&
            Boolean(u.searchParams.get('key'));
    } catch {
        return false;
    }
}

// البحث باستعمال أسماء الفرق الأصلية من Laravel
async function findMatchLink(page, homeName, awayName) {
    const home = normalizeText(homeName);
    const away = normalizeText(awayName);

    return page.evaluate(({ home, away }) => {
        function normalize(value) {
            return String(value || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
                .replace(/[^\p{L}\p{N}]/gu, '');
        }

        const cards = [...document.querySelectorAll('.AY_Match')];

        const card = cards.find(element => {
            const names = [
                ...element.querySelectorAll('.TM_Name')
            ].map(el => normalize(el.innerText || ''));

            // احتياطاً نستعمل alt ديال صور الفرق كذلك
            const imageNames = [
                ...element.querySelectorAll('.TM_Logo img')
            ].map(img => normalize(img.alt || ''));

            const allNames = [...names, ...imageNames];

            const hasHome = allNames.some(name =>
                name && (name.includes(home) || home.includes(name))
            );

            const hasAway = allNames.some(name =>
                name && (name.includes(away) || away.includes(name))
            );

            return hasHome && hasAway;
        });

        if (!card) return null;

        return {
            id: card.id || null,
            text: (card.innerText || '').trim(),
            href: card.querySelector('a[href]')?.href || null
        };
    }, { home, away });
}

// اكتشاف صفحة LIVE داخل صفحة المباراة
async function inspectPage(page) {
    for (const frame of page.frames()) {
        try {
            const result = await frame.evaluate(() => {
                const urls = [];

                document.querySelectorAll('*').forEach(el => {
                    for (const attr of [
                        'href',
                        'src',
                        'data-src',
                        'data-href',
                        'data-url',
                        'data-link',
                        'data-iframe'
                    ]) {
                        const value = el.getAttribute(attr);
                        if (value) urls.push(value);
                    }
                });

                document.querySelectorAll('script').forEach(script => {
                    if (script.textContent) urls.push(script.textContent);
                    if (script.src) urls.push(script.src);
                });

                urls.push(document.documentElement.innerHTML);

                return urls;
            });

            for (const item of result) {
                const matches = item.match(
                    /(?:https?:)?\/\/[^"'\\\s<>]+\/hard\/[^"'\\\s<>]+?\.html(?:\?[^"'\\\s<>]*)?|\/hard\/[^"'\\\s<>]+?\.html(?:\?[^"'\\\s<>]*)?/gi
                ) || [];

                for (const match of matches) {
                    const found = normalizeUrl(
                        match.replace(/&amp;/g, '&'),
                        frame.url()
                    );

                    if (found) return found;
                }
            }
        } catch {}
    }

    return null;
}

// استخراج رابط player من iframe أو browser frame
async function findPlayer(page) {
    await sleep(5000);

    const iframeUrls = await page.evaluate(() => {
        return [...document.querySelectorAll('iframe')].map(frame =>
            frame.getAttribute('src') ||
            frame.getAttribute('data-src') ||
            ''
        ).filter(Boolean);
    });

    for (const value of iframeUrls) {
        if (isAllowedPlayer(value, page.url())) {
            return new URL(value, page.url()).href;
        }
    }

    for (const frame of page.frames()) {
        const frameUrl = frame.url();

        if (isAllowedPlayer(frameUrl, page.url())) {
            return frameUrl;
        }
    }

    return null;
}

(async () => {
    const listUrl = process.argv[2];
    const homeName = process.argv[3];
    const awayName = process.argv[4];

    if (!listUrl || !homeName || !awayName) {
        console.error(
            'Usage: node find-stream.cjs LIST_URL HOME_TEAM_SOURCE_NAME AWAY_TEAM_SOURCE_NAME'
        );
        process.exitCode = 1;
        return;
    }

    let browser;

    try {
        const deadline = Date.now() + 100000;
        let detectedLiveUrl = null;

        browser = await puppeteer.launch({
            headless: process.env.CI ? true : false,

            ...(process.platform === 'win32' ? {
                executablePath:
                    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
            } : {}),

            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage'
            ]
        });

        const page = await browser.newPage();

        page.setDefaultNavigationTimeout(30000);

        await page.setViewport({
            width: 1366,
            height: 768
        });

        await page.setUserAgent(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36'
        );

        // مراقبة ظهور رابط LIVE
        page.on('request', request => {
            const found = normalizeUrl(request.url(), page.url());

            if (found) detectedLiveUrl = found;
        });

        page.on('response', response => {
            const found = normalizeUrl(response.url(), page.url());

            if (found) detectedLiveUrl = found;
        });

        console.error('Opening matches list...');

        await page.goto(listUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await sleep(4000);

        console.error(`Searching: ${homeName} vs ${awayName}`);

        // المرحلة 1: العثور على المباراة
        let match = null;

        while (Date.now() < deadline && !match) {
            match = await findMatchLink(page, homeName, awayName);

            if (!match) {
                console.error('Match not found yet...');
                await sleep(2000);
            }
        }

        if (!match || !match.href) {
            console.error('Match link not found.');

            console.log(JSON.stringify({
                stream_url: null,
                live_page_url: null,
                match_url: null
            }));

            return;
        }

        console.error('Match card found:', match.id);
        console.error('Match text:', match.text);
        console.error('Opening match page:', safeUrl(match.href));

        // المرحلة 2: الدخول لصفحة المباراة
        await page.goto(match.href, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await sleep(3000);

        // المرحلة 3: انتظار صفحة LIVE
        while (Date.now() < deadline) {
            let liveUrl = await inspectPage(page);

            liveUrl = liveUrl || detectedLiveUrl;

            if (liveUrl && isLivePage(liveUrl)) {
                console.error('LIVE page found:', safeUrl(liveUrl));

                await page.goto(liveUrl, {
                    waitUntil: 'domcontentloaded',
                    timeout: 30000
                });

                // المرحلة 4: استخراج رابط player
                const streamUrl = await findPlayer(page);

                if (streamUrl) {
                    console.error('Player URL found.');

                    // الرابط الكامل يخرج للبرنامج الرئيسي فقط
                    console.log(JSON.stringify({
                        stream_url: streamUrl,
                        live_page_url: liveUrl,
                        match_url: match.href
                    }));

                    return;
                }

                console.error('Player iframe not ready yet.');

                console.log(JSON.stringify({
                    stream_url: null,
                    live_page_url: liveUrl,
                    match_url: match.href
                }));

                return;
            }

            console.error('Waiting for LIVE page...');
            await sleep(2000);
        }

        console.error('LIVE page not found before timeout.');

        console.log(JSON.stringify({
            stream_url: null,
            live_page_url: null,
            match_url: match.href
        }));

    } catch (error) {
        console.error('Scraper error:', error.message);

        console.log(JSON.stringify({
            stream_url: null,
            live_page_url: null,
            match_url: null
        }));

    } finally {
        if (browser) {
            await browser.close();
            console.error('Browser closed.');
        }
    }
})();