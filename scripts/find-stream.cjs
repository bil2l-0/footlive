
const puppeteer = require('puppeteer');

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

function safeUrl(value) {
    try {
        const u = new URL(value);
        return `${u.origin}${u.pathname}`;
    } catch {
        return 'invalid-url';
    }
}

function isLivePage(value) {
    try {
        const u = new URL(value);
        return /^\/hard\/[^/]+\.html$/i.test(u.pathname);
    } catch {
        return false;
    }
}

function isPlayerUrl(value) {
    try {
        const u = new URL(value);
        const host = u.hostname.toLowerCase();

        const allowedHost =
            host === 'sirtv.info' ||
            host.endsWith('.sirtv.info') ||
            host === 'siiir.online' ||
            host.endsWith('.siiir.online');

        return (
            allowedHost &&
            u.pathname === '/playerv5.php' &&
            u.searchParams.has('match') &&
            u.searchParams.has('key')
        );
    } catch {
        return false;
    }
}

(async () => {
    const matchUrl = process.argv[2];

    if (!matchUrl) {
        console.log(JSON.stringify({ stream_url: null }));
        process.exitCode = 1;
        return;
    }

    let browser;

    try {
        browser = await puppeteer.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage'
            ]
        });

        const page = await browser.newPage();

        console.error('Opening match page...');

        await page.goto(matchUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await sleep(12000);

        // البحث عن Live page داخل Frames
        let liveUrl = page.frames()
            .map(frame => frame.url())
            .find(isLivePage);

        // البحث كذلك داخل iframe elements
        if (!liveUrl) {
            liveUrl = await page.evaluate(() => {
                const frame = [...document.querySelectorAll('iframe')]
                    .find(el => {
                        try {
                            return /^\/hard\/[^/]+\.html$/i.test(
                                new URL(el.src).pathname
                            );
                        } catch {
                            return false;
                        }
                    });

                return frame ? frame.src : null;
            });
        }

        if (!liveUrl || !isLivePage(liveUrl)) {
            console.error('Live page not available yet.');
            console.log(JSON.stringify({ stream_url: null }));
            return;
        }

        console.error('Live page found:', safeUrl(liveUrl));

        // فتح صفحة Live
        await page.goto(liveUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        // إعادة البحث لمدة 15 ثانية
        let playerUrl = null;

        for (let attempt = 0; attempt < 15; attempt++) {

            // البحث داخل Frames المحمّلة
            playerUrl = page.frames()
                .map(frame => frame.url())
                .find(isPlayerUrl);

            if (playerUrl) {
                break;
            }

            // البحث داخل iframe elements
            playerUrl = await page.evaluate(() => {
                const frames = [...document.querySelectorAll('iframe')];

                for (const frame of frames) {
                    try {
                        const url = new URL(frame.src);

                        const host = url.hostname.toLowerCase();

                        const allowedHost =
                            host === 'sirtv.info' ||
                            host.endsWith('.sirtv.info') ||
                            host === 'siiir.online' ||
                            host.endsWith('.siiir.online');

                        if (
                            allowedHost &&
                            url.pathname === '/playerv5.php' &&
                            url.searchParams.has('match') &&
                            url.searchParams.has('key')
                        ) {
                            return url.href;
                        }
                    } catch {}
                }

                return null;
            });

            if (playerUrl && isPlayerUrl(playerUrl)) {
                break;
            }

            playerUrl = null;
            await sleep(1000);
        }

        if (!playerUrl || !isPlayerUrl(playerUrl)) {
            console.error('Player not available yet.');
            console.log(JSON.stringify({ stream_url: null }));
            return;
        }

        console.error('Player URL found:', safeUrl(playerUrl));

        // الرابط النهائي الذي سيُحفظ في FootLive
        console.log(JSON.stringify({
            stream_url: playerUrl
        }));

    } catch (error) {
        console.error('Scraper error:', error.message);

        console.log(JSON.stringify({
            stream_url: null
        }));

    } finally {
        if (browser) {
            await browser.close();
            console.error('Browser closed.');
        }
    }
})();
