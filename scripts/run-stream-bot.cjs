
const { execFile } = require('child_process');
const { promisify } = require('util');

const run = promisify(execFile);

const BASE_URL = 'https://footlive.ethiodeploy.app';
const SIRTV_LIST_URL = 'https://tvsiir.co/?d=today';

const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const MAX_CONCURRENT_MATCHES = 3;

async function api(path, options = {}) {
    const response = await fetch(`${BASE_URL}${path}`, {
        ...options,
        headers: {
            Authorization: `Bearer ${TOKEN}`,
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...options.headers,
        },
    });

    const body = await response.text();

    let data;

    try {
        data = JSON.parse(body);
    } catch {
        throw new Error(`Invalid API response (${response.status})`);
    }

    if (!response.ok) {
        throw new Error(
            `API error ${response.status}: ${data.message || 'Unknown error'}`
        );
    }

    return data;
}

async function checkMatch(match) {
    const home = match.home_team_source_name;
    const away = match.away_team_source_name;

    const label = `${match.home_team_name} vs ${match.away_team_name}`;

    try {
        console.log(`\nChecking: ${label}`);

        if (!home || !away) {
            console.log(`Missing source team names: ${label}`);
            return;
        }

        const { stdout } = await run(
            process.execPath,
            [
                'scripts/find-stream.cjs',
                SIRTV_LIST_URL,
                home,
                away,
            ],
            {
                timeout: 120000,
                maxBuffer: 1024 * 1024,
                windowsHide: true,
            }
        );

        const result = JSON.parse(stdout.trim());

        if (!result.stream_url) {
            console.log(`Stream not ready: ${label}`);
            return;
        }

        const saved = await api('/api/bot/save-stream', {
            method: 'POST',
            body: JSON.stringify({
                pending_match_id: match.id,
                stream_url: result.stream_url,
            }),
        });

        console.log(`${saved.status}: ${label}`);

    } catch (error) {
        console.error(`Failed: ${label} - ${error.message}`);
    }
}

async function runWorkers(matches) {
    let nextIndex = 0;

    async function worker() {
        while (true) {
            const index = nextIndex++;

            if (index >= matches.length) return;

            await checkMatch(matches[index]);
        }
    }

    const workerCount = Math.min(
        MAX_CONCURRENT_MATCHES,
        matches.length
    );

    await Promise.all(
        Array.from({ length: workerCount }, () => worker())
    );
}

async function main() {
    if (!TOKEN) {
        throw new Error('Missing FOOTLIVE_BOT_TOKEN environment variable.');
    }

    console.log('FootLive SirTV Bot started.');

    const result = await api('/api/bot/stream-candidates');

    const matches = result.matches || [];

    console.log(`Eligible matches: ${matches.length}`);

    if (matches.length === 0) {
        console.log('No matches to check.');
        return;
    }

    await runWorkers(matches);

    console.log('\nBot cycle completed.');
}

main().catch(error => {
    console.error(error.message);
    process.exit(1);
});
