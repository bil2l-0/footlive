'use strict';

// Botola Pro uses the official SNRT Arryadia EasyBroadcast event player.
// This is the same player URL that can be embedded directly in FootLive.
// Other competitions are excluded from this bot and remain on Clean Player.

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const ARRYADIA_PLAYER_URL = 'https://snrt.player.easybroadcast.io/events/73_arryadia_k2tgcj0';

async function api(path, method = 'GET', body) {
    const response = await fetch(BASE_URL + path, {
        method,
        headers: {
            Authorization: 'Bearer ' + TOKEN,
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {})
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
        signal: AbortSignal.timeout(45000)
    });

    const raw = await response.text();
    let data;
    try {
        data = JSON.parse(raw);
    } catch {
        throw new Error(path + ' returned invalid JSON (HTTP ' + response.status + '): ' + raw.slice(0, 250));
    }

    if (!response.ok) {
        throw new Error(path + ' returned HTTP ' + response.status + ': ' + (data.message || 'unknown error'));
    }
    return data;
}

async function main() {
    if (!TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN.');

    const cleanup = await api('/api/bot/clear-botola-clean-player-streams', 'POST', {});
    console.log('Legacy Clean Player URLs cleared from Botola fixtures: ' + (cleanup.cleared || 0));

    const result = await api('/api/bot/botola-stream-candidates');
    const matches = Array.isArray(result.matches) ? result.matches : [];
    console.log('Botola Pro candidates: ' + matches.length);

    let saved = 0;
    let unchanged = 0;
    let failed = 0;

    for (const match of matches) {
        if (match.stream_url === ARRYADIA_PLAYER_URL) {
            unchanged++;
            continue;
        }

        try {
            const response = await api('/api/bot/save-botola-snrt-stream', 'POST', {
                match_game_id: match.match_game_id,
                stream_url: ARRYADIA_PLAYER_URL,
                source_page_url: ARRYADIA_PLAYER_URL
            });
            if (response.stream_saved) saved++;
            console.log(
                'Saved Arryadia player for match #' + match.match_game_id +
                ' (' + match.home_team_name + ' vs ' + match.away_team_name +
                '), status=' + response.match_status
            );
        } catch (error) {
            failed++;
            console.error('Could not save Arryadia player for match #' + match.match_game_id + ': ' + error.message);
        }
    }

    console.log('Official Arryadia EasyBroadcast player: ' + ARRYADIA_PLAYER_URL);
    console.log('Saved: ' + saved + ' | Already correct: ' + unchanged + ' | Failed: ' + failed);
    console.log('Other competitions remain assigned to Clean Player.');

    if (failed > 0) process.exitCode = 1;
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
