'use strict';

// Fetch the exact player iframe currently embedded on SNRT Live Arryadia,
// then attach that official source to Botola Pro fixtures only.

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const SOURCE_PAGE_URL = 'https://snrtlive.ma/fr/arryadia';
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const EASYBROADCAST_HOST = 'snrt.player.easybroadcast.io';

async function requestJson(path, options = {}) {
    const response = await fetch(BASE_URL + path, {
        ...options,
        headers: {
            Authorization: 'Bearer ' + TOKEN,
            Accept: 'application/json',
            ...(options.headers || {})
        },
        signal: AbortSignal.timeout(60000)
    });
    const raw = await response.text();
    let data;
    try { data = JSON.parse(raw); }
    catch { throw new Error('FootLive returned invalid JSON (HTTP ' + response.status + '): ' + raw.slice(0, 250)); }
    if (!response.ok) {
        throw new Error('FootLive API failed (HTTP ' + response.status + '): ' + (data.message || raw.slice(0, 250)));
    }
    return data;
}

async function findOfficialPlayerUrl() {
    const response = await fetch(SOURCE_PAGE_URL, {
        headers: {
            'User-Agent': 'Mozilla/5.0 (compatible; FootLiveBot/1.0)',
            'Accept': 'text/html,application/xhtml+xml'
        },
        signal: AbortSignal.timeout(45000)
    });
    if (!response.ok) throw new Error('SNRT Live Arryadia page returned HTTP ' + response.status);
    const html = await response.text();

    // Read only URLs belonging to the exact EasyBroadcast player host.
    const candidates = [...html.matchAll(/(?:src|href)\\s*=\\s*["']([^"'<>]+)["']/gi)]
        .map(match => match[1].replace(/&amp;/g, '&'))
        .map(value => {
            try { return new URL(value, SOURCE_PAGE_URL); } catch { return null; }
        })
        .filter(url => url
            && url.protocol === 'https:'
            && url.hostname.toLowerCase() === EASYBROADCAST_HOST
            && /^\\/events\\/[A-Za-z0-9_-]+\\/?$/.test(url.pathname));

    const unique = [...new Map(candidates.map(url => [url.href, url])).values()];
    if (!unique.length) {
        throw new Error('Could not find the official EasyBroadcast event iframe in the SNRT Live Arryadia page. No YouTube fallback will be used.');
    }
    return unique[0].href;
}

async function main() {
    if (!TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN.');

    // Do not clear the currently saved source until SNRT's new player URL is confirmed.
    const streamUrl = await findOfficialPlayerUrl();
    console.log('Official SNRT Live player found: ' + streamUrl);

    const candidates = await requestJson('/api/bot/botola-stream-candidates');
    const matches = Array.isArray(candidates.matches) ? candidates.matches : [];
    let saved = 0;
    let skipped = 0;

    for (const match of matches) {
        const result = await requestJson('/api/bot/save-botola-snrt-stream', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                match_game_id: match.match_game_id,
                stream_url: streamUrl,
                source_page_url: SOURCE_PAGE_URL
            })
        }).catch(error => {
            console.warn('Could not save SNRT player for match ' + match.match_game_id + ': ' + error.message);
            return null;
        });
        if (result && result.status === 'success') saved++;
        else skipped++;
    }

    // Remove old YouTube/Clean Player/other links only after official SNRT extraction succeeded.
    const cleanup = await requestJson('/api/bot/clear-botola-clean-player-streams', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}'
    });

    console.log('Botola fixtures checked: ' + matches.length);
    console.log('Official SNRT player saved: ' + saved);
    console.log('Skipped fixtures: ' + skipped);
    console.log('Non-SNRT legacy sources cleared: ' + (cleanup.cleared || 0));
    console.log('Other competitions remain assigned to Clean Player.');
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
