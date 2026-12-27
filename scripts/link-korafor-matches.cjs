const puppeteer = require('puppeteer');

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const LIST_URLS = ['https://tvsiiir.co/today-matches/', 'https://tvsiiir.co/tomorrow-matches/'];
const LIST_URL = LIST_URLS[0];
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;

function cardsFromHtml(html) {
    const cheerio = require('cheerio');
    const $ = cheerio.load(html);
    return $('.AY_Match').map((_, card) => {
        const teams = $(card).find('.TM_Name').slice(0, 2).map((_, el) => $(el).text().trim()).get();
        const images = $(card).find('.TM_Logo img').slice(0, 2).map((_, img) =>
            $(img).attr('src') || $(img).attr('data-src') || ''
        ).get();
        let id = null;
        $(card).find('a[href]').each((_, link) => {
            if (id) return;
            try {
                const u = new URL($(link).attr('href'), LIST_URL);
                const candidate = u.searchParams.get('m') || u.searchParams.get('match');
                if (candidate && /^\d+$/.test(candidate)) id = Number(candidate);
            } catch {}
        });
        return {id, teams, images, text:$(card).text().trim()};
    }).get().filter(card => card.id && card.teams.length === 2);
}

async function fetchCardsDirectly() {
    const allCards = [];
    for (const url of LIST_URLS) {
        const response = await fetch(url, {
            headers: {'User-Agent':'Mozilla/5.0 (compatible; FootLiveBot/1.0)', 'Accept':'text/html'},
            signal: AbortSignal.timeout(30000)
        });
        if (!response.ok) throw new Error('SirTV HTML fallback HTTP ' + response.status + ' from ' + url);
        allCards.push(...cardsFromHtml(await response.text()));
    }
    return [...new Map(allCards.map(card => [card.id, card])).values()];
}

function normalize(value) {
    return String(value || '').toLowerCase().normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

function decodeLogoName(value) {
    try {
        const u = new URL(value);
        const file = decodeURIComponent(u.pathname.split('/').pop() || '')
            .replace(/\.[^.]+$/, '').replace(/-\d+$/, '');
        const chunks = file.split('-').filter(x => /^[0-9a-f]+$/i.test(x) && x.length >= 4 && x.length % 2 === 0);
        return normalize(chunks.map(x => Buffer.from(x, 'hex').toString('utf8'))
            .filter(x => !x.includes('\uFFFD') && /[\u0600-\u06FF]/.test(x)).join(' '));
    } catch { return ''; }
}

async function namesFor(name, logo) {
    const values = [String(name || '').trim(), decodeLogoName(logo)].filter(Boolean);
    if (name) {
        try {
            const u = new URL('https://translate.googleapis.com/translate_a/single');
            for (const [k,v] of Object.entries({client:'gtx',sl:'en',tl:'ar',dt:'t',q:name})) u.searchParams.set(k,v);
            const r = await fetch(u, {signal: AbortSignal.timeout(12000)});
            if (r.ok) {
                const d = await r.json();
                const translated = (d[0] || []).map(x => x?.[0] || '').join('').trim();
                if (translated) values.push(translated);
            }
        } catch {}
    }
    return [...new Set(values.map(normalize).filter(x => x.length >= 3))];
}

function nameMatch(names, cardNames) {
    return names.some(a => cardNames.some(b => b && (a === b || a.includes(b) || b.includes(a))));
}

async function api(path, options = {}) {
    const r = await fetch(BASE_URL + path, {
        ...options,
        headers: {Authorization: 'Bearer ' + TOKEN, Accept:'application/json', 'Content-Type':'application/json', ...(options.headers || {})}
    });
    const body = await r.text();
    let data;
    try { data = JSON.parse(body); } catch { throw new Error('Invalid API response ' + r.status + ': ' + body.slice(0,200)); }
    if (!r.ok) throw new Error('API ' + r.status + ': ' + (data.message || body.slice(0,200)));
    return data;
}

(async () => {
    if (!TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN');
    const {matches = []} = await api('/api/bot/korafor-candidates');
    console.log('LIVE FootLive matches for KoraFor linking:', matches.length);
    if (!matches.length) return;

    const browser = await puppeteer.launch({headless:true, args:['--no-sandbox','--disable-setuid-sandbox','--disable-dev-shm-usage']});
    try {
        const page = await browser.newPage();
        page.setDefaultNavigationTimeout(60000);

        for (const listUrl of LIST_URLS) {
            try {
                await page.goto(listUrl, {waitUntil:'domcontentloaded', timeout:60000});
                await new Promise(resolve => setTimeout(resolve, 2500));
                const pageCards = await page.evaluate(() => [...document.querySelectorAll('.AY_Match')].map(card => {
                    const teams = [...card.querySelectorAll('.TM_Name')].slice(0,2).map(x => (x.innerText || '').trim());
                    const images = [...card.querySelectorAll('.TM_Logo img')].slice(0,2).map(img => img.currentSrc || img.src || img.getAttribute('data-src') || '');
                    const links = [...card.querySelectorAll('a[href]')].map(a => a.href);
                    let id = null;
                    for (const href of links) {
                        try {
                            const u = new URL(href, location.href);
                            const candidate = u.searchParams.get('m') || u.searchParams.get('match');
                            if (candidate && /^\\d+$/.test(candidate)) { id = Number(candidate); break; }
                        } catch {}
                    }
                    // Some SirTV pages expose the fixture ID on the card itself,
                    // even when the anchor URL has no ?match= parameter.
                    if (!id) {
                        const raw = [card.id, card.getAttribute('data-id'), card.getAttribute('data-match')]
                            .find(value => value && /(?:^m-)?\\d+$/.test(value));
                        if (raw) id = Number(String(raw).replace(/^m-/, ''));
                    }
                    return {id, teams, images, text:(card.innerText || '').trim()};
                })).filter(x => x.id && x.teams.length === 2);
                cards.push(...pageCards);
                console.log('SirTV fixture cards:', listUrl, pageCards.length);
            } catch (error) {
                console.warn('Could not read SirTV page', listUrl, error.message);
            }
        }
        cards = [...new Map(cards.map(card => [card.id, card])).values()];
        if (!cards.length) {
            try {
                cards = await fetchCardsDirectly();
                console.log('SirTV cards loaded through direct HTML fallback:', cards.length);
            } catch (error) {
                console.warn('Direct SirTV HTML fallback failed:', error.message);
            }
        }
        console.log('SirTV cards with direct KoraFor IDs:', cards.length);

        for (const match of matches) {
            if (match.korafor_match_id) {
                console.log('Already linked:', match.match_game_id, '=>', match.korafor_match_id);
                continue;
            }
            const [homeNames, awayNames] = await Promise.all([
                namesFor(match.home_team_name, match.home_team_logo),
                namesFor(match.away_team_name, match.away_team_logo)
            ]);
            const found = cards.find(card => {
                const cardNames = card.teams.map((n,i) => [...new Set([normalize(n), decodeLogoName(card.images[i])].filter(Boolean))]);
                const direct = nameMatch(homeNames, cardNames[0]) && nameMatch(awayNames, cardNames[1]);
                const reverse = nameMatch(homeNames, cardNames[1]) && nameMatch(awayNames, cardNames[0]);
                return direct || reverse;
            });
            if (!found) {
                console.log('No exact SirTV card match yet:', match.match_game_id, match.home_team_name, 'vs', match.away_team_name);
                continue;
            }
            const saved = await api('/api/bot/save-korafor-id', {
                method:'POST',
                body:JSON.stringify({match_game_id:match.match_game_id, korafor_match_id:found.id})
            });
            console.log('LINKED:', match.home_team_name, 'vs', match.away_team_name,
                'FootLive #' + saved.match_game_id, '=> KoraFor #' + saved.korafor_match_id);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.stack || error.message); process.exit(1); });
