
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

function parseNames(value) {
    try {
        const parsed = JSON.parse(value);
        if (Array.isArray(parsed)) {
            return parsed.map(String).filter(Boolean);
        }
    } catch {}

    return [String(value || '')].filter(Boolean);
}

// Known club-name variants used by SirTV and automatic translations.
// Keep aliases additive so existing matching behaviour remains unchanged.
function expandTeamAliases(names) {
    const groups = [
        [
            'usmalger', 'usmdalger', 'usmalgiers',
            'اتحادالجزائر', 'اتحادالعاصمة', 'اتحادالجزائرالعاصمة',
            'اتحادالعاصمه'
        ],
        [
            'mcalger', 'mouloudiaclubdalger', 'mouloudiaalger',
            'مولوديةالجزائر', 'مولوديةالعاصمة', 'مولوديةالجزائرالعاصمة'
        ]
    ];

    const expanded = new Set(names.map(normalizeText).filter(Boolean));

    for (const group of groups) {
        if (group.some(alias => expanded.has(normalizeText(alias)))) {
            for (const alias of group) expanded.add(normalizeText(alias));
        }
    }

    return [...expanded];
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

function isAllowedPlayer(value, base) {
    try {
        const u = new URL(value, base);
        const host = u.hostname.toLowerCase();

        const allowedHost =
            host === 'sirtv.info' ||
            host.endsWith('.sirtv.info') ||
            host === 'siiir.online' ||
            host.endsWith('.siiir.online') ||
            host === 'sirtv.top' ||
            host.endsWith('.sirtv.top');

        const matchId = u.searchParams.get('match');
        const isLegacyPlayer = /^\/playerv5\.php$/i.test(u.pathname);
        const isHardPlayer = /^\/hard\/[a-z0-9_-]+\.html$/i.test(u.pathname);

        return allowedHost &&
            Boolean(matchId && /^\d+$/.test(matchId)) &&
            (
                (isLegacyPlayer && Boolean(u.searchParams.get('key'))) ||
                isHardPlayer
            );
    } catch {
        return false;
    }
}

// البحث بالشعارات أولاً، ثم بالأسماء مع احترام ترتيب الفريقين.
async function findMatchLink(
    page,
    homeNames,
    awayNames,
    homeLogo,
    awayLogo
) {
    const home = expandTeamAliases(homeNames);
    const away = expandTeamAliases(awayNames);

    return page.evaluate(({ home, away, homeLogo, awayLogo }) => {

        function normalize(value) {
            return String(value || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
                .replace(/[^\p{L}\p{N}]/gu, '');
        }

        // استخراج معلومات الشعار من اسم الصورة.
        function getLogoInfo(value) {
            try {
                if (!value) return null;

                const url = new URL(value, location.href);

                const filename = decodeURIComponent(
                    url.pathname.split('/').pop() || ''
                );

                const clean = filename
                    .replace(/\.[^.]+$/, '')
                    .replace(/-\d+$/, '');

                const decoded = clean.split('-')
                    .filter(part =>
                        /^[0-9a-f]+$/i.test(part) &&
                        part.length >= 4 &&
                        part.length % 2 === 0
                    )
                    .map(part => {
                        try {
                            let encoded = '';

                            for (let i = 0; i < part.length; i += 2) {
                                encoded += '%' + part.slice(i, i + 2);
                            }

                            return decodeURIComponent(encoded);
                        } catch {
                            return '';
                        }
                    })
                    .filter(text =>
                        text &&
                        !text.includes('\uFFFD') &&
                        /[\u0600-\u06FF]/.test(text)
                    );

                return {
                    key: clean.toLowerCase(),
                    decoded: normalize(decoded.join(' '))
                };

            } catch {
                return null;
            }
        }

        // مقارنة شعار FootLive بشعار SirTV.
        function sameLogo(sourceLogo, cardLogo) {
            const source = getLogoInfo(sourceLogo);
            const card = getLogoInfo(cardLogo);

            if (!source || !card) return false;

            if (source.key && source.key === card.key) {
                return true;
            }

            return Boolean(
                source.decoded &&
                card.decoded &&
                source.decoded === card.decoded
            );
        }

        // مقارنة الأسماء.
        function matchesName(names, cardNames) {
            return names.some(name => {
                if (!name || name.length < 3) return false;

                return cardNames.some(cardName => {
                    if (!cardName || cardName.length < 3) return false;

                    return name === cardName ||
                        name.includes(cardName) ||
                        cardName.includes(name);
                });
            });
        }

        // The first anchor in a SirTV card may be a team/logo link.
        // Select the actual fixture link using the same rules as the importer.
        function getMatchHref(card) {
            const allowedHosts = [
                'tvsiir.co',
                'www.tvsiir.co',
                'tvsiiir.co',
                'www.tvsiiir.co',
                'siiiir.kora-live.app',
                'n2.sirtv.info'
            ];

            for (const anchor of card.querySelectorAll('a[href]')) {
                try {
                    const url = new URL(anchor.href, location.href);
                    const host = url.hostname.toLowerCase();
                    const path = url.pathname.toLowerCase();
                    const pathSegments = path.split('/').filter(Boolean);
                    const queryMatchId =
                        url.searchParams.get('m') ||
                        url.searchParams.get('match') ||
                        url.searchParams.get('fixture');
                    const isMatchLink =
                        pathSegments.some(segment =>
                            ['match', 'matches', 'game', 'fixture'].includes(segment)
                        ) ||
                        Boolean(queryMatchId && /^[0-9]+$/.test(queryMatchId));

                    const approvedHost =
                        allowedHosts.includes(host) ||
                        host === 'sirtv.info' ||
                        host.endsWith('.sirtv.info');

                    if (url.protocol === 'https:' && approvedHost && isMatchLink) {
                        return url.href;
                    }
                } catch {}
            }

            return null;
        }

        const cards = [
            ...document.querySelectorAll('.AY_Match')
        ];

        // المرحلة الأولى: مطابقة شعاري الفريقين.
        if (homeLogo && awayLogo) {

            const logoCard = cards.find(card => {
                const images = [
                    ...card.querySelectorAll('.TM_Logo img')
                ];

                if (images.length < 2) return false;

                const urls = images.map(img =>
                    img.currentSrc ||
                    img.src ||
                    img.getAttribute('data-src') ||
                    img.getAttribute('src') ||
                    ''
                );

                const directOrder =
                    sameLogo(homeLogo, urls[0]) &&
                    sameLogo(awayLogo, urls[1]);

                const reverseOrder =
                    sameLogo(homeLogo, urls[1]) &&
                    sameLogo(awayLogo, urls[0]);

                return directOrder || reverseOrder;
            });

            if (logoCard) {
                return {
                    id: logoCard.id || null,
                    text: (logoCard.innerText || '').trim(),
                    href: getMatchHref(logoCard),
                    match_method: 'logo'
                };
            }
        }

        // المرحلة الثانية: مطابقة أسماء الفريقين.
        const nameCard = cards.find(card => {

            const teamElements = [
                ...card.querySelectorAll('.TM_Name')
            ];

            if (teamElements.length < 2) return false;

            const teamNames = teamElements.slice(0, 2).map(el => {

                const values = [
                    normalize(el.innerText || '')
                ];

                const image = el.closest('.TM')
                    ?.querySelector('.TM_Logo img');

                if (image) {
                    values.push(normalize(image.alt || ''));

                    const info = getLogoInfo(
                        image.currentSrc ||
                        image.src ||
                        image.getAttribute('data-src') ||
                        image.getAttribute('src') ||
                        ''
                    );

                    if (info?.decoded) {
                        values.push(info.decoded);
                    }
                }

                return [...new Set(values.filter(Boolean))];
            });

            // الفريق الأول ضد الثاني.
            const direct =
                matchesName(home, teamNames[0]) &&
                matchesName(away, teamNames[1]);

            // أو الفريق الثاني ضد الأول.
            const reverse =
                matchesName(home, teamNames[1]) &&
                matchesName(away, teamNames[0]);

            return direct || reverse;
        });

        if (!nameCard) return null;

        return {
            id: nameCard.id || null,
            text: (nameCard.innerText || '').trim(),
            href: getMatchHref(nameCard),
            match_method: 'name'
        };

    }, {
        home,
        away,
        homeLogo: homeLogo || '',
        awayLogo: awayLogo || ''
    });
}

// اكتشاف صفحة LIVE داخل صفحة المباراة.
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
                    if (script.textContent) {
                        urls.push(script.textContent);
                    }

                    if (script.src) {
                        urls.push(script.src);
                    }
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

// استخراج رابط player من iframe أو browser frame.
async function findPlayer(page) {
    await sleep(5000);

    const iframeUrls = await page.evaluate(() => {
        return [...document.querySelectorAll('iframe')]
            .map(frame =>
                frame.getAttribute('src') ||
                frame.getAttribute('data-src') ||
                ''
            )
            .filter(Boolean);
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

    const homeNames = parseNames(process.argv[3]);

    const awayNames = parseNames(process.argv[4]);

    const homeLogo = process.argv[5] || '';

    const awayLogo = process.argv[6] || '';

    if (!listUrl || !homeNames.length || !awayNames.length) {
        console.error(
            'Usage: node find-stream.cjs LIST_URL HOME_NAMES_JSON AWAY_NAMES_JSON HOME_LOGO AWAY_LOGO'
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

        const pageDiagnostics = await page.evaluate(() => ({
            title: document.title,
            url: location.href,
            readyState: document.readyState,
            bodyText: (document.body?.innerText || '').slice(0, 5000),
            ayMatchCount: document.querySelectorAll('.AY_Match').length,
            tmNameCount: document.querySelectorAll('.TM_Name').length,
            sampleClasses: [...document.querySelectorAll('[class]')]
                .slice(0, 120)
                .map(el => String(el.className || '').toString().slice(0, 120)),
            sampleLinks: [...document.querySelectorAll('a[href]')]
                .slice(0, 30)
                .map(a => ({ text: (a.innerText || '').trim().slice(0, 100), href: a.href }))
        }));
        console.error('SIRTV PAGE DIAGNOSTICS:', JSON.stringify(pageDiagnostics));

        console.error(
            `Searching: ${homeNames.join(' / ')} vs ${awayNames.join(' / ')}`
        );

        console.error(
            `Home logo provided: ${homeLogo ? 'Yes' : 'No'}`
        );

        console.error(
            `Away logo provided: ${awayLogo ? 'Yes' : 'No'}`
        );

        let match = null;

        while (Date.now() < deadline && !match) {

            match = await findMatchLink(
                page,
                homeNames,
                awayNames,
                homeLogo,
                awayLogo
            );

            if (!match) {
                console.error('Match not found yet...');
                await sleep(2000);
            }
        }

        if (!match) {

            console.error('Match not found on SirTV list.');

            console.log(JSON.stringify({
                match_found: false,
                stream_url: null,
                live_page_url: null,
                match_url: null,
                match_method: null
            }));

            return;
        }

        console.error('Match card found:', match.id);

        console.error('Match method:', match.match_method);

        console.error('Match text:', match.text);

        if (!match.href) {

            console.error('Match found but match link is missing.');

            console.log(JSON.stringify({
                match_found: true,
                stream_url: null,
                live_page_url: null,
                match_url: null,
                match_method: match.match_method
            }));

            return;
        }

        console.error('Opening match page:', safeUrl(match.href));

        await page.goto(match.href, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await sleep(3000);

        while (Date.now() < deadline) {

            let liveUrl = await inspectPage(page);

            liveUrl = liveUrl || detectedLiveUrl;

            if (liveUrl && isLivePage(liveUrl)) {

                console.error('LIVE page found:', safeUrl(liveUrl));

                await page.goto(liveUrl, {
                    waitUntil: 'domcontentloaded',
                    timeout: 30000
                });

                const streamUrl = await findPlayer(page);

                if (streamUrl) {

                    console.error('Player URL found.');

                    console.log(JSON.stringify({
                        match_found: true,
                        stream_url: streamUrl,
                        live_page_url: liveUrl,
                        match_url: match.href,
                        match_method: match.match_method
                    }));

                    return;
                }

                console.error('Player iframe not ready yet.');

                console.log(JSON.stringify({
                    match_found: true,
                    stream_url: null,
                    live_page_url: liveUrl,
                    match_url: match.href,
                    match_method: match.match_method
                }));

                return;
            }

            console.error('Waiting for LIVE page...');

            await sleep(2000);
        }

        console.error('LIVE page not found before timeout.');

        console.log(JSON.stringify({
            match_found: true,
            stream_url: null,
            live_page_url: null,
            match_url: match.href,
            match_method: match.match_method
        }));

    } catch (error) {

        console.error('Scraper error:', error.message);

        console.log(JSON.stringify({
            match_found: null,
            stream_url: null,
            live_page_url: null,
            match_url: null,
            match_method: null
        }));

    } finally {

        if (browser) {
            await browser.close();
            console.error('Browser closed.');
        }
    }

})();
