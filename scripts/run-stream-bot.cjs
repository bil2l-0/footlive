'use strict';

const FOOTLIVE_URL = 'https://footlive.ethiodeploy.xyz';
const CLEAN_PLAYER_URL = (process.env.CLEAN_PLAYER_URL || 'https://clean-player.enzonic.dev').replace(/\/+$/, '');
const FOOTLIVE_TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const CLEAN_PLAYER_TOKEN = process.env.CLEAN_PLAYER_BOT_TOKEN;

const translationCache = new Map();

function normalizeText(value) {
    return String(value || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[أإآ]/g, 'ا')
        .replace(/[ى]/g, 'ي')
        .replace(/ـ/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

function getLogoTeamName(logo) {
    try {
        if (!logo) return null;
        const url = new URL(logo);
        if (!url.pathname.includes('/wp-content/uploads/')) return null;

        const filename = decodeURIComponent(url.pathname.split('/').pop() || '');
        const parts = filename.replace(/\.[^.]+$/, '').replace(/-\d+$/, '').split('-');
        const decoded = parts
            .filter(part => /^[0-9a-f]+$/i.test(part) && part.length >= 4 && part.length % 2 === 0)
            .map(part => {
                try { return Buffer.from(part, 'hex').toString('utf8'); }
                catch { return ''; }
            })
            .filter(value => value && !value.includes('\uFFFD') && /[\u0600-\u06FF]/.test(value));

        return decoded.length ? decoded.join(' ') : null;
    } catch {
        return null;
    }
}

async function translateTeamName(name) {
    const original = String(name || '').trim();
    if (!original || /[\u0600-\u06FF]/.test(original)) return original || null;

    const key = normalizeText(original);
    if (translationCache.has(key)) return translationCache.get(key);

    try {
        const url = new URL('https://translate.googleapis.com/translate_a/single');
        url.searchParams.set('client', 'gtx');
        url.searchParams.set('sl', 'en');
        url.searchParams.set('tl', 'ar');
        url.searchParams.set('dt', 't');
        url.searchParams.set('q', original);

        const response = await fetch(url, { signal: AbortSignal.timeout(12000) });
        if (!response.ok) throw new Error('Translation HTTP ' + response.status);

        const data = await response.json();
        const translated = (data[0] || []).map(item => item && item[0] || '').join('').trim();
        const result = translated && /[\u0600-\u06FF]/.test(translated) ? translated : original;
        translationCache.set(key, result);
        return result;
    } catch (error) {
        console.log('Translation unavailable for ' + original + ': ' + error.message);
        return original;
    }
}

const KNOWN_ALIASES = {
    realavila: ['ريال أفيلا', 'ريال افِيلا', 'أفيلا', 'افيلا'],
    racingsantander: ['راسينج سانتاندير', 'راسينغ سانتاندير', 'راسينغ سانتاندر', 'راسينج سانتاندر'],
    sevilla: ['إشبيلية', 'اشبيلية', 'إشبيلية الإسباني'],
    pyramids: ['بيراميدز', 'نادي بيراميدز'],
    alhilalomdurman: ['الهلال السوداني', 'الهلال أم درمان', 'الهلال امدرمان', 'نادي الهلال السوداني'],
    wydadathleticclub: ['Wydad AC', 'Wydad Casablanca', 'Wydad', 'الوداد الرياضي', 'الوداد البيضاوي', 'الوداد الرياضي البيضاوي'],
    wydadac: ['Wydad Athletic Club', 'Wydad Casablanca', 'Wydad', 'الوداد الرياضي', 'الوداد البيضاوي'],
    wydadcasablanca: ['Wydad Athletic Club', 'Wydad AC', 'Wydad', 'الوداد الرياضي', 'الوداد البيضاوي'],
    'الودادالرياضي': ['Wydad Athletic Club', 'Wydad AC', 'Wydad Casablanca', 'الوداد البيضاوي', 'الوداد الرياضي البيضاوي'],
    'الودادالرياضيالبيضاوي': ['Wydad Athletic Club', 'Wydad AC', 'Wydad Casablanca', 'الوداد الرياضي', 'الوداد البيضاوي'],
    'الودادالبيضاوي': ['Wydad Athletic Club', 'Wydad AC', 'Wydad Casablanca', 'الوداد الرياضي'],
    hassaniaagadir: ['Hassania Union Sport Agadir', 'HUSA', 'Hassania', 'حسنية أكادير', 'حسنية اكادير', 'الحسنية'],
    hassaniaunionsportagadir: ['Hassania Agadir', 'HUSA', 'Hassania', 'حسنية أكادير', 'حسنية اكادير'],
    husa: ['Hassania Agadir', 'Hassania Union Sport Agadir', 'حسنية أكادير', 'حسنية اكادير'],
    'حسنيةاكادير': ['Hassania Agadir', 'Hassania Union Sport Agadir', 'HUSA', 'الحسنية'],
    'حسنيةأكادير': ['Hassania Agadir', 'Hassania Union Sport Agadir', 'HUSA', 'الحسنية']
};

async function teamVariants(name, logo) {
    const values = [String(name || '').trim()];
    const aliases = KNOWN_ALIASES[normalizeText(name)] || [];
    values.push(...aliases);

    const translated = await translateTeamName(name);
    if (translated) values.push(translated);

    const logoName = getLogoTeamName(logo);
    if (logoName) values.push(logoName);

    return [...new Set(values.map(normalizeText).filter(value => value.length >= 3))];
}

function namesMatch(left, right) {
    return left.some(a => right.some(b =>
        a === b || (Math.min(a.length, b.length) >= 4 && (a.includes(b) || b.includes(a)))
    ));
}

async function api(base, path, token, options = {}) {
    const response = await fetch(base + path, {
        ...options,
        headers: {
            Authorization: 'Bearer ' + token,
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(options.headers || {})
        },
        signal: AbortSignal.timeout(45000)
    });

    const raw = await response.text();
    let data;
    try { data = JSON.parse(raw); }
    catch { throw new Error('Invalid JSON from ' + path + ' (HTTP ' + response.status + '): ' + raw.slice(0, 250)); }

    if (!response.ok) {
        throw new Error(path + ' returned HTTP ' + response.status + ': ' + (data.message || data.error || 'unknown error'));
    }
    return data;
}

async function updateMatchStatuses() {
    try {
        const result = await api(FOOTLIVE_URL, '/api/bot/update-match-statuses', FOOTLIVE_TOKEN, { method: 'POST' });
        console.log('Match statuses updated: ' + (result.updated ?? 0));
    } catch (error) {
        console.error('Status update failed: ' + error.message);
    }
}

function kickoffDistanceMs(footliveMatch, cleanMatch) {
    const a = Date.parse(footliveMatch.starts_at || '');
    const b = Date.parse(cleanMatch.startsAt || '');
    if (!Number.isFinite(a) || !Number.isFinite(b)) return Number.POSITIVE_INFINITY;
    return Math.abs(a - b);
}

async function matchCleanPlayerFixture(footliveMatch, cleanMatches) {
    const [homeNames, awayNames] = await Promise.all([
        teamVariants(footliveMatch.home_team_name, footliveMatch.home_team_logo),
        teamVariants(footliveMatch.away_team_name, footliveMatch.away_team_logo)
    ]);

    const possible = [];
    for (const cleanMatch of cleanMatches) {
        if (!cleanMatch || cleanMatch.status === 'finished') continue;
        if (!/^m-\d+$/i.test(cleanMatch.id || '')) continue;

        const home = [normalizeText(cleanMatch.home)];
        const away = [normalizeText(cleanMatch.away)];
        if (!home[0] || !away[0]) continue;

        const direct = namesMatch(homeNames, home) && namesMatch(awayNames, away);
        const reverse = namesMatch(homeNames, away) && namesMatch(awayNames, home);
        if (!direct && !reverse) continue;

        const distance = kickoffDistanceMs(footliveMatch, cleanMatch);
        if (distance > 6 * 60 * 60 * 1000) continue;

        const expectedUrl = CLEAN_PLAYER_URL + '/embed/' + cleanMatch.id;
        const suppliedUrl = cleanMatch.embedUrl || expectedUrl;
        let parsed;
        try { parsed = new URL(suppliedUrl); } catch { continue; }

        if (
            parsed.protocol !== 'https:' ||
            parsed.hostname !== 'clean-player.enzonic.dev' ||
            !new RegExp('^/embed/m-\\d+/?$').test(parsed.pathname)
        ) continue;

        possible.push({ cleanMatch, embedUrl: parsed.origin + parsed.pathname, distance });
    }

    possible.sort((a, b) => a.distance - b.distance);
    if (!possible.length) return null;

    if (possible.length > 1 && Math.abs(possible[0].distance - possible[1].distance) < 10 * 60 * 1000) {
        console.log('Ambiguous Clean Player fixture match; skipping instead of saving the wrong player.');
        return null;
    }

    return possible[0];
}

async function main() {
    if (!FOOTLIVE_TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN secret.');
    if (!CLEAN_PLAYER_TOKEN) throw new Error('Missing CLEAN_PLAYER_BOT_TOKEN secret.');

    console.log('FootLive Clean Player linker started.');
    console.log('Stream discovery: Clean Player API only; FootLive no longer scrapes SirTV player URLs.');

    await updateMatchStatuses();

    const [footliveResult, cleanResult] = await Promise.all([
        api(FOOTLIVE_URL, '/api/bot/stream-candidates', FOOTLIVE_TOKEN),
        api(CLEAN_PLAYER_URL, '/api/bot/ready-streams', CLEAN_PLAYER_TOKEN)
    ]);

    const footliveMatches = footliveResult.matches || [];
    const cleanMatches = cleanResult.matches || [];

    console.log('FootLive matches awaiting Clean Player links: ' + footliveMatches.length);
    console.log('Clean Player matches with ready players: ' + cleanMatches.length);

    let savedCount = 0;
    for (const match of footliveMatches) {
        const label = (match.home_team_name || '?') + ' vs ' + (match.away_team_name || '?');
        try {
            const found = await matchCleanPlayerFixture(match, cleanMatches);
            if (!found) {
                console.log('No unique ready Clean Player player found yet: ' + label);
                continue;
            }

            console.log('Matched ' + label + ' with Clean Player fixture ' + found.cleanMatch.id);
            const saved = await api(FOOTLIVE_URL, '/api/bot/save-stream', FOOTLIVE_TOKEN, {
                method: 'POST',
                body: JSON.stringify({
                    match_game_id: match.match_game_id,
                    stream_url: found.embedUrl
                })
            });

            savedCount++;
            console.log('Saved Clean Player embed URL for MatchGame #' + match.match_game_id + '; status: ' + saved.match_status);
        } catch (error) {
            console.error('Failed to sync ' + label + ': ' + error.message);
        }
    }

    await updateMatchStatuses();
    console.log('Bot cycle completed. Clean Player links saved: ' + savedCount);
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
