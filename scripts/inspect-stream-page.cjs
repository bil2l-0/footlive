
const puppeteer = require('puppeteer');

function cleanUrl(value) {
    try {
        const url = new URL(value);

        // Hide sensitive keys
        for (const key of ['key', 'token', 'auth', 'secret']) {
            if (url.searchParams.has(key)) {
                url.searchParams.set(key, '[REDACTED]');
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
        console.error('Usage: node scripts/inspect-stream-page.cjs URL');
        process.exitCode = 1;
        return;
    }

    const browser = await puppeteer.launch({
        headless: false,
        args: ['--no-sandbox', '--disable-setuid-sandbox']
    });

    try {
        const page = await browser.newPage();

        const network = [];

        page.on('request', request => {
            const type = request.resourceType();
            const url = request.url();

            if (
                ['document', 'xhr', 'fetch'].includes(type) ||
                /\/hard\/|playerv5|stream|live/i.test(url)
            ) {
                network.push({
                    type,
                    method: request.method(),
                    url: cleanUrl(url)
                });
            }
        });

        page.on('response', response => {
            const url = response.url();

            if (/\/hard\/|playerv5|stream|live|api/i.test(url)) {
                network.push({
                    type: 'RESPONSE',
                    status: response.status(),
                    url: cleanUrl(url)
                });
            }
        });

        console.log('Opening match page:', cleanUrl(targetUrl));

        await page.goto(targetUrl, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        console.log('Waiting 20 seconds...');
        await new Promise(resolve => setTimeout(resolve, 20000));

        const pageData = await page.evaluate(() => ({
            title: document.title,
            links: [...document.querySelectorAll('a[href]')]
                .map(a => a.href),
            frames: [...document.querySelectorAll('iframe')]
                .map(frame => frame.src || frame.getAttribute('data-src')),
            scripts: [...document.querySelectorAll('script[src]')]
                .map(script => script.src),
            resources: performance.getEntriesByType('resource')
                .map(item => item.name)
        }));

        console.log('\n========== PAGE DATA ==========');
        console.log(JSON.stringify({
            title: pageData.title,
            links: pageData.links.map(cleanUrl),
            frames: pageData.frames.map(cleanUrl),
            scripts: pageData.scripts.map(cleanUrl),
            resources: pageData.resources
                .filter(url => /hard|live|stream|match|api|ajax/i.test(url))
                .map(cleanUrl)
        }, null, 2));

        console.log('\n========== NETWORK REQUESTS ==========');
        console.log(JSON.stringify(network, null, 2));

    } catch (error) {
        console.error('Inspection error:', error.message);
    } finally {
        await browser.close();
    }
})();
