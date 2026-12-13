
const puppeteer = require('puppeteer');

function safeUrl(value) {
    try {
        const url = new URL(value);

        if (url.pathname.includes('playerv5.php')) {
            if (url.searchParams.has('key')) {
                url.searchParams.set('key', '[REDACTED]');
            }
        }

        return url.toString();
    } catch {
        return value;
    }
}

(async () => {
    const targetUrl = process.argv[2];

    if (!targetUrl) {
        console.log('Please provide a match URL');
        process.exit(1);
    }

    const browser = await puppeteer.launch({
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox']
    });

    try {
        const page = await browser.newPage();

        await page.goto(targetUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        console.log('Waiting for iframe...');

        const found = new Map();

        for (let i = 0; i < 30; i++) {
            for (const frame of page.frames()) {
                try {
                    const urls = await frame.evaluate(() => {
                        return [
                            ...document.querySelectorAll(
                                'iframe[src], iframe[data-src]'
                            )
                        ].map(el =>
                            el.getAttribute('src') ||
                            el.getAttribute('data-src')
                        ).filter(Boolean);
                    });

                    for (const url of urls) {
                        found.set(url, {
                            frame: safeUrl(frame.url()),
                            iframe: safeUrl(url)
                        });
                    }
                } catch {}
            }

            if ([...found.keys()].some(url =>
                /playerv5\.php/i.test(url)
            )) {
                break;
            }

            await new Promise(resolve => setTimeout(resolve, 1000));
        }

        console.log(JSON.stringify({
            page: safeUrl(page.url()),
            title: await page.title(),
            frames: page.frames().map(f => safeUrl(f.url())),
            iframes: [...found.values()]
        }, null, 2));

    } catch (error) {
        console.log('Error:', error.message);
    } finally {
        await browser.close();
    }
})();
