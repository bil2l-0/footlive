
const puppeteer = require('puppeteer');

function safeUrl(value) {
    try {
        const u = new URL(value);
        return `${u.origin}${u.pathname}`;
    } catch {
        return 'invalid-url';
    }
}

(async () => {
    const url = process.argv[2];

    if (!url) {
        console.error('Missing match URL');
        process.exit(1);
    }

    const browser = await puppeteer.launch({
        headless: true,
        args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage'
        ]
    });

    try {
        const page = await browser.newPage();

        console.error('Opening match page...');

        await page.goto(url, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await new Promise(resolve => setTimeout(resolve, 12000));

        let hardUrl = page.frames()
            .map(frame => frame.url())
            .find(value => /^https?:\/\/[^/]+\/hard\//i.test(value));

        if (!hardUrl) {
            hardUrl = await page.evaluate(() => {
                const frame = [...document.querySelectorAll('iframe')]
                    .find(el => /\/hard\//i.test(el.src));

                return frame ? frame.src : null;
            });
        }

        if (!hardUrl) {
            console.error('DEBUG: No /hard/ frame found.');

            console.error(
                'DEBUG: Frames:',
                page.frames().map(frame => safeUrl(frame.url()))
            );

            console.error(
                'DEBUG: Iframes:',
                await page.evaluate(() =>
                    [...document.querySelectorAll('iframe')]
                        .map(frame => {
                            try {
                                const u = new URL(frame.src);
                                return u.origin + u.pathname;
                            } catch {
                                return 'invalid-url';
                            }
                        })
                )
            );

            console.log(JSON.stringify({ stream_url: null }));
            return;
        }

        console.error('DEBUG: Hard frame found:', safeUrl(hardUrl));

        await page.goto(hardUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await new Promise(resolve => setTimeout(resolve, 10000));

        const iframeUrls = await page.evaluate(() =>
            [...document.querySelectorAll('iframe')]
                .map(frame => {
                    try {
                        const u = new URL(frame.src);
                        return u.origin + u.pathname;
                    } catch {
                        return 'invalid-url';
                    }
                })
        );

        console.error('DEBUG: Hard page iframes:', iframeUrls);

        const streamUrl = await page.evaluate(() => {
            const frames = [...document.querySelectorAll('iframe')];

            for (const frame of frames) {
                try {
                    const u = new URL(frame.src);

                    if (
                        u.pathname.includes('playerv5.php') &&
                        u.searchParams.has('match') &&
                        u.searchParams.has('key')
                    ) {
                        return u.href;
                    }
                } catch {}
            }

            return null;
        });

        console.error(
            streamUrl
                ? 'DEBUG: Player URL found.'
                : 'DEBUG: Player URL not found.'
        );

        console.log(JSON.stringify({ stream_url: streamUrl }));

    } finally {
        await browser.close();
    }
})();
