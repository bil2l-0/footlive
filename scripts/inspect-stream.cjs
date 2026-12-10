
const puppeteer = require('puppeteer');

(async () => {
    const url = process.argv[2];

    if (!url) {
        console.log('Match URL is required');
        process.exit(1);
    }

    const browser = await puppeteer.launch({ headless: true });

    try {
        const page = await browser.newPage();

        await page.goto(url, {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await new Promise(resolve => setTimeout(resolve, 15000));

        const getPlayerUrl = async () => {
            return await page.evaluate(() => {
                const valid = value => {
                    try {
                        const u = new URL(value);
                        return u.pathname.includes('playerv5.php')
                            && u.searchParams.has('match')
                            && u.searchParams.has('key');
                    } catch {
                        return false;
                    }
                };

                for (const frame of document.querySelectorAll('iframe')) {
                    if (valid(frame.src)) return frame.src;
                }

                const html = document.documentElement.innerHTML;
                const matches = html.match(/https?:\\?\/\\?\/[^"'\\\s<>]+playerv5\.php[^"'\\\s<>]*/ig) || [];

                for (const item of matches) {
                    const value = item.replace(/\\\//g, '/').replace(/&amp;/g, '&');
                    if (valid(value)) return value;
                }

                return null;
            });
        };

        let streamUrl = await getPlayerUrl();

        if (!streamUrl) {
            const frames = page.frames().map(frame => frame.url());

            const hardUrl = frames.find(value =>
                /^https?:\/\/[^/]+\/hard\//i.test(value)
            );

            if (hardUrl) {
                await page.goto(hardUrl, {
                    waitUntil: 'domcontentloaded',
                    timeout: 60000
                });

                await new Promise(resolve => setTimeout(resolve, 10000));

                streamUrl = await getPlayerUrl();
            }

            if (!streamUrl) {
                console.log(JSON.stringify({
                    stream_url: null,
                    detected_frames: frames
                }, null, 2));
                return;
            }
        }

        console.log(JSON.stringify({ stream_url: streamUrl }, null, 2));

    } catch (error) {
        console.error(error.message);
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
