const puppeteer = require('puppeteer');

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const LIST_URLS = ['https://tv-siir.live/today-matches/', 'https://tv-siir.live/tomorrow-matches/', 'https://tvsiiir.co/today-matches/', 'https://tvsiiir.co/tomorrow-matches/'];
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
        const links = $(card).find('a[href]').map((_, link) => new URL($(link).attr('href'), LIST_URL).href).get();
        return {id, teams, images, links, startsAt:$(card).attr('data-start') || $(card).attr('data-date') || '', text:$(card).text().trim()};
    }).get().filter(card => card.teams.length === 2);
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
    return [...new Map(allCards.map(card => [card.id ? 'id:' + card.id : 'teams:' + card.teams.map(normalize).join('|'), card])).values()];
}

// Stable aliases for Moroccan Botola clubs. Sources often mix Arabic,
 // French transliteration, English names and short club abbreviations.
const MOROCCAN_TEAM_ALIASES = {
    'rsberkane': ['renaissancesportivedeberkane','renaissancesportivedeberkane','renaissanceberkane','renaissancesportiveberkane','rsbberkane','berkane','نهضةبركان','النهضةالرياضيةلبركان','rsb'],
    'hassaniaagadir': ['hassaniaunionssportdagadir','hassaniaagadir','husa','husagadir','agadir','حسنيةاكادير','حسنيةأكادير'],
    'difaaeljadida': ['difaaeljadidi','difaaeljadida','difaahassani','difaahassanieljadidi','difaahassanieljadida','dhj','eljadida','الدفاعالحسنيالجديدي','الدفاعالجديدي'],
    'wydadcasablanca': ['wydadathleticclub','wydadcasablanca','wac','الودادالرياضي','الوداد'],
    'raja casablanca': ['rajaclubathletic','rajacasablanca','rca','الرجاءالرياضي','الرجاء'],
    'far rabat': ['asfar','far rabat','association sportiveroyaledesforcesarmees','الجيشالملكي','الجيش'],
    'maghrebfes': ['maghrebdefes','masfes','mas','المغربالفاسي','المغربالفاسي'],
    'codmeknes': ['clubomnisportsdemeknes','codm','الناديالمكناسي','المكناسي'],
    'ittihadtanger': ['ittihadriadhitanger','ittihadtanger','irt','اتحادطنجة','إتحادطنجة'],
    'fus rabat': ['fusderabat','fusrabat','الفتحالرباطي','الفتح'],
    'kawkabmarrakech': ['kawkabathleticclubdemarrakech','kawkabmarrakech','kacm','الكوكبالمراكشي'],
    'uniontouarga': ['uniontouarga','uts','الاتحادالتوركي','الاتحادالتواركي'],
    'renaissancezemamra': ['renaissancezemamra','rcaz','نهضةالزمامرة','الزمامرة'],
    'moghrebtetouan': ['moghrebathleticdetetouan','moghrebtetouan','mat','المغربالتطواني','المغربالتطواني'],
    'widadtemara': ['widadtemara','wst','ودادتمارة','الودادالتماري'],
    'amal tiznit': ['amaltiznit','أملتيزنيت','املتيزنيت'],
    'olympic safi': ['olympicsafi','ocs','olympiqueclubdesafi','أولمبيكآسفي','اولمبيكاسفي'],
    'chababmohammedia': ['chababmohammedia','sccm','شبابالمحمدية'],
    'mouloudiaoujda': ['mouloudiaoujda','mco','مولوديةوجدة'],
    'youssoufiaberrechid': ['youssoufiaberrechid','cayb','يوسفيةبرشيد'],
    'jeunessesportivesoualem': ['jeunessesportivesoualem','jss','شبابالسوالم','الشبابالرياضيالسوالم'],
    'olympic dcheira': ['olympicdcheira','od','أولمبيكالدشيرة','اولمبيكالدشيرة'],
    'kac kenitra': ['kac kenitra','kac','الناديالقنيطري','القنيطري'],
    'chabab atlas khénifra': ['chababatlaskhenifra','caz','شبابأطلسخنيفرة','شباباطلسخنيفرة'],
    'racing casablanca': ['racingcasablanca','racingac','الراسينغ'],
    'union sportive musulmane oujda': ['usmo','unionsportivemusulmaneoujda','الاتحادالاسلاميلوجدة'],
    'raja beni mellal': ['rajabenimellal','rbm','رجاءبنيملال'],
    'ittihad khemisset': ['ittihadzemourikhemisset','izk','اتحادالخميسات'],
    'chabab ben guerir': ['chabab benguerir','cby','شباببنجرير'],
    'rapide oued zem': ['rapideouedzem','rcoz','سريعوادزم'],
    'olympique khouribga': ['olympiqueclubdekhouribga','ock','أولمبيكخريبكة','اولمبيكخريبكة'],
    'stad marocain': ['stademarocain','سم','سطادالمغربي','ستادالمغربي'],
    'alnassr': ['alnassr','alnassrfcriyadh','nassrriyadh','النصر','النصرالرياضي'],
    'alhilal': ['alhilal','alhilalriyadh','hilalriyadh','الهلال','الهلالالرياضي'],
};
const MOROCCAN_ALIAS_LOOKUP = new Map();
for (const [canonical, variants] of Object.entries(MOROCCAN_TEAM_ALIASES)) {
    for (const value of [canonical, ...variants]) MOROCCAN_ALIAS_LOOKUP.set(normalize(value), canonical);
}
function canonicalTeam(value) {
    const n = normalize(value);
    return MOROCCAN_ALIAS_LOOKUP.get(n) || n;
}
function sameTeam(a, b) {
    // Exact canonical identity only. Substring matching linked unrelated clubs.
    const x = canonicalTeam(a), y = canonicalTeam(b);
    return x !== '' && y !== '' && x === y;
}

function sameFixtureTeam(a, b, otherA, otherB) {
    if (sameTeam(a, b)) return true;
    // KoraFor shortens Saudi Al Ahli Jeddah to "الأهلي" on some fixtures.
    // Permit that short form only when the opponent is Neom on both sources.
    const x = normalize(a), y = normalize(b);
    const ahlFull = new Set(['alahlijeddah', 'ahlijeddah']);
    const ahlShort = new Set(['الأهلي', 'الاهلي']);
    const isNeomPair = ['neom', 'نيوم'].includes(normalize(otherA))
        && ['neom', 'نيوم'].includes(normalize(otherB));
    return isNeomPair && ((ahlFull.has(x) && ahlShort.has(y)) || (ahlFull.has(y) && ahlShort.has(x)));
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
    return names.some(a => cardNames.some(b => b && sameTeam(a, b)));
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
        // Collect cards from both browser-rendered pages and direct HTML fallback.
        // This must be initialized before the loop; otherwise the linker crashes
        // at cards.push() and never reaches the KoraFor refresh step.
        let cards = [];

        for (const listUrl of LIST_URLS) {
            try {
                await page.goto(listUrl, {waitUntil:'domcontentloaded', timeout:60000});
                await new Promise(resolve => setTimeout(resolve, 2500));
                const pageCardsRaw = await page.evaluate(() => [...document.querySelectorAll('.AY_Match')].map(card => {
                    const teams = [...card.querySelectorAll('.TM_Name')].slice(0,2).map(x => (x.innerText || '').trim());
                    const images = [...card.querySelectorAll('.TM_Logo img')].slice(0,2).map(img => img.currentSrc || img.src || img.getAttribute('data-src') || '');
                    const links = [...card.querySelectorAll('a[href]')].map(a => a.href);
                    let id = null;
                    for (const href of links) {
                        try {
                            const u = new URL(href, location.href);
                            const candidate = u.searchParams.get('m') || u.searchParams.get('match');
                            if (candidate && /^\d+$/.test(candidate)) { id = Number(candidate); break; }
                        } catch {}
                    }
                    // Do NOT use card.id/data-id/data-match here: those are SirTV's
                    // internal fixture IDs, not KoraFor game IDs. Only a real ?m= or
                    // ?match= parameter can directly identify a KoraFor game.
                    return {id, teams, images, links, startsAt:card.getAttribute('data-start') || card.getAttribute('data-date') || '', text:(card.innerText || '').trim()};
                }));
                const pageCards = pageCardsRaw.filter(x => x.teams.length === 2);
                cards.push(...pageCards);
                console.log('SirTV fixture cards:', listUrl, pageCards.length);
            } catch (error) {
                console.warn('Could not read SirTV page', listUrl, error.message);
            }
        }
        cards = [...new Map(cards.map(card => [card.id ? 'id:' + card.id : 'teams:' + card.teams.map(normalize).join('|'), card])).values()];
        // Always merge direct HTML results, not only when the browser found zero
        // cards. SirTV sometimes renders most fixtures but omits individual Botola
        // cards/IDs from the browser DOM; merging recovers those missing fixtures.
        try {
            const directCards = await fetchCardsDirectly();
            const before = cards.length;
            cards = [...new Map([...cards, ...directCards].map(card => [card.id ? 'id:' + card.id : 'teams:' + card.teams.map(normalize).join('|'), card])).values()];
            console.log('SirTV direct HTML fallback merged:', directCards.length,
                'additional cards:', cards.length - before);
        } catch (error) {
            console.warn('Direct SirTV HTML fallback failed:', error.message);
        }
        console.log('SirTV fixture cards collected (including cards requiring detail-page ID extraction):', cards.length);

        for (const match of matches) {
            const [homeNames, awayNames] = await Promise.all([
                namesFor(match.home_team_name, match.home_team_logo),
                namesFor(match.away_team_name, match.away_team_logo)
            ]);

            // Never trust a stored KoraFor ID indefinitely. Verify the provider's
            // actual home/away names; stale IDs are a common cause of permanent
            // identity-mismatch skips in the updater.
            if (match.korafor_match_id) {
                try {
                    const response = await fetch('https://api.korafor.live/game/' + Number(match.korafor_match_id), {
                        headers: {Accept:'application/json'},
                        signal: AbortSignal.timeout(15000)
                    });
                    if (!response.ok) throw new Error('KoraFor HTTP ' + response.status);
                    const payload = await response.json();
                    const game = payload && payload.game;
                    const providerHome = game?.homeCompetitor?.name || '';
                    const providerAway = game?.awayCompetitor?.name || '';
                    const direct = sameFixtureTeam(match.home_team_name, providerHome, match.away_team_name, providerAway)
                        && sameFixtureTeam(match.away_team_name, providerAway, match.home_team_name, providerHome);
                    const reverse = sameFixtureTeam(match.home_team_name, providerAway, match.away_team_name, providerHome)
                        && sameFixtureTeam(match.away_team_name, providerHome, match.home_team_name, providerAway);
                    if (direct || reverse) {
                        await api('/api/bot/save-korafor-id', {
                            method:'POST',
                            body:JSON.stringify({
                                match_game_id:match.match_game_id,
                                korafor_match_id:Number(match.korafor_match_id),
                                korafor_reversed:!!reverse
                            })
                        });
                        console.log('Verified existing KoraFor link:', match.match_game_id, '=>', match.korafor_match_id,
                            reverse ? '(provider order reversed)' : '(provider order direct)');
                        continue;
                    }
                    console.warn('Stale KoraFor ID detected; searching SirTV for replacement:', match.match_game_id,
                        match.korafor_match_id, '(' + providerHome + ' vs ' + providerAway + ')');
                } catch (error) {
                    // A temporary provider/API error is not evidence that an ID is wrong.
                    console.warn('Could not verify existing KoraFor ID; keeping it for now:', match.match_game_id,
                        match.korafor_match_id, error.message);
                    continue;
                }
            }

            const pairMatches = cards.filter(card => {
                const cardNames = card.teams.map((n,i) => [...new Set([normalize(n), decodeLogoName(card.images[i])].filter(Boolean))]);
                const direct = nameMatch(homeNames, cardNames[0]) && nameMatch(awayNames, cardNames[1]);
                const reverse = nameMatch(homeNames, cardNames[1]) && nameMatch(awayNames, cardNames[0]);
                return direct || reverse;
            });

            // Team names alone are not enough: the same clubs can meet more than
            // once (league/cup or home/away legs). Prefer a unique kickoff match.
            const matchKickoff = Date.parse(match.starts_at || '');
            const datedPairMatches = Number.isFinite(matchKickoff)
                ? pairMatches.filter(card => {
                    const cardKickoff = Date.parse(card.startsAt || '');
                    return Number.isFinite(cardKickoff)
                        && Math.abs(cardKickoff - matchKickoff) <= 6 * 60 * 60 * 1000;
                })
                : [];
            let found = null;
            if (datedPairMatches.length === 1) {
                found = datedPairMatches[0];
            } else if (datedPairMatches.length > 1) {
                console.warn('Ambiguous KoraFor fixture mapping; multiple SirTV cards share teams and kickoff window:',
                    match.match_game_id, match.home_team_name, 'vs', match.away_team_name);
                continue;
            } else if (pairMatches.length === 1 && !pairMatches[0].startsAt) {
                // Older SirTV markup may omit data-start. Accept only a unique
                // team-pair card; never pick the first of multiple same-team fixtures.
                found = pairMatches[0];
            } else if (pairMatches.length > 0) {
                console.warn('SirTV team pair found but kickoff did not verify; leaving unlinked:',
                    match.match_game_id, match.home_team_name, 'vs', match.away_team_name);
                continue;
            }
            if (found) {
                // If the fixture card has no ?m= parameter, inspect its detail page
                // for the actual embedded KoraFor player URL. Never substitute SirTV's
                // internal data-id for a KoraFor ID.
                if (!found.id) {
                    const detailUrl = (found.links || []).find(link => {
                        try {
                            const u = new URL(link);
                            return ['tv-siir.live','tvsiir.live','tvsiir.co','tvsiiir.co','siiiir.kora-live.app'].includes(u.hostname.replace(/^www\\./, ''))
                                && u.pathname !== '/' && !u.searchParams.has('m') && !u.searchParams.has('match');
                        } catch { return false; }
                    });
                    if (detailUrl) {
                        try {
                            await page.goto(detailUrl, {waitUntil:'domcontentloaded', timeout:45000});
                            await new Promise(resolve => setTimeout(resolve, 1500));
                            // SirTV may keep the KoraFor player URL in inline JS/JSON,
                            // not in a rendered iframe or anchor. Inspect all page sources.
                            const pageSource = await page.evaluate(() => {
                                const values = [
                                    ...[...document.querySelectorAll('a[href]')].map(x => x.href),
                                    ...[...document.querySelectorAll('iframe[src],source[src],video[src],script[src]')].map(x => x.src),
                                    ...[...document.querySelectorAll('[data-url],[data-src],[data-path],[data-mobile-url],[data-mobile-path]')]
                                        .flatMap(x => ['data-url','data-src','data-path','data-mobile-url','data-mobile-path']
                                            .map(k => x.getAttribute(k)).filter(Boolean)),
                                    ...[...document.scripts].map(x => x.textContent || ''),
                                    document.documentElement ? document.documentElement.outerHTML : ''
                                ];
                                return values.join('\n');
                            });
                            const normalizedSource = pageSource
                                .replace(/\\u0026/gi, '&')
                                .replace(/\\\//g, '/')
                                .replace(/&amp;/gi, '&')
                                .replace(/\\x3d/gi, '=')
                                .replace(/\\x26/gi, '&');
                            const candidates = new Set();
                            const addMatches = regex => {
                                let hit;
                                while ((hit = regex.exec(normalizedSource)) !== null) {
                                    const id = Number(hit[1]);
                                    if (Number.isSafeInteger(id) && id > 0) candidates.add(id);
                                }
                            };
                            // Explicit KoraFor endpoints and player query parameters.
                            addMatches(/api\.korafor\.live\/(?:game|stats)\/(\d{4,})/gi);
                            addMatches(/[?&](?:m|match)=(\d{4,})/gi);
                            // KoraPlus match-center links use ?id=; accept only their host.
                            for (const urlMatch of normalizedSource.matchAll(/https?:[^\s"'<>]{1,1000}/gi)) {
                                try {
                                    const candidateUrl = new URL(urlMatch[0].replace(/[\\),;]+$/, ''));
                                    if (/yalla-socres\.com|korafor\.live/i.test(candidateUrl.hostname)) {
                                        const candidate = candidateUrl.searchParams.get('id')
                                            || candidateUrl.searchParams.get('m')
                                            || candidateUrl.searchParams.get('match');
                                        if (candidate && /^\d{4,}$/.test(candidate)) candidates.add(Number(candidate));
                                    }
                                } catch {}
                            }
                            // A card-level ID may be internal to SirTV; verify it too.
                            if (found.id) candidates.add(Number(found.id));
                            let verifiedId = null;
                            let verifiedReversed = false;
                            for (const candidateId of candidates) {
                                try {
                                    const check = await fetch('https://api.korafor.live/game/' + candidateId, {
                                        headers: {Accept:'application/json'},
                                        signal: AbortSignal.timeout(12000)
                                    });
                                    if (!check.ok) continue;
                                    const payload = await check.json();
                                    const game = payload && payload.game;
                                    const providerHome = game?.homeCompetitor?.name || '';
                                    const providerAway = game?.awayCompetitor?.name || '';
                                    const direct = sameFixtureTeam(match.home_team_name, providerHome, match.away_team_name, providerAway)
                                        && sameFixtureTeam(match.away_team_name, providerAway, match.home_team_name, providerHome);
                                    const reverse = sameFixtureTeam(match.home_team_name, providerAway, match.away_team_name, providerHome)
                                        && sameFixtureTeam(match.away_team_name, providerHome, match.home_team_name, providerAway);
                                    if (direct || reverse) { verifiedId = candidateId; verifiedReversed = !!reverse; break; }
                                } catch {}
                            }
                            found.id = verifiedId;
                            found.reversed = verifiedReversed;
                        } catch (error) {
                            console.warn('Could not inspect SirTV match detail for KoraFor ID:', detailUrl, error.message);
                        }
                    }
                }
                // A ?m= value on the SirTV card is only a candidate, not proof.
                // Verify the actual KoraFor fixture before the API marks the link trusted.
                if (found?.id) {
                    try {
                        const check = await fetch('https://api.korafor.live/game/' + Number(found.id), {
                            headers: {Accept:'application/json'},
                            signal: AbortSignal.timeout(12000)
                        });
                        if (!check.ok) throw new Error('KoraFor HTTP ' + check.status);
                        const payload = await check.json();
                        const game = payload && payload.game;
                        const providerHome = game?.homeCompetitor?.name || '';
                        const providerAway = game?.awayCompetitor?.name || '';
                        const direct = sameFixtureTeam(match.home_team_name, providerHome, match.away_team_name, providerAway)
                            && sameFixtureTeam(match.away_team_name, providerAway, match.home_team_name, providerHome);
                        const reverse = sameFixtureTeam(match.home_team_name, providerAway, match.away_team_name, providerHome)
                            && sameFixtureTeam(match.away_team_name, providerHome, match.home_team_name, providerAway);
                        if (!direct && !reverse) {
                            console.warn('SirTV candidate ID failed KoraFor team verification:', match.match_game_id, found.id,
                                '(' + providerHome + ' vs ' + providerAway + ')');
                            found.id = null;
                        } else {
                            found.reversed = !!reverse;
                        }
                    } catch (error) {
                        console.warn('Could not verify SirTV candidate ID with KoraFor; leaving match unlinked:',
                            match.match_game_id, found.id, error.message);
                        found.id = null;
                    }
                }

                console.log('Selected SirTV card mapping:', JSON.stringify({
                    footlive_match_id: match.match_game_id,
                    footlive_teams: [match.home_team_name, match.away_team_name],
                    sir_tv_card_teams: found.teams,
                    resolved_korafor_id: found.id || null,
                    sir_tv_card_links: found.links || [],
                    sir_tv_card_text: (found.text || '').slice(0, 500)
                }));
            }
            if (!found || !found.id) {
                if (match.korafor_match_id) {
                    // The stored provider ID was just proven to belong to different teams.
                    // Clear it instead of repeatedly polling an unrelated fixture.
                    await api('/api/bot/save-korafor-id', {
                        method:'POST',
                        body:JSON.stringify({match_game_id:match.match_game_id, korafor_match_id:null})
                    });
                    console.warn('CLEARED verified-stale KoraFor ID; waiting for an exact SirTV fixture card:',
                        match.match_game_id, match.korafor_match_id, match.home_team_name, 'vs', match.away_team_name);
                } else {
                    console.log('No exact SirTV card match yet:', match.match_game_id, match.home_team_name, 'vs', match.away_team_name,
                        '| no KoraFor ID assigned');
                }
                continue;
            }
            if (Number(match.korafor_match_id) === Number(found.id)) {
                console.log('SirTV match found but ID unchanged:', match.match_game_id, '=>', found.id);
                continue;
            }
            const saved = await api('/api/bot/save-korafor-id', {
                method:'POST',
                body:JSON.stringify({
                    match_game_id:match.match_game_id,
                    korafor_match_id:found.id,
                    korafor_reversed:!!found.reversed
                })
            });
            console.log(match.korafor_match_id ? 'RELINKED:' : 'LINKED:', match.home_team_name, 'vs', match.away_team_name,
                'FootLive #' + saved.match_game_id, '=> KoraFor #' + saved.korafor_match_id);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.stack || error.message); process.exit(1); });
