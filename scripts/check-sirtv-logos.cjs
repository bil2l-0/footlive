
const puppeteer = require('puppeteer');

(async () => {
    const browser = await puppeteer.launch({
        headless: false,
        args: ['--no-sandbox', '--disable-setuid-sandbox']
    });

    try {
        const page = await browser.newPage();

        await page.goto('https://tvsiir.co/?d=today', {
            waitUntil: 'domcontentloaded',
            timeout: 60000
        });

        await new Promise(resolve => setTimeout(resolve, 5000));

        const cards = await page.evaluate(() => {
            return [...document.querySelectorAll('.AY_Match')]
                .slice(0, 15)
                .map(card => ({
                    id: card.id,
                    teams: [...card.querySelectorAll('.TM_Name')]
                        .map(el => el.innerText.trim()),
                    logos: [...card.querySelectorAll('.TM_Logo img')]
                        .map(img => ({
                            src: img.currentSrc || img.src,
                            dataSrc: img.getAttribute('data-src'),
                            alt: img.alt
                        }))
                }));
        });

        console.log(JSON.stringify(cards, null, 2));

    } catch (error) {
        console.error(error.message);
    } finally {
        await browser.close();
    }
})();
