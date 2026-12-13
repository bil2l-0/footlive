
const puppeteer = require('puppeteer');

(async () => {
    const browser = await puppeteer.launch({
        headless: false,
        executablePath: 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        args: ['--no-sandbox']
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
                .map(card => ({
                    text: card.innerText,
                    html: card.outerHTML.slice(0, 6000)
                }))
                .slice(0, 5);
        });

        console.log(JSON.stringify(cards, null, 2));

    } finally {
        await browser.close();
    }
})();
