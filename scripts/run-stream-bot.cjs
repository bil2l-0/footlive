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
    alhilalomdurman: ['الهلال السوداني', 'الهلال أم درمان', 'الهلال امدرمان', 'نادي الهلال السوداني']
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
        if (distance > 24 * 60 * 60 * 1000) continue;

        const expectedUrl = CLEAN_PLAYER_URL + '/embed/' + cleanMatch.id;
        const suppliedUrl = cleanMatch.embedUrl || expectedUrl;
        let parsed;
        try { parsed = new URL(suppliedUrl); } catch { continue; }

        if (
            parsed.protocol !== 'https:' ||
            parsed.hostname !== 'clean-player.enzonic.dev' ||
            !new RegExp('^/embed/m-\d+/?$').test(parsed.pathname)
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


async function discoverCleanPlayerMatches() {
    const discovered = [];
    const seen = new Set();
    const now = Date.now();

    for (const day of ['today', 'tomorrow']) {
        let schedule;
        try {
            const response = await fetch(CLEAN_PLAYER_URL + '/api/matches?day=' + day, {
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(30000)
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            schedule = await response.json();
        } catch (error) {
            console.warn('Could not read Clean Player ' + day + ' schedule: ' + error.message);
            continue;
        }

        for (const match of (Array.isArray(schedule.matches) ? schedule.matches : [])) {
            if (!match || !/^m-\d+$/i.test(match.id || '') || !match.matchUrl || match.status === 'finished') continue;
            if (seen.has(match.id.toLowerCase())) continue;

            const kickoff = Date.parse(match.startsAt || '');
            if (!Number.isFinite(kickoff) || kickoff > now + 30 * 60 * 1000 || kickoff < now - 4 * 60 * 60 * 1000) continue;
            seen.add(match.id.toLowerCase());

            // The public schedule can contain fixtures whose stream has not yet
            // been discovered. Ask Clean Player to inspect the SirTV player page
            // instead of waiting for its ready-streams list to populate.
            if (!match.streamUrl) {
                try {
                    const url = CLEAN_PLAYER_URL + '/api/stream?url=' + encodeURIComponent(match.matchUrl);
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: AbortSignal.timeout(45000)
                    });
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const result = await response.json();
                    match.streamUrl = result.streamUrl || null;
                    if (match.streamUrl) {
                        console.log('Clean Player discovered a stream for ' + match.home + ' vs ' + match.away + ' (' + match.id + ').');
                    } else {
                        console.log('Clean Player has no extractable stream yet for ' + match.home + ' vs ' + match.away + ' (' + match.id + ').');
                    }
                } catch (error) {
                    console.warn('Clean Player stream discovery failed for ' + match.home + ' vs ' + match.away + ': ' + error.message);
                }
            }

            if (match.streamUrl) {
                discovered.push({
                    id: match.id,
                    home: match.home,
                    away: match.away,
                    startsAt: match.startsAt,
                    status: match.status,
                    streamUrl: match.streamUrl,
                    embedUrl: CLEAN_PLAYER_URL + '/embed/' + match.id
                });
            }
        }
    }

    return discovered;
}

async function runCycle() {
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
    const readyMatches = cleanResult.matches || [];
    const discoveredMatches = await discoverCleanPlayerMatches();
    const cleanById = new Map();
    for (const match of [...readyMatches, ...discoveredMatches]) {
        if (match && match.id) cleanById.set(String(match.id).toLowerCase(), match);
    }
    const cleanMatches = [...cleanById.values()];

    console.log('FootLive matches awaiting Clean Player links: ' + footliveMatches.length);
    console.log('Clean Player matches with ready or newly discovered players: ' + cleanMatches.length);

    let savedCount = 0;
    for (const match of footliveMatches) {
        const competitionName = normalizeText(match.competition_name || '');
        if (
            competitionName.includes('botolapro')
            || competitionName.includes(normalizeText('الدوري الوطني الاحترافي'))
            || competitionName.includes(normalizeText('البطولة الاحترافية'))
        ) {
            console.log('Skipping Botola Pro fixture; it must use the official Arryadia/SNRT player: ' + (match.home_team_name || '?') + ' vs ' + (match.away_team_name || '?'));
            continue;
        }
        const label = (match.home_team_name || '?') + ' vs ' + (match.away_team_name || '?');
        try {
            const found = await matchCleanPlayerFixture(match, cleanMatches);
            if (!found) {
                console.log('No unique ready Clean Player player found yet: ' + label);
                continue;
            }

            console.log('Matched ' + label + ' with Clean Player fixture ' + found.cleanMatch.id);
            if (match.stream_url === found.embedUrl) {
                console.log('Clean Player embed URL is already current: ' + label);
                continue;
            }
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

    // Return true while a non-Botola fixture is within its final 10 minutes
    // before kickoff, so this workflow can perform an extra two-minute poll.
    const now = Date.now();
    return footliveMatches.some(match => {
        const name = normalizeText(match.competition_name || '');
        const isBotola = name.includes('botolapro')
            || name.includes(normalizeText('الدوري الوطني الاحترافي'))
            || name.includes(normalizeText('البطولة الاحترافية'));
        const kickoff = Date.parse(match.starts_at || '');
        return !isBotola && Number.isFinite(kickoff)
            && kickoff > now && kickoff - now <= 10 * 60 * 1000;
    });
}

async function main() {
    let cycle = 1;
    let pollAgain = await runCycle();
    while (pollAgain && cycle < 5) {
        console.log('A Clean Player match is within 10 minutes of kickoff. Rechecking in 2 minutes.');
        await new Promise(resolve => setTimeout(resolve, 2 * 60 * 1000));
        cycle++;
        pollAgain = await runCycle();
    }
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
