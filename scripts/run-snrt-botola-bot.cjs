'use strict';

// Botola Pro uses the official Arryadia TV live channel directly in the FootLive
// match page. This task only removes legacy Clean Player URLs from Botola rows;
// all other competitions continue to use the regular Clean Player linker.

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;

async function main() {
    if (!TOKEN) throw new Error('Missing FOOTLIVE_BOT_TOKEN.');

    const response = await fetch(BASE_URL + '/api/bot/clear-botola-clean-player-streams', {
        method: 'POST',
        headers: {
            Authorization: 'Bearer ' + TOKEN,
            Accept: 'application/json',
            'Content-Type': 'application/json'
        },
        body: '{}',
        signal: AbortSignal.timeout(45000)
    });

    const raw = await response.text();
    let data;
    try {
        data = JSON.parse(raw);
    } catch {
        throw new Error('Botola cleanup returned invalid JSON (HTTP ' + response.status + '): ' + raw.slice(0, 250));
    }

    if (!response.ok) {
        throw new Error('Botola cleanup returned HTTP ' + response.status + ': ' + (data.message || 'unknown error'));
    }

    console.log('Botola Pro player source: official Arryadia TV live channel.');
    console.log('Legacy Clean Player URLs cleared from Botola Pro fixtures: ' + (data.cleared || 0));
    console.log('Other competitions remain assigned to Clean Player.');
}

main().catch(error => {
    console.error(error.stack || error.message);
    process.exit(1);
});
