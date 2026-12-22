
const { execFile } = require('child_process');
const { promisify } = require('util');

const run = promisify(execFile);

const BASE_URL = 'https://footlive.ethiodeploy.xyz';
const SIRTV_LIST_URL = 'https://tvsiiir.co/?d=today';

const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;

// Cache باش ما نعاودوش نترجمو نفس الفريق في كل دورة.
const translationCache = new Map();

function normalizeText(value) {
    return String(value || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

// استخراج الاسم العربي من اسم ملف اللوغو المشفر.
function getLogoTeamName(logo) {
    try {
        if (!logo) return null;

        const url = new URL(logo);

        if (!url.pathname.includes('/wp-content/uploads/')) {
            return null;
        }

        const filename = decodeURIComponent(
            url.pathname.split('/').pop() || ''
        );

        const parts = filename
            .replace(/\.[^.]+$/, '')
            .replace(/-\d+$/, '')
            .split('-');

        const decoded = parts
            .filter(part =>
                /^[0-9a-f]+$/i.test(part) &&
                part.length >= 4 &&
                part.length % 2 === 0
            )
            .map(part => {
                try {
                    return Buffer.from(part, 'hex').toString('utf8');
                } catch {
                    return '';
                }
            })
            .filter(value =>
                value &&
                !value.includes('\uFFFD') &&
                /[\u0600-\u06FF]/.test(value)
            );

        return decoded.length ? decoded.join(' ') : null;
    } catch {
        return null;
    }
}

// ترجمة تلقائية من الإنجليزية إلى العربية.
async function translateTeamName(name) {
    const original = String(name || '').trim();

    if (!original) return null;

    const cacheKey = normalizeText(original);

    if (translationCache.has(cacheKey)) {
        return translationCache.get(cacheKey);
    }

    try {
        const url = new URL(
            'https://translate.googleapis.com/translate_a/single'
        );

        url.searchParams.set('client', 'gtx');
        url.searchParams.set('sl', 'en');
        url.searchParams.set('tl', 'ar');
        url.searchParams.set('dt', 't');
        url.searchParams.set('q', original);

        const response = await fetch(url, {
            signal: AbortSignal.timeout(15000)
        });

        if (!response.ok) {
            throw new Error(`Translation HTTP ${response.status}`);
        }

        const data = await response.json();

        const translated = (data[0] || [])
            .map(item => item?.[0] || '')
            .join('')
            .trim();

        if (
            translated &&
            /[\u0600-\u06FF]/.test(translated)
        ) {
            translationCache.set(cacheKey, translated);

            console.log(
                `Automatic Arabic translation: ${original} -> ${translated}`
            );

            return translated;
        }

        console.log(`Arabic translation unavailable for: ${original}`);
        return null;

    } catch (error) {
        console.log(
            `Translation failed for ${original}: ${error.message}`
        );

        return null;
    }
}

// الاسم الأصلي + الترجمة العربية + الاسم المستخرج من اللوغو.
async function getTeamNames(name, logo) {
    const names = [];

    if (name) {
        names.push(String(name).trim());
    }

    // أسماء عربية معروفة لا تترجمها Google Translate ترجمة صحيحة.
    // Real Avila يظهر في SirTV باسم "ريال أفيلا"، بينما الترجمة الحرفية
    // "أفيلا الحقيقية" تمنع مطابقة المباراة.
    const knownAliases = {
        'realavila': ['ريال أفيلا', 'ريال افِيلا', 'أفيلا', 'افيلا'],
        'racingsantander': ['راسينج سانتاندير', 'راسينغ سانتاندير', 'راسينغ سانتاندر', 'راسينج سانتاندر'],
        'sevilla': ['إشبيلية', 'اشبيلية', 'إشبيلية الإسباني'],
        'pyramids': ['بيراميدز', 'نادي بيراميدز'],
        'alhilalomdurman': ['الهلال السوداني', 'الهلال أم درمان', 'الهلال امدرمان', 'نادي الهلال السوداني']
    };

    const aliases = knownAliases[normalizeText(name)] || [];
    names.push(...aliases);

    const translatedName = await translateTeamName(name);

    if (translatedName) {
        names.push(translatedName);
    }

    const logoName = getLogoTeamName(logo);

    if (logoName) {
        names.push(logoName);
        console.log(`Arabic name from logo: ${logoName}`);
    }

    return [
        ...new Set(
            names
                .filter(Boolean)
                .map(value => String(value).trim())
                .filter(Boolean)
        )
    ];
}

async function api(path, options = {}) {
    const response = await fetch(`${BASE_URL}${path}`, {
        ...options,
        headers: {
            Authorization: `Bearer ${TOKEN}`,
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...options.headers
        }
    });

    const body = await response.text();

    let data;

    try {
        data = JSON.parse(body);
    } catch {
        throw new Error(
            `Invalid API response (${response.status}): ${body.slice(0, 300)}`
        );
    }

    if (!response.ok) {
        throw new Error(
            `API error ${response.status}: ${data.message || 'Unknown error'}`
        );
    }

    return data;
}

function parseFindStreamOutput(stdout) {
    const lines = String(stdout || '')
        .split(/\r?\n/)
        .map(line => line.trim())
        .filter(Boolean);

    for (let i = lines.length - 1; i >= 0; i--) {
        if (!lines[i].startsWith('{')) continue;

        try {
            return JSON.parse(lines[i]);
        } catch {}
    }

    throw new Error('Could not find valid JSON in find-stream output.');
}

// Send the original SirTV player URL to Enzonic and receive the clean player URL.
async function prepareWithEnzonic(sirTvUrl) {
    const configuredBase = String(process.env.FOOTLIVE_PLAYER_API_URL || '').trim();

    if (!configuredBase) {
        throw new Error('Missing FOOTLIVE_PLAYER_API_URL GitHub Actions secret.');
    }

    let base;
    try {
        base = new URL(configuredBase);
    } catch {
        throw new Error('FOOTLIVE_PLAYER_API_URL is not a valid URL.');
    }

    if (!['http:', 'https:'].includes(base.protocol)) {
        throw new Error('Enzonic URL must be a valid HTTP(S) URL.');
    }

    // The public Enzonic domain now has SSL. Upgrade legacy HTTP secrets automatically.
    base.protocol = 'https:';

    const endpoint = new URL('/api/prepare', base);
    endpoint.searchParams.set('u', sirTvUrl);

    const response = await fetch(endpoint, {
        method: 'GET',
        headers: { Accept: 'application/json' },
        signal: AbortSignal.timeout(60000)
    });

    const raw = await response.text();
    let data;

    try {
        data = JSON.parse(raw);
    } catch {
        throw new Error(`Enzonic returned invalid JSON (HTTP ${response.status}): ${raw.slice(0, 250)}`);
    }

    if (!response.ok || data.ok !== true || !data.player_url) {
        throw new Error(data.error || data.message || `Enzonic prepare failed (HTTP ${response.status}).`);
    }

    let cleanUrl;
    try {
        cleanUrl = new URL(data.player_url);
    } catch {
        throw new Error('Enzonic returned an invalid player_url.');
    }

    if (cleanUrl.protocol !== 'https:') {
        throw new Error('Enzonic must return an HTTPS player URL.');
    }

    if (cleanUrl.origin !== base.origin) {
        throw new Error('Enzonic returned a player URL on an unexpected host.');
    }

    return cleanUrl.href;
}

// تحديث حالات المباريات.
async function updateMatchStatuses() {
    try {
        const result = await api('/api/bot/update-match-statuses', {
            method: 'POST'
        });

        console.log(`Match statuses updated: ${result.updated ?? 0}`);
        console.log(`Status check time: ${result.checked_at || 'unknown'}`);

        return true;

    } catch (error) {
        console.error(`Status update failed: ${error.message}`);
        return false;
    }
}

async function checkMatch(match) {
    const matchId = match.match_game_id;

    const label =
        `${match.home_team_name} vs ${match.away_team_name}`;

    try {
        console.log(`\nChecking MatchGame #${matchId}: ${label}`);

        if (!matchId) {
            console.log(`Missing match_game_id: ${label}`);
            return;
        }

        // If an older bot already saved the original SirTV URL, upgrade it
        // without searching for the same match again.
        let sirTvSourceUrl = match.stream_url || null;

        if (sirTvSourceUrl) {
            console.log('Existing SirTV URL found in admin; upgrading it to Enzonic.');
        } else {
            const homeLogo = match.home_team_logo || '';
            const awayLogo = match.away_team_logo || '';

            // Translate team names only when a fresh SirTV search is needed.
            const [homeNames, awayNames] = await Promise.all([
                getTeamNames(match.home_team_name, homeLogo),
                getTeamNames(match.away_team_name, awayLogo)
            ]);

            if (!homeNames.length || !awayNames.length) {
                console.log(`Missing team names: ${label}`);
                return;
            }

            console.log(`Home search names: ${homeNames.join(', ')}`);
            console.log(`Away search names: ${awayNames.join(', ')}`);
            console.log(`Home logo: ${homeLogo ? 'Available' : 'Missing'}`);
            console.log(`Away logo: ${awayLogo ? 'Available' : 'Missing'}`);

            const { stdout, stderr } = await run(
                process.execPath,
                [
                    'scripts/find-stream.cjs',
                    SIRTV_LIST_URL,
                    JSON.stringify(homeNames),
                    JSON.stringify(awayNames),
                    homeLogo,
                    awayLogo
                ],
                {
                    timeout: 150000,
                    maxBuffer: 1024 * 1024,
                    windowsHide: true
                }
            );

            if (stderr && stderr.trim()) {
                console.log(stderr.trim());
            }

            const result = parseFindStreamOutput(stdout);

            if (result.match_found === false) {
                await api('/api/bot/mark-stream-not-found', {
                    method: 'POST',
                    body: JSON.stringify({ match_game_id: matchId })
                });

                console.log(`Not found in this cycle; will retry: ${label}`);
                return;
            }

            if (result.match_found !== true) {
                console.log(`Could not confirm match status: ${label}`);
                return;
            }

            console.log(`Match identified using: ${result.match_method || 'unknown'}`);

            if (!result.stream_url) {
                console.log(`Match found, stream not ready: ${label}`);
                return;
            }

            sirTvSourceUrl = result.stream_url;
        }

        // Convert the SirTV player URL into the clean Enzonic player URL first.
        console.log('\nSirTV source player URL found. Sending it to Enzonic...');
        const enzonicPlayerUrl = await prepareWithEnzonic(sirTvSourceUrl);

        console.log('\n========================================');
        console.log(`CLEAN ENZONIC PLAYER URL - MatchGame #${matchId}:`);
        console.log(enzonicPlayerUrl);
        console.log('========================================\n');

        // Save only the clean Enzonic URL in FootLive admin.
        const saved = await api('/api/bot/save-stream', {
            method: 'POST',
            body: JSON.stringify({
                match_game_id: matchId,
                stream_url: enzonicPlayerUrl
            })
        });

        console.log(
            `${saved.status}: Stream saved for MatchGame #${matchId}`
        );

        if (saved.match_status) {
            console.log(`Current match status: ${saved.match_status}`);
        }

    } catch (error) {
        console.error(`Failed: ${label} - ${error.message}`);
    }
}

async function runWorkers(matches) {
    await Promise.all(matches.map(match => checkMatch(match)));
}

async function main() {
    if (!TOKEN) {
        throw new Error('Missing FOOTLIVE_BOT_TOKEN environment variable.');
    }

    console.log('FootLive SirTV Bot started.');
    console.log('Team aliases: DISABLED');
    console.log('Team translation: Automatic English -> Arabic');

    await updateMatchStatuses();

    const result = await api('/api/bot/stream-candidates');
    const matches = result.matches || [];

    console.log(`Eligible MatchGame matches: ${matches.length}`);

    if (matches.length > 0) {
        await runWorkers(matches);
    } else {
        console.log('No matches to check for new streams.');
    }

    await updateMatchStatuses();

    console.log('\nBot cycle completed.');
}

main().catch(error => {
    console.error(error.message);
    process.exit(1);
});
