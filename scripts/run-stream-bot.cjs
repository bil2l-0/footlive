
const { execFile } = require('child_process');
const { promisify } = require('util');

const run = promisify(execFile);

const BASE_URL = 'https://footlive.ethiodeploy.app';
const SIRTV_LIST_URL = 'https://tvsiir.co/?d=today';

const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;

const TEAM_ALIASES = {
    'elche': ['إلتشي', 'التشي', 'Elche'],
    'sevilla': ['إشبيلية', 'اشبيلية', 'Sevilla'],
    'petrojet': ['بتروجت', 'Petrojet'],
    'pyramids': ['بيراميدز', 'Pyramids'],
    'hapoel beer sheva': ['هبوعيل بئر سبع', 'Hapoel Beer Sheva'],
    'juventus': ['يوفنتوس', 'Juventus'],
    'raja ca': ['الرجاء الرياضي', 'الرجاء', 'Raja CA'],
    'wydad ac': ['الوداد الرياضي', 'الوداد', 'Wydad AC'],
    'real madrid': ['ريال مدريد', 'Real Madrid'],
    'barcelona': ['برشلونة', 'Barcelona'],
    'manchester city': ['مانشستر سيتي', 'Manchester City'],

    // Alaves
    'alaves': ['ألافيس', 'ألافيس', 'ديبورتيفو ألافيس', 'Deportivo Alaves', 'Alaves'],
    'deportivo alaves': ['ألافيس', 'ديبورتيفو ألافيس', 'Alaves', 'Deportivo Alaves'],

    // Levante
    'levante': ['ليفانتي', 'ليفانتي يو دي', 'Levante UD', 'Levante'],
    'levante ud': ['ليفانتي', 'ليفانتي يو دي', 'Levante', 'Levante UD'],
};

function normalizeText(value) {
    return String(value || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

function getSirTvLogoName(logo) {
    try {
        if (!logo) return null;

        const url = new URL(logo);

        if (
            url.hostname !== 'tvsiir.co' &&
            !url.hostname.endsWith('.tvsiir.co')
        ) {
            return null;
        }

        const filename = decodeURIComponent(
            url.pathname.split('/').pop() || ''
        );

        const parts = filename.replace(/\.[^.]+$/, '').split('-');

        const decoded = parts
            .filter(part =>
                !/^\d+$/.test(part) &&
                /^[0-9a-f]+$/i.test(part) &&
                part.length % 2 === 0
            )
            .map(part => {
                try {
                    return Buffer.from(part, 'hex').toString('utf8');
                } catch {
                    return '';
                }
            })
            .filter(Boolean);

        return decoded.length ? decoded.join(' ') : null;
    } catch {
        return null;
    }
}

// يدعم الاسم الإنجليزي أو العربي
function getTeamNames(name, logo) {
    const names = [name];
    const normalized = normalizeText(name);

    for (const [key, aliases] of Object.entries(TEAM_ALIASES)) {
        const keyMatches = normalizeText(key) === normalized;

        const aliasMatches = aliases.some(
            alias => normalizeText(alias) === normalized
        );

        if (keyMatches || aliasMatches) {
            names.push(key, ...aliases);
        }
    }

    // محاولة استخراج اسم الفريق من صورة الشعار
    const logoName = getSirTvLogoName(logo);

    if (logoName) {
        names.push(logoName);
    }

    return [
        ...new Set(
            names
                .filter(Boolean)
                .map(name => String(name).trim())
                .filter(Boolean)
        ),
    ];
}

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

// find-stream.cjs قد يطبع رسائل قبل JSON.
// لذلك نبحث عن آخر سطر JSON بدل JSON.parse لجميع المخرجات.
function parseFindStreamOutput(stdout) {
    const lines = String(stdout || '')
        .split(/\r?\n/)
        .map(line => line.trim())
        .filter(Boolean);

    for (let i = lines.length - 1; i >= 0; i--) {
        if (!lines[i].startsWith('{')) continue;

        try {
            return JSON.parse(lines[i]);
        } catch {
            // جرب السطر السابق
        }
    }

    throw new Error('Could not find valid JSON in find-stream output.');
}

async function checkMatch(match) {
    const matchId = match.match_game_id;
    const label = `${match.home_team_name} vs ${match.away_team_name}`;

    try {
        console.log(`\nChecking MatchGame #${matchId}: ${label}`);

        if (!matchId) {
            console.log(`Missing match_game_id: ${label}`);
            return;
        }

        const homeNames = getTeamNames(
            match.home_team_name,
            match.home_team_logo
        );

        const awayNames = getTeamNames(
            match.away_team_name,
            match.away_team_logo
        );

        if (!homeNames.length || !awayNames.length) {
            console.log(`Missing team names: ${label}`);
            return;
        }

        console.log(`Home search names: ${homeNames.join(', ')}`);
        console.log(`Away search names: ${awayNames.join(', ')}`);

        const { stdout } = await run(
            process.execPath,
            [
                'scripts/find-stream.cjs',
                SIRTV_LIST_URL,
                JSON.stringify(homeNames),
                JSON.stringify(awayNames),
            ],
            {
                timeout: 150000,
                maxBuffer: 1024 * 1024,
                windowsHide: true,
            }
        );

        const result = parseFindStreamOutput(stdout);

        // المباراة غير موجودة في قائمة SirTV خلال هذا الفحص.
        // يمكن إعادة فحصها في الدورة القادمة.
        if (result.match_found === false) {
            await api('/api/bot/mark-stream-not-found', {
                method: 'POST',
                body: JSON.stringify({
                    match_game_id: matchId,
                }),
            });

            console.log(`Not found in this cycle; will retry: ${label}`);
            return;
        }

        // نتيجة غير مؤكدة: لا نسجلها كغير موجودة.
        if (result.match_found !== true) {
            console.log(`Could not confirm match status: ${label}`);
            return;
        }

        // المباراة موجودة ولكن رابط البث لم يظهر بعد.
        if (!result.stream_url) {
            console.log(`Match found, stream not ready: ${label}`);
            return;
        }

        const saved = await api('/api/bot/save-stream', {
            method: 'POST',
            body: JSON.stringify({
                match_game_id: matchId,
                stream_url: result.stream_url,
            }),
        });

        console.log(
            `${saved.status}: Stream saved for MatchGame #${matchId}`
        );

    } catch (error) {
        console.error(`Failed: ${label} - ${error.message}`);
    }
}

async function runWorkers(matches) {
    await Promise.all(
        matches.map(match => checkMatch(match))
    );
}

async function main() {
    if (!TOKEN) {
        throw new Error('Missing FOOTLIVE_BOT_TOKEN environment variable.');
    }

    console.log('FootLive SirTV Bot started.');

    const result = await api('/api/bot/stream-candidates');
    const matches = result.matches || [];

    console.log(`Eligible MatchGame matches: ${matches.length}`);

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
