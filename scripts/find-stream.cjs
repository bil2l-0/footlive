
const puppeteer = require('puppeteer');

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
            console.log(JSON.stringify({ stream_url: null }));
            return;
        }

        await page.goto(hardUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await new Promise(resolve => setTimeout(resolve, 10000));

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

        console.log(JSON.stringify({ stream_url: streamUrl }));

    } finally {
        await browser.close();
    }
})();
