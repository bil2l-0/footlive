
const { execFile } = require('child_process');
const { promisify } = require('util');

const run = promisify(execFile);

const BASE_URL = 'https://footlive.ethiodeploy.app';
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;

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

    const data = await response.json();

    if (!response.ok) {
        throw new Error(`API error ${response.status}`);
    }

    return data;
}

async function main() {
    if (!TOKEN) {
        throw new Error('Missing bot token');
    }

    const result = await api('/api/bot/stream-candidates');

    console.log(`Matches to check: ${result.count}`);

    for (const match of result.matches) {
        try {
            const { stdout, stderr } = await run(
                'node',
                ['scripts/find-stream.cjs', match.source_url],
                {
                    timeout: 120000,
                    maxBuffer: 1024 * 1024
                }
            );

            if (stderr) {
                console.log('STREAM DEBUG LOGS:');
                console.log(stderr);
            }

            const found = JSON.parse(stdout);

            if (!found.stream_url) {
                console.log(`No stream found for pending match ${match.id}`);
                continue;
            }

            await api('/api/bot/save-stream', {
                method: 'POST',
                body: JSON.stringify({
                    pending_match_id: match.id,
                    stream_url: found.stream_url,
                }),
            });

            console.log(`Stream saved for pending match ${match.id}`);

        } catch (error) {
            console.error(`Failed pending match ${match.id}: ${error.message}`);

            if (error.stderr) {
                console.error(error.stderr);
            }
        }
    }
}

main().catch(error => {
    console.error(error.message);
    process.exit(1);
});
