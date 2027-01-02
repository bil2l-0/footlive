@extends('layouts.app')

@section('title', $match->homeTeam->name . ' ضد ' . $match->awayTeam->name . ' | FootLive')

@php
    $h = $match->homeTeam;
    $a = $match->awayTeam;
    $c = $match->competition;

    $logoUrl = static function ($logo) {
        if (!$logo) {
            return null;
        }

        if (\Illuminate\Support\Str::startsWith($logo, ['http://', 'https://', '//', 'data:'])) {
            return $logo;
        }

        return asset(ltrim($logo, '/'));
    };

    $homeLogo = $logoUrl($h->logo);
    $awayLogo = $logoUrl($a->logo);

    $competitionLogo = $c ? $logoUrl($c->emblem) : null;
    $competitionFlag = $c?->country_flag;
    $competitionLabel = $c?->name ?? 'مباراة كرة القدم';

    $others = \App\Models\MatchGame::with(['homeTeam', 'awayTeam', 'competition'])
        ->where('competition_id', $match->competition_id)
        ->where('id', '!=', $match->id)
        ->whereDate('starts_at', $match->starts_at)
        ->orderBy('starts_at')
        ->get();

    // ---------- API DATA (نفس المنطق السابق) ----------
    $statistics = collect($apiData['statistics'] ?? []);

    $homeStatistics = $statistics->first(function ($item) use ($h) {
        $idMatches = $h->api_team_id && (int) ($item['team']['id'] ?? 0) === (int) $h->api_team_id;
        $nameMatches = mb_strtolower(trim((string) data_get($item, 'team.name', ''))) === mb_strtolower(trim($h->name));
        return $idMatches || $nameMatches;
    });

    $awayStatistics = $statistics->first(function ($item) use ($a) {
        $idMatches = $a->api_team_id && (int) ($item['team']['id'] ?? 0) === (int) $a->api_team_id;
        $nameMatches = mb_strtolower(trim((string) data_get($item, 'team.name', ''))) === mb_strtolower(trim($a->name));
        return $idMatches || $nameMatches;
    });

    if (!$homeStatistics && isset($apiData['statistics'][0])) {
        $homeStatistics = $apiData['statistics'][0];
    }

    if (!$awayStatistics && isset($apiData['statistics'][1])) {
        $awayStatistics = $apiData['statistics'][1];
    }

    $homeStats = collect($homeStatistics['statistics'] ?? [])->keyBy('type');
    $awayStats = collect($awayStatistics['statistics'] ?? [])->keyBy('type');

    // SportAPI is primary; the controller supplies API-Football data for missing datasets.
    $hasStats = $homeStats->isNotEmpty() || $awayStats->isNotEmpty();
    $lineups = collect($apiData['lineups'] ?? []);
    // Shots that hit the post or crossbar are not shown in the events.
    $events = collect($apiData['events'] ?? [])->reject(fn ($event) => preg_match('/woodwork|العارضة|القائم/iu', ($event['type'] ?? '') . ' ' . ($event['detail'] ?? '')) === 1)->values();

    // Normalize provider team/player names: providers may append FC/SC or accents.
    $normalizeEventName = static function ($value) {
        $value = mb_strtolower(trim((string) $value));
        $value = \Illuminate\Support\Str::ascii($value);
        $value = preg_replace('/\\b(football club|soccer club|fc|cf|sc|afc|cfc)\\b/i', ' ', $value) ?? $value;
        $value = preg_replace('/[^a-z0-9]/', '', $value) ?? '';
        $aliases = [
            'mancity' => 'manchestercity', 'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited', 'spurs' => 'tottenhamhotspur',
            'tottenham' => 'tottenhamhotspur', 'wolves' => 'wolverhamptonwanderers',
            'psg' => 'parissaintgermain', 'internazionale' => 'inter',
            'intermilan' => 'inter', 'bayernmunchen' => 'bayernmunich',
            'atletico' => 'atleticomadrid', 'atleticodemadrid' => 'atleticomadrid',
            'renaissanceberkane' => 'rsberkane',
            'renaissancesportiveberkane' => 'rsberkane',
        ];
        return $aliases[$value] ?? $value;
    };

    // Never compare provider IDs: SportAPI and API-Football IDs are unrelated.
    $eventBelongsTo = static function ($event, $team) use ($normalizeEventName, $h) {
        $eventTeamName = trim((string) data_get($event, 'team.name', ''));
        if (in_array(mb_strtolower($eventTeamName), ['home', 'away'], true)) {
            return mb_strtolower($eventTeamName) === ($team->id === $h->id ? 'home' : 'away');
        }
        $eventName = $normalizeEventName($eventTeamName);
        $localName = $normalizeEventName($team->name);
        return $eventName !== '' && $localName !== '' && $eventName === $localName;
    };
    $eventSortKey = static fn ($event) => ((int) data_get($event, 'time.elapsed', 0) * 1000) + (int) data_get($event, 'time.extra', 0);
    $homeEvents = $events->filter(fn ($event) => $eventBelongsTo($event, $h))->sortBy($eventSortKey)->values();
    $awayEvents = $events->filter(fn ($event) => $eventBelongsTo($event, $a))->sortBy($eventSortKey)->values();
    $unassignedEvents = $events->reject(fn ($event) => $eventBelongsTo($event, $h) || $eventBelongsTo($event, $a))->values();

    // Goals that really count. A goal cancelled by VAR (or a missed penalty) is never listed.
    $goalText = static fn ($event) => mb_strtolower(($event['detail'] ?? '') . ' ' . ($event['comments'] ?? ''));
    $isCancelledGoal = static fn ($event) => preg_match('/الغي|ألغي|إلغاء|الغاء|ملغ|disallow|cancel|no goal/u', $goalText($event)) === 1;
    $isOwnGoalEvent = static fn ($event) => !empty($event['own_goal']) || preg_match('/ذاتي|عكسي|own.?goal/u', $goalText($event)) === 1;
    $isMissedGoal = static fn ($event) => !empty($event['missed_penalty']) || preg_match('/ضائع|أهدر|اهدر|missed|saved/u', $goalText($event)) === 1;
    $cancelledEvents = $events->filter($isCancelledGoal);
    // Also drop the original entry when the cancellation arrives as a separate event.
    $wasCancelled = static function ($goal) use ($cancelledEvents, $normalizeEventName) {
        $name = $normalizeEventName(data_get($goal, 'player.name', ''));
        return $name !== '' && $cancelledEvents->contains(fn ($c) =>
            $normalizeEventName(data_get($c, 'player.name', '')) === $name
            && abs((int) data_get($c, 'time.elapsed', 0) - (int) data_get($goal, 'time.elapsed', 0)) <= 2);
    };
    $lineupHas = static function ($team, $name) use ($lineups, $eventBelongsTo, $normalizeEventName) {
        $wanted = $normalizeEventName($name);
        foreach ($lineups as $lineup) {
            if ($wanted === '' || !$eventBelongsTo($lineup, $team)) continue;
            foreach (array_merge($lineup['startXI'] ?? [], $lineup['substitutes'] ?? []) as $row) {
                if ($normalizeEventName(data_get($row, 'player.name', '')) === $wanted) return true;
            }
        }
        return false;
    };

    // Each goal is listed under the team that receives it, with its kind (for the ball colour).
    $goalKindsByPlayer = ['home' => [], 'away' => []];
    $goalScorerNames = ['home' => [], 'away' => []];
    $goalScorerEnglishNames = ['home' => [], 'away' => []];
    $goalScorerUrls = ['home' => [], 'away' => []];
    foreach ($events as $goalEvent) {
        if (mb_strtolower(trim((string) ($goalEvent['type'] ?? ''))) !== 'goal') continue;
        if ($isCancelledGoal($goalEvent) || $isMissedGoal($goalEvent) || $wasCancelled($goalEvent)) continue;
        $side = $eventBelongsTo($goalEvent, $h) ? 'home' : ($eventBelongsTo($goalEvent, $a) ? 'away' : null);
        $scorerName = trim((string) data_get($goalEvent, 'player.name', ''));
        $scorerEnglishName = trim((string) data_get($goalEvent, 'player.name_en', ''));
        $kind = 'normal';
        if ($isOwnGoalEvent($goalEvent)) {
            $kind = 'own';
            // The scorer's own lineup decides which team benefits.
            if ($lineupHas($h, $scorerName)) $side = 'away';
            elseif ($lineupHas($a, $scorerName)) $side = 'home';
        } elseif (!empty($goalEvent['penalty']) || preg_match('/جزاء|penalty/u', $goalText($goalEvent))) {
            $kind = 'penalty';
        }
        if (!$side || $scorerName === '') continue;
        $key = mb_strtolower($scorerName);
        $goalKindsByPlayer[$side][$key][] = $kind;
        $goalScorerNames[$side][$key] = $scorerName;
        $goalScorerUrls[$side][$key] = data_get($goalEvent, 'player.name_url');
        if ($scorerEnglishName !== '') $goalScorerEnglishNames[$side][$key] = $scorerEnglishName;
        elseif (!preg_match('/[\x{0600}-\x{06FF}]/u', $scorerName)) $goalScorerEnglishNames[$side][$key] = $scorerName;
    }
    $goalScorers = [
        'home' => collect($goalKindsByPlayer['home'])->map(fn ($kinds, $name) => [
            'name' => $goalScorerNames['home'][$name] ?? $name,
            'name_en' => $goalScorerEnglishNames['home'][$name] ?? null,
            'name_url' => $goalScorerUrls['home'][$name] ?? null,
            'kinds' => $kinds,
        ])->values(),
        'away' => collect($goalKindsByPlayer['away'])->map(fn ($kinds, $name) => [
            'name' => $goalScorerNames['away'][$name] ?? $name,
            'name_en' => $goalScorerEnglishNames['away'][$name] ?? null,
            'name_url' => $goalScorerUrls['away'][$name] ?? null,
            'kinds' => $kinds,
        ])->values(),
    ];
    // Fixed markup only (no data inside), so it is safe to print unescaped.
    $goalBalls = static fn (array $kinds) => implode('', array_map(
        fn ($kind) => '<svg class="fl-ball ' . $kind . '" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="14"/><path d="M16 9l6 4.5-2.3 7h-7.4l-2.3-7zM16 9V3M22 13.500l6-2M19.700 20.500l4 5.500M12.300 20.500l-4 5.500M10 13.500l-6-2"/></svg>',
        array_slice($kinds, 0, 5)
    ));
    $normalizePlayerName = static function ($name) {
        $name = mb_strtolower(trim((string) $name));
        $name = \Illuminate\Support\Str::ascii($name);
        return preg_replace('/[^a-z0-9]/', '', $name) ?? '';
    };
    // A player's own goals are listed under the opponent, but shown beside the player in the lineup.
    $playerGoals = static function ($side, $name) use ($goalKindsByPlayer, $normalizePlayerName) {
        $wanted = $normalizePlayerName($name);
        if ($wanted === '') return [];
        $found = [];
        foreach ($goalKindsByPlayer as $creditedSide => $scorers) {
            foreach ($scorers as $scorer => $kinds) {
                if ($normalizePlayerName($scorer) !== $wanted) continue;
                foreach ($kinds as $kind) {
                    if (($kind === 'own') !== ($creditedSide === $side)) $found[] = $kind;
                }
            }
        }
        return $found;
    };

    // Yellow/red cards of one player, shown beside them in the lineups.
    $playerCards = static function ($side, $name) use ($homeEvents, $awayEvents, $normalizeEventName) {
        $wanted = $normalizeEventName($name);
        if ($wanted === '') return [];
        $cards = [];
        foreach ($side === 'home' ? $homeEvents : $awayEvents as $event) {
            if (($event['type'] ?? '') !== 'Card' || $normalizeEventName(data_get($event, 'player.name', '')) !== $wanted) continue;
            $detail = mb_strtolower((string) ($event['detail'] ?? ''));
            $red = ($event['card'] ?? null) === 'Red' || str_contains($detail, 'red') || str_contains($detail, 'sent off');
            $cards[$red ? 'red' : 'yellow'] = true;
        }
        return array_keys($cards);
    };

    // الإحصائيات المطلوبة؛ القيم التي لا يرسلها المصدر تظهر كـ غير متوفر.
    $statRows = [
        ['key' => 'Ball Possession', 'label' => 'الاستحواذ',            'pct' => true],
        ['key' => 'Total Shots',     'label' => 'التسديدات',            'pct' => false],
        ['key' => 'Shots on Goal',   'label' => 'التسديدات على المرمى', 'pct' => false],
        ['key' => 'Fouls',           'label' => 'الأخطاء',              'pct' => false],
        ['key' => 'Yellow Cards',    'label' => 'البطاقات الصفراء',     'pct' => false],
        ['key' => 'Red Cards',       'label' => 'البطاقات الحمراء',     'pct' => false],
        ['key' => 'Shots off Goal',  'label' => 'التسديدات خارج المرمى', 'pct' => false],
        ['key' => 'Total passes',    'label' => 'إجمالي التمريرات',      'pct' => false],
        ['key' => 'Passes %',        'label' => 'دقة التمرير',           'pct' => true],
        ['key' => 'Goalkeeper Saves','label' => 'تصديات الحارس',         'pct' => false],
    ];

    // Keep missing values missing. Never turn an unavailable statistic into a fake zero.
    $toNumber = static function ($v) {
        if ($v === null || $v === '') return null;
        $v = str_replace('%', '', (string) $v);
        return is_numeric($v) ? (float) $v : null;
    };

    // ---------- حالة المباراة ----------
    $status = strtolower(trim((string) ($match->status ?? '')));
    $scheduledStatuses = ['scheduled', 'not_started', 'not started', 'ns'];
    $liveStatuses = ['live', '1h', '2h', 'ht', 'et', 'bt', 'p', 'live (in play)'];
    $finishedStatuses = ['finished', 'ft', 'aet', 'pen', 'after extra time', 'after penalties'];

    // KoraFor full-time is authoritative even if the scheduled bot missed this fixture.
    $koraGame = data_get($match->korafor_data, 'game', []);
    $koraStatusId = (int) data_get($koraGame, 'statusId', 0);
    $koraStatusText = mb_strtolower((string) data_get($koraGame, 'statusText', ''));
    $koraShortStatus = mb_strtolower((string) data_get($koraGame, 'shortStatusText', ''));
    $koraFinished = $koraStatusId === 3
        || str_contains($koraStatusText, 'انتهت')
        || str_contains($koraStatusText, 'نهاية المباراة')
        || str_contains($koraStatusText, 'finished')
        || str_contains($koraStatusText, 'full time')
        || in_array($koraShortStatus, ['ft', 'finished', 'ended', 'انتهت'], true);
    $competitionName = mb_strtolower((string) ($match->competition?->name ?? ''));
    $isBotolaPro = str_contains($competitionName, 'botola pro')
        || str_contains($competitionName, 'الدوري الوطني الاحترافي')
        || str_contains($competitionName, 'البطولة الاحترافية');

    // Botola Pro uses only the EasyBroadcast event embedded by SNRT Live Arryadia.
    // No YouTube or Clean Player fallback is permitted for Moroccan league fixtures.
    $initialSavedStreamUrl = trim((string) ($match->stream_url ?? ''));
    $savedStreamHost = strtolower((string) parse_url($initialSavedStreamUrl, PHP_URL_HOST));
    $savedStreamPath = (string) parse_url($initialSavedStreamUrl, PHP_URL_PATH);
    $isOfficialSnrtStream = $savedStreamHost === 'snrt.player.easybroadcast.io'
        && preg_match('#^/events/[A-Za-z0-9_-]+/?$#', $savedStreamPath);

    $botolaStreamWindow = $match->starts_at
        && $match->starts_at->gte(now()->subHours(4))
        && $match->starts_at->lte(now()->addMinutes(20));
    $hasStream = $isBotolaPro
        ? ($isOfficialSnrtStream && $botolaStreamWindow)
        : !empty($match->stream_url);
    $kickoffReached = $match->starts_at && $match->starts_at->lte(now());
    $isScheduled = in_array($status, $scheduledStatuses, true);
    // The database status includes the 5-minute full-time grace period; do not bypass it with raw KoraFor status.
    $isFinished = in_array($status, $finishedStatuses, true);
    // Keep a finished match's player for 5 minutes after ended_at; legacy finished rows hide it immediately.
    $playerSecondsLeft = $match->ended_at ? $match->player_seconds_left : 0;
    $showPlayer = !$isFinished || $playerSecondsLeft > 0;
    $isLive = $hasStream && $kickoffReached && !$isFinished;
    $isReady = $hasStream && !$kickoffReached && !$isFinished
        && $match->starts_at && $match->starts_at->lte(now()->addMinutes(15));

    if ($isFinished) {
        $statusText = 'انتهت المباراة';
        $statusClass = 'is-finished';
    } elseif ($isReady) {
        $statusText = $match->starts_at->format('H:i');
        $statusClass = 'is-ready';
    } elseif ($isLive) {
        $statusText = app()->getLocale() === 'ar' ? 'مباشر' : 'LIVE';
        $statusClass = 'is-live';
    } elseif ($isScheduled) {
        $statusText = $match->starts_at->format('H:i');
        $statusClass = 'is-scheduled';
    } elseif (in_array($status, ['postponed', 'pst'], true)) {
        $statusText = 'مؤجلة';
        $statusClass = 'is-unknown';
    } elseif (in_array($status, ['suspended', 'susp'], true)) {
        $statusText = 'متوقفة مؤقتاً';
        $statusClass = 'is-unknown';
    } elseif (in_array($status, ['cancelled', 'canceled', 'canc'], true)) {
        $statusText = 'أُلغيت المباراة';
        $statusClass = 'is-unknown';
    } else {
        $statusText = 'حالة المباراة غير معروفة';
        $statusClass = 'is-unknown';
    }

    // عرض 0 - 0 عندما لا تكون النتيجة مسجلة بعد.
    $na = 'غير متوفر';
    $homeScore = $match->home_score ?? 0;
    $awayScore = $match->away_score ?? 0;
    $penaltyScore = $apiData['fixture']['score']['penalty'] ?? null;

    $localizedName = static function ($person) {
        $arabic = trim((string) data_get($person, 'name', ''));
        $english = trim((string) data_get($person, 'name_en', ''));
        return app()->getLocale() === 'ar'
            ? ($arabic !== '' ? $arabic : $english)
            : ($english !== '' ? $english : $arabic);
    };

    // Lineup names are always English: stored English name, then the provider's URL slug.
    $englishName = static function ($person) {
        foreach ([data_get($person, 'name_en'), data_get($person, 'name')] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && !preg_match('/\p{Arabic}/u', $candidate)) return $candidate;
        }
        $slug = trim(str_replace('-', ' ', urldecode((string) data_get($person, 'name_url'))));
        if ($slug !== '' && !preg_match('/\p{Arabic}/u', $slug)) return ucwords($slug);
        // No English name from any source: keep the original rather than inventing one.
        return trim((string) data_get($person, 'name'));
    };
    // Pitch labels use the surname only (Flashscore style).
    $lineupSurnameFromText = static function ($name) {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        return $parts ? (string) end($parts) : '';
    };
    $lineupSurname = static fn ($person) => $lineupSurnameFromText($englishName($person));

    // ---------- معلومات المباراة ----------

    $roundRaw = $match->round ?? ($apiData['fixture']['league']['round'] ?? null);
    $round = $roundRaw
        ? (preg_match('/^Regular Season\s*-\s*(\d+)$/i', (string) $roundRaw, $roundMatch)
            ? (app()->getLocale() === 'ar' ? 'الجولة ' : 'Round ') . $roundMatch[1]
            : $roundRaw)
        : null;

    $apiVenueName = $apiData['fixture']['venue']['name'] ?? null;
    $apiReferee = $apiData['fixture']['referee'] ?? null;
    // Stadium and referee are shown in English in every language when an English name exists.
    $venueName = $match->stadium_en ?: $apiVenueName ?: $match->stadium ?: $match->venue;
    $venueCity = $apiData['fixture']['venue']['city'] ?? null;
    $venue = $venueName ? ($venueName . ($venueCity ? '، ' . $venueCity : '')) : null;

    $referee = $match->referee_en ?: $apiReferee ?: $match->referee;
    $country = $c->country ?? ($apiData['fixture']['league']['country'] ?? null);

    $infoItems = [
        ['icon' => '🏆', 'label' => 'البطولة',            'value' => $c->name ?? null],
        ['icon' => '🔢', 'label' => 'الجولة',             'value' => $round],
        ['icon' => '📅', 'label' => 'تاريخ المباراة',     'value' => $match->starts_at->locale(app()->getLocale())->translatedFormat(app()->getLocale() === 'ar' ? 'l، j F Y' : 'l, j F Y')],
        ['icon' => '🕘', 'label' => 'التوقيت (المغرب)',   'value' => $match->starts_at->format('H:i')],
        ['icon' => '🏟️', 'label' => 'الملعب',             'value' => $venue],
        ['icon' => '🧑‍⚖️', 'label' => 'الحكم',              'value' => $referee],
        ['icon' => '🌍', 'label' => 'البلد',              'value' => $country],
    ];

    // Goal balls are rendered as SVG so the ball itself changes color (not a badge beside it).
    $eventIcon = static function ($event) {
        $type = $event['type'] ?? '';
        $detail = mb_strtolower((string) ($event['detail'] ?? ''));
        if ($type === 'Goal') {
            if (!empty($event['own_goal']) || str_contains($detail, 'own goal') || str_contains($detail, 'ذاتي') || str_contains($detail, 'عكسي')) return 'goal-own';
            if (!empty($event['penalty']) || str_contains($detail, 'penalty')) return 'goal-penalty';
            return 'goal-normal';
        }
        if ($type === 'Assist') return '🎯';
        if ($type === 'Card') {
            return (($event['card'] ?? null) === 'Red' || str_contains($detail, 'red') || str_contains($detail, 'sent off')) ? '🟥' : '🟨';
        }
        if ($type === 'subst') return '🔄';
        if ($type === 'Shot') return '🎯';
        if ($type === 'Var') return '📺';
        return '•';
    };

    $eventLabel = static function ($event) {
        $type = $event['type'] ?? '';
        $detail = (string) ($event['detail'] ?? '');
        $lowerDetail = mb_strtolower($detail);
        $comments = (string) ($event['comments'] ?? '');
        if ($type === 'Goal') {
            return match (true) {
                !empty($event['own_goal']) || str_contains($lowerDetail, 'own goal') || str_contains($comments, 'عكسي') || str_contains($comments, 'ذاتي') => 'هدف عكسي',
                !empty($event['missed_penalty']) || (str_contains($lowerDetail, 'penalty') && (str_contains($lowerDetail, 'missed') || str_contains($lowerDetail, 'saved'))) => 'ركلة جزاء ضائعة',
                !empty($event['penalty']) || str_contains($lowerDetail, 'penalty') => 'هدف من ركلة جزاء',
                default => 'هدف',
            };
        }
        if ($type === 'Assist') return 'تمريرة حاسمة';
        if ($type === 'Card') {
            $lower = mb_strtolower($detail);
            return (($event['card'] ?? null) === 'Red' || str_contains($lower, 'red') || str_contains($lower, 'sent off'))
                ? 'بطاقة حمراء'
                : 'بطاقة صفراء';
        }
        if ($type === 'subst') return 'تبديل';
        if ($type === 'Var') return 'تقنية الفيديو (VAR)';
        return $detail ?: $type;
    };
@endphp

@push('head')
<style>
.mp {
    --mp-bg: #0a1424;
    --mp-card: #0d1a2e;
    --mp-card-2: #101f36;
    --mp-line: rgba(120, 150, 200, .18);
    --mp-green: var(--green, #00e676);
    --mp-text: #f1f5f9;
    --mp-mute: #8da0bb;
    color: var(--mp-text);
    max-width: 1080px;
    margin-inline: auto;
    font-size: 14px;
}

.mp .crumb {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    color: var(--muted);
    font-size: 13px;
    margin-bottom: 12px;
}
.mp .crumb a:hover { color: var(--mp-green); }

/* ---------- HERO ---------- */
.mp-hero {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--mp-line);
    border-radius: 18px;
    padding: 16px 16px 16px;
    margin-bottom: 14px;
    background:
        radial-gradient(circle at 15% -10%, rgba(120,170,255,.28), transparent 38%),
        radial-gradient(circle at 50% -20%, rgba(255,255,255,.18), transparent 35%),
        radial-gradient(circle at 85% -10%, rgba(120,170,255,.28), transparent 38%),
        linear-gradient(180deg, #0c1c36 0%, #0a1424 60%, #0b3a22 160%);
}
.mp-hero::after {
    content: "";
    position: absolute;
    inset: auto 0 0 0;
    height: 28%;
    background: linear-gradient(180deg, transparent, rgba(0,230,118,.10));
    pointer-events: none;
}
.mp-comp {
    position: relative;
    z-index: 1;
    text-align: center;
    color: var(--mp-mute);
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 10px;
}
.mp-score-row {
    position: relative;
    z-index: 1;
    display: grid;
    direction: ltr;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    grid-template-areas: "home center away";
    /* The row grows with the goalscorer list; team content stays anchored at the top. */
    align-items: stretch;
    gap: 14px;
}
.mp-team {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
    align-self: stretch;
    text-align: center;
    gap: 8px;
    min-width: 0;
    padding: 8px 4px 6px;
    font-weight: 900;
    font-size: clamp(15px, 1.8vw, 21px);
}
/* تثبيت أماكن العناصر صراحةً: المستضيف يسار، النتيجة وسط، الضيف يمين */
.mp-team.home { grid-area: home; }
.mp-center { grid-area: center; }
.mp-team.away { grid-area: away; }
.mp-team span:not(.ph) { unicode-bidi: plaintext; min-width: 0; line-height: 1.25; }
.mp-team img, .mp-team .ph {
    width: 96px; height: 96px; object-fit: contain;
    image-rendering: auto; filter: none; opacity: 1; flex: none;
}
/* حماية: نمنع أي قاعدة من layout أن تكبّر شعارات الفريقين */
.mp .mp-score-row .mp-team img,
.mp .mp-score-row .mp-team .ph {
    width: 96px !important; height: 96px !important;
    max-width: 96px !important; max-height: 96px !important;
    min-width: 0 !important; object-fit: contain;
    image-rendering: auto; filter: none; opacity: 1; flex: none;
}
.mp .mp-pitch-head img, .mp .mp-lu-head img, .mp .pl-logo {
    max-width: 38px !important; max-height: 38px !important;
}
.mp .pm-ph img { max-width: 100% !important; max-height: 100% !important; }
.mp-team .ph {
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--mp-card-2);
    font-size: 28px;
}
.mp-center { text-align: center; align-self: center; }
.mp-score.is-vs {
    font-style: italic;
    color: var(--mp-green);
    text-shadow: 0 0 22px rgba(0,230,118,.55);
    letter-spacing: 0;
}
.mp-meta {
    position: relative; z-index: 1;
    display: flex; justify-content: center; margin-top: 12px;
}
.mp-meta span.pillbox {
    display: inline-flex; flex-wrap: wrap; justify-content: center; gap: 8px 18px;
    padding: 6px 20px; border: 1px solid var(--mp-line); border-radius: 30px;
    color: var(--mp-mute); font-size: 13px; font-weight: 600;
}
.mp-score {
    direction: ltr;
    font-size: clamp(30px, 5vw, 52px);
    font-weight: 900;
    line-height: 1;
    letter-spacing: 2px;
}
.mp-center { display:flex; flex-direction:column; align-items:center; justify-content:center; min-width:0; }
.mp-pill {
    display:inline-flex; align-items:center; justify-content:center; gap:6px;
    margin-top:8px; padding:4px 12px; border-radius:999px;
    font-weight:700; font-size:12px; line-height:1.2;
    white-space:nowrap; max-width:100%;
    color:#04210f; background:linear-gradient(180deg,#19d66f,#0fb85a);
}
.mp-pill-text { unicode-bidi:plaintext; }
.mp-pill-min { direction:ltr; unicode-bidi:isolate; opacity:.9; font-variant-numeric:tabular-nums; }
.mp-pill.is-ready { background: linear-gradient(180deg, #fbbf24, #d97706); color: #241500; }
.mp-pill.is-live { background: linear-gradient(180deg, #ff4d5e, #e0283a); color: #fff; }
.mp-pill.is-live::before {
    content:""; width:7px; height:7px; border-radius:50%;
    background:#fff; flex:none; animation:mp-pulse 1.2s infinite;
}
.mp-pill.is-finished { background: #1b2b45; color: var(--mp-text); }
.mp-pill.is-unknown { background: #4b5563; color: #fff; }
@keyframes mp-pulse { 50% { opacity: .25; } }
.mp-time {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    margin-top: 6px;
    color: var(--mp-text);
    font-weight: 700;
    font-size: 13px;
}
.mp-time svg { width: 16px; height: 16px; }

/* ---------- PLAYER (يظهر فقط عند نجاح تشغيل الرابط) ---------- */
.player {
    position: relative;
    aspect-ratio: 16 / 9;
    display: grid;
    place-items: center;
    border: 1px solid var(--mp-green);
    border-radius: 16px;
    overflow: hidden;
    background: #000;
    margin-bottom: 14px;
}
.player[hidden] { display: none; }
.player-fit { position: absolute; inset: 0; display: grid; place-items: center; background: #000; }
.player-stage { position: relative; width: 100%; aspect-ratio: 16 / 9; background: #000; overflow: hidden; }
/* Keep the embedded player fully interactive: no overlay over video controls. */
.player-stage iframe, .player-stage video { display: block; width: 100%; height: 100%; border: 0; background: #000; }
.player-stage video { object-fit: contain; }
.player-live {
    position: absolute; top: 12px; left: 12px; z-index: 21;
    background: #e0283a; color: #fff; font-weight: 800; font-size: 13px;
    padding: 4px 12px; border-radius: 20px; pointer-events: none;
}
.player-fs {
    position: absolute; bottom: 10px; right: 34px; z-index: 999999;
    width: 42px; height: 42px; opacity: 0;
    border: 1px solid var(--mp-green); border-radius: 10px;
    background: rgba(5, 12, 24, .85); color: #fff; font-size: 22px;
    cursor: pointer; display: grid; place-items: center;
}
.player-fs:hover { background: var(--mp-green); color: #050c18; }
.player:fullscreen, .player:-webkit-full-screen { width: 100%; height: 100%; aspect-ratio: auto; border: 0; border-radius: 0; margin: 0; background: #000; }
.player:fullscreen .player-fit, .player:-webkit-full-screen .player-fit { width: 100%; height: 100%; }
.player:fullscreen .player-stage, .player:-webkit-full-screen .player-stage {
    width: min(100vw, 177.7778vh); height: min(100vh, 56.25vw);
    max-width: 100%; max-height: 100%; aspect-ratio: 16 / 9;
}

/* Finished matches keep all three tabs: statistics, lineups and events. */

/* ---------- TABS ---------- */
.mp-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
    margin-bottom: 12px;
}
.mp-tab {
    display: flex; align-items: center; justify-content: center; gap: 10px;
    padding: 9px 8px;
    border-radius: 12px;
    border: 1px solid var(--mp-line);
    background: var(--mp-bg);
    color: var(--mp-mute);
    font: inherit; font-weight: 800; font-size: 14px;
    cursor: pointer;
    transition: .2s;
}

.mp-tab svg { width: 17px; height: 17px; fill: currentColor; }
.mp-tab:hover { color: var(--mp-text); border-color: var(--mp-green); }
.mp-tab.active {
    color: #fff;
    border-color: var(--mp-green);
    background: linear-gradient(180deg, #14c766, #0a7f40);
    box-shadow: 0 0 22px rgba(0,230,118,.28);
}
.mp-panel {
    display: none;
    background: var(--mp-card);
    border: 1px solid var(--mp-line);
    border-radius: 16px;
    padding: 14px 18px;
    margin-bottom: 16px;
}
.mp-panel.active { display: block; }

.mp-panel-head {
    display: grid;
    direction: ltr;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
}
.mp-panel-title { grid-column:2; grid-row:1; justify-self:center; direction:inherit; text-align:center; font-size: 17px; font-weight: 900; display: flex; align-items: center; gap: 10px; }
.mp-panel-title svg { width: 18px; height: 18px; fill: var(--mp-green); }
.mp-mini-team { display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 13px; min-width: 0; direction:ltr; }
.mp-mini-team img { width: 30px; height: 30px; object-fit: contain; flex:none; }
.mp-panel-head > .mp-mini-team:first-child { grid-column:1; grid-row:1; justify-self:start; justify-content:flex-start; }
.mp-panel-head > .mp-mini-team.away { grid-column:3; grid-row:1; justify-self:end; justify-content:flex-end; flex-direction:row-reverse; text-align:right; }
/* تثبيت ترتيب أعمدة التشكيلة والأحداث: المستضيف أولاً والضيف ثانياً مهما كانت اللغة */
.mp-lineups { direction:ltr !important; }
.mp-lineups .mp-lu { direction:ltr; }
.mp-lineups .mp-lu-head,
.mp-lineups .mp-pl { direction:ltr; }
.mp-lineups .mp-pl .nm { unicode-bidi:plaintext; }
.mp-event-columns { direction:ltr !important; }
.mp-event-team { direction:ltr !important; }
.mp-event-team.home { grid-column:1 !important; grid-row:1; }
.mp-event-team.away { grid-column:2 !important; grid-row:1; }
.mp-event-team-head,
.mp-event-team-head span,
.mp-ev .who,
.mp-ev .sub { unicode-bidi:plaintext; }

/* ---------- STATS ---------- */
.mp-stat {
    display: grid;
    direction: ltr;
    grid-template-columns: minmax(76px, .7fr) minmax(0, 1fr) minmax(120px, 1.2fr) minmax(0, 1fr) minmax(76px, .7fr);
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}
.mp-stat .val { font-weight: 900; font-size: clamp(10px, 1vw, 14px); white-space: nowrap; }
.mp-stat .val.home { text-align: left; }
.mp-stat .val.away { text-align: right; }
.mp-stat .lbl { direction:inherit; text-align: center; font-size: 13px; font-weight: 700; color: var(--mp-text); }
.mp-track { height: 7px; border-radius: 10px; background: #14233b; display: flex; overflow: hidden; }
.mp-track.away { justify-content: flex-end; }
.mp-fill { height: 100%; border-radius: 10px; background: var(--mp-green); }
.mp-fill.away { background: #60a5fa; }
.mp-note {
    display: flex; align-items: center; justify-content: center; gap: 8px;
    margin-top: 10px; padding-top: 12px;
    border-top: 1px solid var(--mp-line);
    color: var(--mp-mute); font-size: 12px;
}
.mp-empty { text-align: center; color: var(--mp-mute); padding: 26px 10px; }

/* ---------- LINEUPS ---------- */
.mp-lineups { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.mp-lu {
    border: 1px solid var(--mp-line);
    background: var(--mp-card-2);
    border-radius: 16px;
    padding: 12px;
    min-width: 0;
}
.mp-lu h3 { font-size: 15px; margin: 0 0 4px; }
.mp-formation { color: var(--mp-green); font-weight: 800; font-size: 14px; margin-bottom: 4px; }
.mp-lu h4 { margin: 16px 0 6px; color: var(--mp-green); font-size: 14px; }
.mp-pl {
    display: flex; align-items: center; gap: 10px;
    padding: 6px 0; border-bottom: 1px solid var(--mp-line); font-size: 13px;
}
.mp-pl:last-child { border-bottom: 0; }
.mp-pl-avatar { width: 38px; height: 38px; border-radius: 50%; overflow: hidden; background: #14233b; border: 1px solid rgba(255,255,255,.25); flex: none; display: grid; place-items: center; }
.mp-pl-avatar img { width: 100%; height: 100%; object-fit: cover; }
.mp-pl-avatar i { display: none; color: #fff; font-style: normal; font-weight: 900; font-size: 16px; }
.mp-pl-avatar:not(:has(img)) i { display: grid; }
.mp-num {
    display: inline-grid; place-items: center; min-width: 28px; height: 28px;
    border-radius: 8px; background: rgba(0,230,118,.12); color: var(--mp-green); font-weight: 800; flex: none;
}
.mp-pl .nm { flex: 1; min-width: 0; font-weight: 700; }
.mp-pl .pos { color: var(--mp-mute); font-size: 12px; }
.mp-rate { background: var(--mp-green); color: #04210f; font-weight: 900; font-size: 12px; padding: 2px 8px; border-radius: 8px; }

/* Flashscore-style lineup details and substitution indicators */
.pm-ph { flex: none; }
.pm-r { z-index: 4; min-width: 25px; text-align: center; box-shadow: 0 2px 5px rgba(0,0,0,.35); }
.pm-sub-icon.out { background: #dc2626; }
.pm-sub-icon.in { background: #16a34a; }
.pm-n { display: flex; flex-direction: column; align-items: center; gap: 2px; }
.pm-sub-detail { display: block; max-width: 100%; color: #fecaca; font-size: 8px; line-height: 1.2; font-weight: 700; }
.mp-lu { box-shadow: 0 8px 22px rgba(0,0,0,.16); }
.mp-lu-head { padding-bottom: 9px; border-bottom: 1px solid var(--mp-line); }
.mp-pl { min-height: 54px; gap: 9px; }
.mp-pl .nm { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; }
.mp-pl .pm-replaced { flex-basis: 100%; margin: 2px 0 0; }
.mp-subs .mp-pl { padding: 8px 6px; border: 1px solid rgba(120,150,200,.12); border-radius: 10px; margin-bottom: 6px; background: rgba(7,16,30,.28); }
.mp-subs .mp-pl:has(.pm-sub-mark) { border-color: rgba(22,163,74,.35); background: rgba(22,163,74,.08); }
@media (max-width:650px) {
    .mp-lu { padding: 10px; }
    .mp-subs { grid-template-columns: 1fr; }
    .mp-pitch-heads { gap: 6px; }
    .mp-pitch-head { align-items: flex-start; }
    .mp-pitch-head .mp-formation { display: inline-block; }
}


/* ---------- PITCH (ملعب واحد للفريقين) ---------- */
.mp-lu-head { direction:ltr; display: flex; align-items: center; gap: 12px; margin-bottom: 8px; }
.mp-lu-head img { width: 34px; height: 34px; object-fit: contain; }
.mp-coach { color: var(--mp-mute); font-size: 12px; margin-top: 2px; }
.mp-subs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 14px; }
.mp-lineups.subs-only { margin-top: 18px; }

.mp-pitch-heads {
    display: grid; grid-template-columns: 1fr 1fr; gap: 10px;
    max-width: 1000px; margin: 0 auto 10px;
}
.mp-pitch-head { display: flex; align-items: center; gap: 10px; font-size: 14px; min-width: 0; }
.mp-pitch-head img { width: 34px; height: 34px; object-fit: contain; flex: none; }
.mp-pitch-head .mp-formation { margin: 0 6px; font-size: 13px; }

/* الملعب أفقي (منظر جانبي): المستضيف يمين، الضيف يسار */
.mp-pitch {
    position: relative;
    direction: ltr;
    max-width: 1000px;
    margin: 0 auto;
    aspect-ratio: 16 / 9;
    border-radius: 14px;
    border: 2px solid rgba(255,255,255,.35);
    overflow: hidden;
    background: repeating-linear-gradient(90deg, #1a7a3c 0 70px, #17703a 70px 140px);
}
.pl-box { position: absolute; top: 24%; bottom: 24%; width: 11%; border: 2px solid rgba(255,255,255,.35); }
.pl-box.a { left: 0; border-left: 0; }
.pl-box.h { right: 0; border-right: 0; }
.pl-mid { position: absolute; top: 0; bottom: 0; left: 50%; border-left: 2px solid rgba(255,255,255,.35); }
.pl-circle {
    position: absolute; left: 50%; top: 50%; height: 32%; aspect-ratio: 1;
    transform: translate(-50%, -50%); border: 2px solid rgba(255,255,255,.35); border-radius: 50%;
}
.pl-logo { position: absolute; top: 8px; width: 38px; height: 38px; object-fit: contain; z-index: 1; opacity: .95; }
.pl-logo.a { left: 8px; }
.pl-logo.h { right: 8px; }

.pm {
    position: absolute;
    left: var(--hx);
    top: var(--hy);
    transform: translate(-50%, -50%);
    width: 86px;
    display: flex; flex-direction: column; align-items: center; gap: 3px;
    text-align: center; z-index: 2;
}
.pm-ph {
    position: relative; width: 44px; height: 44px; border-radius: 50%;
    background: #14233b; border: 2px solid #fff;
    display: grid; place-items: center;
    box-shadow: 0 3px 8px rgba(0,0,0,.4);
}
.pm-ph img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
.pm-ph i { display: none; font-style: normal; font-weight: 800; color: #fff; }
.pm-sub-icon {
    position: absolute; left: -8px; top: -7px; width: 19px; height: 19px;
    display: grid; place-items: center; border-radius: 50%;
    color: #fff; background: #16a34a; border: 1.5px solid #fff;
    box-shadow: 0 1px 4px rgba(0,0,0,.55); z-index: 3;
}
.pm-sub-icon svg { width: 12px; height: 12px; display: block; }
.pm-sub-icon svg path { fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; }
.pm-ph:not(:has(img)) i { display: block; }
.pm-n {
    max-width: 100%; color: #fff; font-weight: 700; font-size: 11px; line-height: 1.2;
    text-shadow: 0 1px 3px rgba(0,0,0,.9);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.pm-n b { font-weight: 500; opacity: .85; }
.pm-r {
    position: absolute; right: -10px; bottom: -4px;
    font-style: normal; font-weight: 800; font-size: 10px; line-height: 1;
    padding: 3px 5px; border-radius: 6px; color: #fff;
}
.pm-r.r-hi { background: #16a34a; }
.pm-r.r-mid { background: #d4a017; }
.pm-r.r-low { background: #ea7a1a; }
.pm-r.r-bad { background: #dc2626; }

@media (max-width: 650px) {
    .pm { width: 76px; }
    .pm-ph { width: 40px; height: 40px; }
    .pm-n { font-size: 10px; }
    .pl-logo { width: 28px; height: 28px; }
    .mp-pitch { aspect-ratio: 1 / 2; max-width: 680px; width: calc(100% + 8px); margin-left: -4px; background: repeating-linear-gradient(180deg, #1a7a3c 0 56px, #17703a 56px 112px); }
    .pm { left: var(--vx); top: var(--vy); }
    .pl-box { left: 24%; right: 24%; top: auto; bottom: auto; width: auto; height: 14%; }
    .pl-box.h { top: 0; right: 24%; border-right: 2px solid rgba(255,255,255,.35); border-top: 0; }
    .pl-box.a { bottom: 0; left: 24%; border-left: 2px solid rgba(255,255,255,.35); border-bottom: 0; }
    .pl-mid { top: 50%; bottom: auto; left: 0; right: 0; border-left: 0; border-top: 2px solid rgba(255,255,255,.35); }
    .pl-circle { height: auto; width: 26%; }
    .pl-logo.h { top: 8px; right: auto; left: 8px; }
    .pl-logo.a { top: auto; bottom: 8px; left: auto; right: 8px; }
    .mp-subs { grid-template-columns: 1fr; }
    .mp-pitch-head { font-size: 12px; }
}

.mp-goal-scorers { display:flex; flex-direction:column; align-items:center; gap:3px; width:100%; max-width:100%; margin-top:2px; color:#cbd5e1; font-size:clamp(8px,1vw,10px); font-weight:600; line-height:1.25; }
.mp-goal-scorers span { overflow-wrap:anywhere; }
.mp-goal-scorers b { color:#4ade80; white-space:nowrap; font-size:10px; }
.pm-sub-mark { display:inline-grid; place-items:center; width:13px; height:13px; margin-inline-start:2px; border-radius:50%; background:#16a34a; color:#fff; font-size:11px; line-height:1; vertical-align:middle; }
.pm-goal-balls { display:inline-block; margin-inline-start:2px; font-size:10px; white-space:nowrap; }
.pm-replaced { display:block; width:max-content; max-width:100%; margin:2px auto 0; padding:2px 5px; border:1px solid rgba(251,113,133,.35); border-radius:5px; background:rgba(127,29,29,.28); color:#fecdd3; font-size:8px; line-height:1.2; font-weight:700; white-space:normal; }
@media(max-width:650px) { .mp-goal-scorers { font-size:8px; } .pm-goal-balls { font-size:8px; } .pm-replaced { font-size:7px; } }

/* ---------- EVENTS ---------- */
.mp-ev {
    display: grid; grid-template-columns: 62px 36px 1fr; align-items: center; gap: 12px;
    padding: 9px 0; border-bottom: 1px solid var(--mp-line); font-size: 13px;
}
.mp-ev:last-child { border-bottom: 0; }
.mp-event-team { margin: 14px 0 18px; }
.mp-event-team-head { direction:ltr; display: flex; align-items: center; gap: 10px; padding: 10px 12px; margin-bottom: 4px; border: 1px solid var(--mp-line); border-radius: 12px; background: var(--mp-card-2); font-weight: 900; }
.mp-event-team-head img { width: 30px; height: 30px; object-fit: contain; }
.mp-event-team-head .ph { width: 30px; height: 30px; display: grid; place-items: center; border-radius: 50%; background: var(--mp-bg); }
.mp-ev .min { color: var(--mp-green); font-weight: 900; white-space:nowrap; }
.mp-ev .ic { font-size: 22px; text-align: center; display:grid; place-items:center; }
.mp-ev .goal-ball { width:25px; height:25px; display:block; }
.mp-ev .goal-ball.normal { color:#f8fafc; }
.mp-ev .goal-ball.penalty { color:#22c55e; }
.mp-ev .goal-ball.own { color:#ef4444; }
.mp-ev .goal-ball circle { fill:currentColor; stroke:#0b1220; stroke-width:1.4; }
.mp-ev .goal-ball path { fill:#111827; stroke:#111827; stroke-width:1; stroke-linejoin:round; }
.mp-ev .who { font-weight: 800; }
.mp-ev .sub { color: var(--mp-mute); font-size: 13px; margin-top: 3px; }

/* ---------- MATCH INFO ---------- */
.mp-info-title { font-size: 17px; font-weight: 900; margin: 4px 0 10px; }
.mp-info {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px;
    margin-bottom: 20px;
}
.mp-info-item {
    display: flex; align-items: center; gap: 14px;
    background: var(--mp-card); border: 1px solid var(--mp-line);
    border-radius: 14px; padding: 10px 14px;
}
.mp-info-item .ic {
    width: 36px; height: 36px; display: grid; place-items: center; flex: none;
    border-radius: 10px; background: rgba(0,230,118,.10); font-size: 18px;
}
.mp-info-item small { display: block; color: var(--mp-mute); font-size: 11px; margin-bottom: 2px; }
.mp-info-item b { font-size: 13px; }
.mp-info-item b.na { color: var(--mp-mute); font-weight: 600; }

/* ---------- OTHER MATCHES (كما كانت) ---------- */
.oth {
    display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 10px;
    padding: 12px 18px; margin-bottom: 10px;
    border: 1px solid var(--border); border-radius: 14px; background: var(--card);
}
.oth:hover { border-color: var(--green); }
.oth .t { font-size: 17px; }
.oth .t img { width: 48px; height: 48px; object-fit: contain; image-rendering: auto; filter: none; opacity: 1; }
.oth .mid { font-size: 18px; padding: 4px 14px; min-width: 90px; }
.oth .mid small { display: block; font-size: 12px; color: var(--muted); font-weight: 500; }

/* ---------- RESPONSIVE ---------- */
@media (max-width: 800px) {
    .mp-score-row { grid-template-columns: 1fr auto 1fr; gap: 6px; }
    .mp-team { flex-direction: column; text-align: center; gap: 8px; }
    .mp-team.away, .mp-team.home { flex-direction: column; justify-content: flex-start; }
    .mp-panel-head { grid-template-columns: 1fr; text-align: center; }
    .mp-panel-head .mp-mini-team { display: none; }
    .mp-panel-title { justify-content: center; }
    .mp-lineups { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .mp-hero { padding: 18px 10px; border-radius: 16px; }
    .mp .mp-score-row .mp-team img, .mp .mp-score-row .mp-team .ph {
        width:64px !important; height:64px !important;
        max-width:64px !important; max-height:64px !important;
    }
    .mp-pill { font-size:11px; padding:3px 10px; gap:5px; }
    .mp-tab { font-size: 14px; padding: 12px 6px; gap: 6px; }
    .mp-tab svg { width: 18px; height: 18px; }
    .mp-panel { padding: 16px 12px; }
    /* رأس الإحصائيات ثابت: المستضيف يسار، العنوان وسط، والضيف يمين */
    .mp-panel-head {
        display:grid;
        direction:ltr !important;
        grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);
        grid-template-rows:auto;
        gap:4px;
        align-items:center;
        text-align:initial;
    }
    .mp-panel-head .mp-panel-title {
        grid-column:2;
        grid-row:1;
        justify-self:center;
        justify-content:center;
        direction:inherit;
        font-size:clamp(11px,3.1vw,14px);
        gap:4px;
        white-space:nowrap;
    }
    .mp-panel-head > .mp-mini-team:first-child,
    .mp-panel-head > .mp-mini-team.away {
        display:flex !important;
        grid-row:1;
        width:auto;
        min-width:0;
        gap:3px;
        direction:ltr !important;
        font-size:clamp(8px,2.5vw,11px);
        line-height:1.2;
    }
    .mp-panel-head > .mp-mini-team:first-child {
        grid-column:1;
        justify-self:start;
        justify-content:flex-start !important;
        flex-direction:row !important;
        text-align:left;
    }
    .mp-panel-head > .mp-mini-team.away {
        grid-column:3;
        justify-self:end;
        justify-content:flex-end !important;
        flex-direction:row-reverse !important;
        text-align:right;
    }
    .mp-panel-head .mp-mini-team img { width:24px; height:24px; flex:none; }
    .mp-panel-head .mp-mini-team span { min-width:0; overflow-wrap:anywhere; }
    .mp-lineups { direction:ltr !important; grid-template-columns:minmax(0,1fr); }
    .mp-lineups .mp-lu { direction:ltr !important; text-align:left; }
    .mp-lu-head { direction:ltr !important; justify-content:flex-start; }
    .mp-event-columns { direction:ltr !important; grid-template-columns:minmax(0,1fr) minmax(0,1fr); }
    .mp-event-columns .mp-event-team.home { grid-column:1 !important; }
    .mp-event-columns .mp-event-team.away { grid-column:2 !important; }
    .mp-event-team { direction:ltr !important; }
    .mp-event-team-head { direction:ltr !important; justify-content:flex-start; }

    /* الإحصائيات في الهاتف تبقى كلها في سطر واحد */
    .mp-stat {
        grid-template-columns: minmax(58px, .8fr) minmax(0, 1.5fr) minmax(58px, .8fr);
        grid-template-areas: "h l a";
        gap: 6px;
        align-items: center;
    }
    .mp-stat .val.home { grid-area: h; text-align: center; white-space: nowrap; font-size: clamp(9px, 2.7vw, 12px); }
    .mp-stat .lbl { grid-area: l; font-size: clamp(10px, 3vw, 13px); white-space: nowrap; }
    .mp-stat .val.away { grid-area: a; text-align: center; white-space: nowrap; font-size: clamp(9px, 2.7vw, 12px); }
    .mp-stat .mp-track { display: none; }
    .oth .t { font-size: 13px; }

    /* [تعديل] المشغل بعرض الشاشة كامل في التليفون.
       ملاحظة: منع السكرول الأفقي كيتدار على html/body (ماشي على .mp) باش المشغل ما يتقصّش */
    html, body { overflow-x: hidden; }
    .player {
        width: 100vw;
        max-width: 100vw;
        margin-inline: calc(50% - 50vw);
        border-radius: 0;
        border-inline: 0;
    }
    .player.is-embed {
        aspect-ratio: auto;
        height: min(100vw, 75vh);
        min-height: 360px;
    }
    .player.is-embed .player-stage { aspect-ratio: auto; width: 100%; height: 100%; }

    /* ملء الشاشة يبقى كما كان */
    .player:fullscreen, .player:-webkit-full-screen,
    .player.is-embed:fullscreen, .player.is-embed:-webkit-full-screen {
        width: 100%; max-width: none; height: 100%; min-height: 0; margin: 0; aspect-ratio: auto;
    }
    .player.is-embed:fullscreen .player-stage, .player.is-embed:-webkit-full-screen .player-stage {
        width: min(100vw, 177.7778vh); height: min(100vh, 56.25vw); aspect-ratio: 16 / 9;
    }
}

/* On phones, keep each team's substitutes in its own half: home left, away right. */
@media (max-width: 650px) {
    .mp-lineups.subs-only {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px;
    }
    .mp-lineups.subs-only .mp-lu { padding: 8px 6px; }
    .mp-lineups.subs-only .mp-lu-head { gap: 5px; }
    .mp-lineups.subs-only .mp-lu-head img { width: 24px; height: 24px; }
    .mp-lineups.subs-only .mp-lu-head h3 { font-size: 11px; }
    .mp-lineups.subs-only .mp-lu h4 { font-size: 11px; margin: 10px 0 6px; }
    .mp-lineups.subs-only .mp-pl { gap: 4px; font-size: 10px; min-height: 34px; }
    .mp-lineups.subs-only .mp-num { min-width: 21px; height: 22px; font-size: 9px; border-radius: 6px; }
    .mp-lineups.subs-only .mp-pl-avatar { width: 27px; height: 27px; }
    .mp-lineups.subs-only .mp-pl .nm { font-size: 10px; overflow-wrap: anywhere; }
}

/* Match events: both teams stay side by side in the same grid row. */
.mp-event-columns {
    position:relative;
    display:grid;
    grid-template-columns:minmax(0,1fr) minmax(0,1fr);
    align-items:start;
    gap:22px;
    direction:ltr;
}
.mp-event-columns::before {
    content:"";
    position:absolute;
    top:58px;
    bottom:0;
    left:50%;
    width:1px;
    background:linear-gradient(to bottom,rgba(0,230,118,.55),rgba(120,150,200,.12));
    transform:translateX(-50%);
    pointer-events:none;
}
.mp-event-team { margin:0; min-width:0; direction:rtl; }
.mp-event-team.home { grid-column:1; grid-row:1; }
.mp-event-team.away { grid-column:2; grid-row:1; }
.mp-event-team-head { min-width:0; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
.mp-event-team-head span { min-width:0; overflow:hidden; text-overflow:ellipsis; }
.mp-ev {
    grid-template-columns:42px 25px minmax(0,1fr);
    gap:5px;
    padding:8px 0;
    font-size:clamp(10px,1.05vw,12px);
}
.mp-ev .ic { font-size:19px; }
.mp-ev .goal-ball { width:22px; height:22px; }
.mp-ev .sub { font-size:clamp(9px,.95vw,11px); line-height:1.35; }
.mp-ev .who { overflow-wrap:anywhere; }
.mp-player-out { color:#fb7185; display:block; }
.mp-player-in { color:#4ade80; display:block; margin-top:3px; }
@media (max-width:650px) {
    .mp-event-columns { gap:12px; }
    .mp-event-columns::before { top:48px; }
    .mp-event-team-head { gap:4px; padding:6px 4px; font-size:clamp(9px,2.7vw,11px); }
    .mp-event-team-head img, .mp-event-team-head .ph { width:21px; height:21px; flex:none; }
    .mp-ev { grid-template-columns:27px 19px minmax(0,1fr); gap:3px; padding:7px 0; font-size:clamp(8px,2.45vw,10px); }
    .mp-ev .ic { font-size:15px; }
    .mp-ev .goal-ball { width:18px; height:18px; }
    .mp-ev .sub { font-size:clamp(8px,2.2vw,9px); }
    .mp-event-team-head span { overflow-wrap:anywhere; white-space:normal; }
}

/* Bigger pitch so player names stay readable. */
.mp-pitch { aspect-ratio: 16 / 10; }
@media (max-width:650px) {
    .mp-pitch { aspect-ratio: 1 / 2.3; width: calc(100vw - 8px); margin-inline: calc(50% - 50vw + 4px); }
    .pm { width: 88px; }
    .pm-n { font-size: 11px; }
}

/* Team crest at the outer edge, name beside it (home left, away right). */
.mp-lineups .mp-lu.away .mp-lu-head { flex-direction: row-reverse; }
/* Substitutes: portraits sit at the OUTER edge of each team column,
   with the player name immediately beside each portrait. */
.mp-lineups .mp-subs { grid-template-columns: minmax(0, 1fr); }
.mp-lineups .mp-subs .mp-pl {
    display: grid;
    grid-template-columns: 38px 28px minmax(0, 1fr);
    align-items: center;
    gap: 8px;
    min-width: 0;
    margin: 0;
    padding: 10px 2px;
    border: 0;
    border-bottom: 1px solid var(--mp-line);
    border-radius: 0;
    background: none;
}
.mp-lineups .mp-subs .mp-pl:last-child { border-bottom: 0; }
.mp-lineups .mp-subs .mp-pl .mp-pl-avatar { grid-column: 1; grid-row: 1; }
.mp-lineups .mp-subs .mp-pl .mp-num {
    grid-column: 2; grid-row: 1;
    min-width: 0; background: none; border: 0; color: var(--mp-mute);
}
.mp-lineups .mp-subs .mp-pl .nm {
    grid-column: 3; grid-row: 1;
    min-width: 0; justify-content: flex-start; text-align: left;
}
/* Away column: name first, then number, portrait at the far-right edge. */
.mp-lineups .mp-lu.away .mp-subs .mp-pl {
    grid-template-columns: minmax(0, 1fr) 28px 38px;
}
.mp-lineups .mp-lu.away .mp-subs .mp-pl .nm {
    grid-column: 1; text-align: right; justify-content: flex-end;
}
.mp-lineups .mp-lu.away .mp-subs .mp-pl .mp-num { grid-column: 2; }
.mp-lineups .mp-lu.away .mp-subs .mp-pl .mp-pl-avatar { grid-column: 3; }
/* In the single-pitch layout the home and away columns are visually swapped. */
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl {
    grid-template-columns: minmax(0, 1fr) 28px 38px;
}
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .nm { grid-column: 1; text-align: right; justify-content: flex-end; }
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .mp-num { grid-column: 2; }
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .mp-pl-avatar { grid-column: 3; }
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl {
    grid-template-columns: 38px 28px minmax(0, 1fr);
}
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .mp-pl-avatar { grid-column: 1; }
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .mp-num { grid-column: 2; }
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .nm { grid-column: 3; text-align: left; justify-content: flex-start; }
/* Red substitution label: only as wide as its text, BELOW the player's name. */
.mp-lineups .mp-subs .mp-pl .nm .pm-replaced {
    display: block;
    flex: 0 0 auto;
    width: fit-content;
    max-width: 100%;
    margin: 0 auto 0 0;
    white-space: normal;
    box-sizing: border-box;
}
.mp-lineups .mp-subs .mp-pl .nm {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 3px;
}
.mp-lineups .mp-lu.away .mp-subs .mp-pl .nm,
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .nm {
    align-items: stretch;
    text-align: right;
}
/* Keep the label on the same side as the name. */
.mp-lineups .mp-lu.away .mp-subs .mp-pl .nm .pm-replaced,
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .nm .pm-replaced { margin: 0 0 0 auto; }
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .nm .pm-replaced { margin: 0 auto 0 0; }
/* Desktop pitch is horizontal with home on the right: put each team on its own side, crest at the outer edge. */
.mp-event-team.away .mp-event-team-head {
    flex-direction: row-reverse !important;
    justify-content: flex-start !important;
    text-align: right;
}
.mp-event-team.away .mp-ev {
    direction: rtl !important;
    text-align: right;
}
.mp-event-team.away .mp-ev * { unicode-bidi: plaintext; }
.mp-event-team.away .mp-ev .min { direction: ltr; }

@media (min-width:651px) {
    .mp-pitch, .mp-pitch-heads { max-width: 850px; margin-inline: auto; }
}

@media (min-width:651px) {
    .mp-pitch-heads .mp-pitch-head:first-child { order: 2; flex-direction: row-reverse; text-align: right; }
}

/* Substitutes look the same on phones and desktop: away left, home right,
   portraits at the outer edges with the name beside them. */
.mp-lineups.subs-only .mp-lu.home { order: 2; }
.mp-lineups.subs-only .mp-lu.home .mp-lu-head { flex-direction: row-reverse; }
.mp-lineups.subs-only .mp-lu.away .mp-lu-head { flex-direction: row; }

/* Phones: use the full screen width so names only wrap between words. */
@media (max-width:650px) {
    .mp-lineups.subs-only { width: calc(100vw - 8px); margin-inline: calc(50% - 50vw + 4px); gap: 6px; }
    .mp-lineups.subs-only .mp-lu { padding: 8px 4px; min-width: 0; }
    .mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl { grid-template-columns: 28px 16px minmax(0, 1fr); gap: 4px; padding: 7px 0; }
    .mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl { grid-template-columns: minmax(0, 1fr) 16px 28px; gap: 4px; padding: 7px 0; }
    .mp-lineups.subs-only .mp-pl-avatar { width: 28px; height: 28px; }
    .mp-lineups.subs-only .mp-subs .mp-num { min-width: 0; padding: 0; justify-content: center; text-align: center; }
    .mp-lineups.subs-only .mp-pl .nm { font-size: 11px; line-height: 1.35; overflow-wrap: break-word; word-break: normal; }
    .mp-lineups.subs-only .mp-pl .nm .pm-replaced { font-size: 8px; line-height: 1.3; padding: 2px 4px; }
    .mp-lineups.subs-only .mp-lu.away .mp-pl .nm .pm-sub-mark { align-self: flex-start; }
    .mp-lineups.subs-only .mp-lu.home .mp-pl .nm .pm-sub-mark { align-self: flex-end; }
}
/* Yellow/red cards in the lineups. */
.pm-cards { display: inline-flex; gap: 2px; vertical-align: middle; }
.pm-card { display: inline-block; width: 9px; height: 13px; border-radius: 2px; box-shadow: 0 1px 3px rgba(0,0,0,.55); }
.pm-card.yellow { background: #facc15; }
.pm-card.red { background: #dc2626; }
.pm-cards.on-photo { position: absolute; top: -6px; right: -8px; z-index: 3; }
.mp-lineups .pm-name { display: block; }
/* Goal balls: white normal, green penalty, red own goal. */
.fl-ball { display: inline-block; width: 11px; height: 11px; vertical-align: -2px; margin-inline-start: 1px; color: #f8fafc; }
.fl-ball.penalty { color: #22c55e; }
.fl-ball.own { color: #ef4444; }
.fl-ball circle { fill: currentColor; stroke: #0b1220; stroke-width: 2; }
.fl-ball path { fill: #111827; stroke: #111827; stroke-width: 2; stroke-linejoin: round; }
/* Substitution mark and goal ball sit directly under the name, on the name's side. */
.mp-lineups .mp-subs .mp-pl .nm .pm-sub-mark,
.mp-lineups .mp-subs .mp-pl .nm .pm-goal-balls { align-self: flex-start; }
.mp-lineups .mp-lu.away .mp-subs .mp-pl .nm .pm-sub-mark,
.mp-lineups .mp-lu.away .mp-subs .mp-pl .nm .pm-goal-balls,
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .nm .pm-sub-mark,
.mp-lineups.subs-only .mp-lu.home .mp-subs .mp-pl .nm .pm-goal-balls { align-self: flex-end; }
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .nm .pm-sub-mark,
.mp-lineups.subs-only .mp-lu.away .mp-subs .mp-pl .nm .pm-goal-balls { align-self: flex-start; }
</style>
@endpush

@section('content')
<div class="mp">

    <nav class="crumb">
        <a href="{{ url('/') }}">🏠</a> ›
        <a href="{{ route('competition.show', $match->competition_id) }}">{{ $c->name ?? 'البطولة' }}</a> ›
        <span>{{ $h->name }} ضد {{ $a->name }}</span>
    </nav>

    {{-- HERO: الفريقان + النتيجة + الحالة (يتحدث تلقائياً) --}}
    <div id="mp-hero">
        <section class="mp-hero">
            <div class="mp-comp" style="display:flex;align-items:center;justify-content:center;gap:9px;">
                @if($competitionLogo)
                    <span style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;padding:3px;background:#fff;border-radius:6px;">
                        <img src="{{ $competitionLogo }}" alt="{{ $competitionLabel }}" style="width:100%;height:100%;object-fit:contain;">
                    </span>
                @endif
                <span>{{ $competitionLabel }}</span>
            </div>

            <div class="mp-score-row">
                <div class="mp-team home">
                    @if($homeLogo)
                        <img src="{{ $homeLogo }}" alt="{{ $h->name }}" width="64" height="64" loading="eager" decoding="async">
                    @else
                        <span class="ph">{{ mb_substr($h->name, 0, 1) }}</span>
                    @endif
                    <span>{{ $h->name }}</span>
                    @if($goalScorers['home']->isNotEmpty())<div class="mp-goal-scorers">@foreach($goalScorers['home'] as $scorer)<span>{{ $englishName($scorer) }} <b>{!! $goalBalls($scorer['kinds']) !!}</b></span>@endforeach</div>@endif
                </div>

                <div class="mp-center">
                    <div class="mp-score">{{ $homeScore }} - {{ $awayScore }}</div>
                    @if(is_array($penaltyScore) && isset($penaltyScore['home'], $penaltyScore['away']))
                        <small class="mp-penalty-score">ضربات الترجيح: {{ $penaltyScore['home'] }} - {{ $penaltyScore['away'] }}</small>
                    @endif
                    <span class="mp-pill {{ $statusClass }}" @if($isLive) dir="auto" @endif>{{ $statusText }}</span>
                </div>

                <div class="mp-team away">
                    @if($awayLogo)
                        <img src="{{ $awayLogo }}" alt="{{ $a->name }}" width="64" height="64" loading="eager" decoding="async">
                    @else
                        <span class="ph">{{ mb_substr($a->name, 0, 1) }}</span>
                    @endif
                    <span>{{ $a->name }}</span>
                    @if($goalScorers['away']->isNotEmpty())<div class="mp-goal-scorers">@foreach($goalScorers['away'] as $scorer)<span>{{ $englishName($scorer) }} <b>{!! $goalBalls($scorer['kinds']) !!}</b></span>@endforeach</div>@endif
                </div>
            </div>

            <div class="mp-meta">
                <span class="pillbox">
                    <span>📅 {{ $match->starts_at->locale(app()->getLocale())->translatedFormat(app()->getLocale() === 'ar' ? 'l، j F Y' : 'l, j F Y') }}</span>
                    <span>🕘 {{ $match->starts_at->format('H:i') }} توقيت المغرب</span>
                </span>
            </div>
        </section>
    </div>

    {{-- PLAYER: embed streams are present in the initial HTML; HLS/media use the player script. --}}
    @if($showPlayer)
        @php
            $initialStreamUrl = $isBotolaPro && (!$isOfficialSnrtStream || !$botolaStreamWindow)
                ? ''
                : $initialSavedStreamUrl;
            $initialStreamIsFile = (bool) preg_match('/\\.(m3u8|mp4|webm|ogg)(?:$|[?#])/i', $initialStreamUrl);
            $initialStreamIsHls = (bool) preg_match('/\\.m3u8(?:$|[?#])/i', $initialStreamUrl);
            $initialStreamIsHttp = (bool) filter_var($initialStreamUrl, FILTER_VALIDATE_URL)
                && in_array(parse_url($initialStreamUrl, PHP_URL_SCHEME), ['http', 'https'], true);
        @endphp
        @if($initialStreamIsHttp)
            @push('head')
                <link rel="preconnect" href="{{ parse_url($initialStreamUrl, PHP_URL_SCHEME) . '://' . parse_url($initialStreamUrl, PHP_URL_HOST) }}" crossorigin>
                <link rel="dns-prefetch" href="{{ parse_url($initialStreamUrl, PHP_URL_SCHEME) . '://' . parse_url($initialStreamUrl, PHP_URL_HOST) }}">
            @endpush
        @endif
        <div id="live-player-box">
            <div class="player {{ $initialStreamIsHttp && !$initialStreamIsFile ? 'is-embed' : '' }}"
                 id="match-player"
                 {{ $initialStreamIsHttp && !$initialStreamIsFile ? '' : 'hidden' }}
                 data-stream-url="{{ $initialStreamUrl }}"
                 data-match-status="{{ $isLive ? 'live' : ($isReady ? 'ready' : $status) }}">
                @if($initialStreamIsHttp && !$initialStreamIsFile)
                    <div class="player-fit">
                        <div class="player-stage">
                            <iframe src="{{ $initialStreamUrl }}"
                                    loading="eager"
                                    fetchpriority="high"
                                    title="مشغل المباراة"
                                    allow="autoplay; fullscreen; encrypted-media; picture-in-picture"
                                    allowfullscreen
                                    referrerpolicy="strict-origin-when-cross-origin"></iframe>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        @if($isFinished)
            <script>
                setTimeout(function () {
                    var box = document.getElementById('live-player-box');
                    if (box) box.remove();
                }, {{ $playerSecondsLeft * 1000 }});
            </script>
        @endif
    @endif

    {{-- DATA: تبويبات الإحصائيات / التشكيلة / الأحداث + معلومات المباراة --}}
    <div id="mp-data" class="{{ $isFinished ? 'is-finished' : '' }}">

        <div class="mp-tabs" role="tablist">
            <button type="button" class="mp-tab active" data-tab="stats" role="tab">
                <svg viewBox="0 0 24 24"><path d="M4 20V10h4v10H4zm6 0V4h4v16h-4zm6 0v-7h4v7h-4z"/></svg>
                الإحصائيات
            </button>
            <button type="button" class="mp-tab" data-tab="lineups" role="tab">
                <svg viewBox="0 0 24 24"><path d="M9 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7zm6.5 0a3 3 0 100-6 3 3 0 000 6zM9 13c-3 0-6 1.5-6 4v2h12v-2c0-2.5-3-4-6-4zm6.5.5c-.4 0-.8 0-1.2.1 1.2.9 1.9 2.1 1.9 3.4v2h5v-2c0-2-2.5-3.5-5.7-3.5z"/></svg>
                التشكيلة
            </button>
            <button type="button" class="mp-tab" data-tab="events" role="tab">
                <svg viewBox="0 0 24 24"><path d="M7 2v2H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V6a2 2 0 00-2-2h-2V2h-2v2H9V2H7zm-2 8h14v10H5V10z"/></svg>
                الأحداث
            </button>
        </div>

        {{-- STATS --}}
        <section class="mp-panel active" data-panel="stats">
            <div class="mp-panel-head">
                <div class="mp-mini-team">
                    @if($homeLogo)<img src="{{ $homeLogo }}" alt="">@endif
                    <span>{{ $h->name }}</span>
                </div>
                <h2 class="mp-panel-title" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
                    <svg viewBox="0 0 24 24"><path d="M4 20V10h4v10H4zm6 0V4h4v16h-4zm6 0v-7h4v7h-4z"/></svg>
                    {{ app()->getLocale() === 'ar' ? 'الإحصائيات' : 'Statistics' }}
                </h2>
                <div class="mp-mini-team away">
                    @if($awayLogo)<img src="{{ $awayLogo }}" alt="">@endif
                    <span>{{ $a->name }}</span>
                </div>
            </div>

            @foreach($statRows as $row)
                @php
                    $hv = data_get($homeStats->get($row['key']), 'value');
                    $av = data_get($awayStats->get($row['key']), 'value');

                    $hn = $toNumber($hv);
                    $an = $toNumber($av);
                    $sum = ($hn ?? 0) + ($an ?? 0);

                    $hp = $sum > 0 && $hn !== null ? round(($hn / $sum) * 100) : 0;
                    $ap = $sum > 0 && $an !== null ? round(($an / $sum) * 100) : 0;

                    $hShow = $hn === null ? '—' : ($row['pct'] ? (int) $hn . '%' : (int) $hn);
                    $aShow = $an === null ? '—' : ($row['pct'] ? (int) $an . '%' : (int) $an);
                @endphp

                <div class="mp-stat">
                    <span class="val home">{{ $hShow }}</span>
                    <div class="mp-track home"><div class="mp-fill" style="width: {{ $hp }}%"></div></div>
                    <span class="lbl" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">{{ $row['label'] }}</span>
                    <div class="mp-track away"><div class="mp-fill away" style="width: {{ $ap }}%"></div></div>
                    <span class="val away">{{ $aShow }}</span>
                </div>
            @endforeach


        </section>

        {{-- LINEUPS --}}
        <section class="mp-panel" data-panel="lineups">
            <div class="mp-panel-head">
                <div></div>
                <h2 class="mp-panel-title">
                    <svg viewBox="0 0 24 24"><path d="M9 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7zm6.5 0a3 3 0 100-6 3 3 0 000 6zM9 13c-3 0-6 1.5-6 4v2h12v-2c0-2.5-3-4-6-4zm6.5.5c-.4 0-.8 0-1.2.1 1.2.9 1.9 2.1 1.9 3.4v2h5v-2c0-2-2.5-3.5-5.7-3.5z"/></svg>
                    Lineups
                </h2>
                <div></div>
            </div>

            @if($lineups->isNotEmpty())
                @php
                    // Match each team independently. Provider team names may differ slightly
                    // (FC/SC, accents, punctuation), so use normalized names and a safe unused index fallback.
                    $normalizeTeamName = static function ($name) {
                        $name = mb_strtolower(trim((string) $name));
                        $name = \Illuminate\Support\Str::ascii($name);
                        return preg_replace('/[^a-z0-9]/', '', $name) ?? '';
                    };
                    $usedLineupIndexes = [];
                    $findLineup = static function ($team, $preferredIndex) use ($lineups, $normalizeTeamName, &$usedLineupIndexes) {
                        $wantedName = $normalizeTeamName($team->name);
                        $found = $lineups->first(function ($item, $index) use ($team, $wantedName, $normalizeTeamName, &$usedLineupIndexes) {
                            if (isset($usedLineupIndexes[$index])) return false;
                            $providerId = (int) data_get($item, 'team.id', 0);
                            $teamId = (int) ($team->api_team_id ?? 0);
                            $providerName = $normalizeTeamName(data_get($item, 'team.name', ''));
                            return ($teamId > 0 && $providerId === $teamId)
                                || ($wantedName !== '' && $providerName === $wantedName);
                        });
                        if ($found !== null) {
                            $index = $lineups->search(fn ($item) => $item === $found);
                            if ($index !== false) $usedLineupIndexes[$index] = true;
                            return $found;
                        }

                        if (isset($lineups[$preferredIndex]) && !isset($usedLineupIndexes[$preferredIndex])) {
                            $usedLineupIndexes[$preferredIndex] = true;
                            return $lineups[$preferredIndex];
                        }
                        return null;
                    };

                    $homeLineup = $findLineup($h, 0);
                    $awayLineup = $findLineup($a, 1);

                    // يحوّل startXI إلى صفوف حسب grid (حارس = الصف 1)
                    $buildRows = static function ($lineup) {
                        $xi = collect($lineup['startXI'] ?? [])->pluck('player')->filter();
                        if ($xi->isEmpty()) {
                            return null;
                        }
                        $ok = $xi->every(function ($p) {
                            return !empty($p['grid']) && str_contains($p['grid'], ':');
                        });
                        if (!$ok) {
                            return null;
                        }
                        $map = [];
                        foreach ($xi as $p) {
                            [$gr, $gc] = array_map('intval', explode(':', $p['grid']));
                            $map[$gr][$gc] = $p;
                        }
                        ksort($map);
                        foreach ($map as $gr => $cols) {
                            ksort($cols);
                            $map[$gr] = array_values($cols);
                        }
                        return array_values($map);
                    };

                    $homeRows = $homeLineup ? $buildRows($homeLineup) : null;
                    $awayRows = $awayLineup ? $buildRows($awayLineup) : null;

                    // Keep the original starter in their pitch position and mark the substitution.
                    // The incoming player is shown in the substitutes list below, as on Flashscore.
                    $applySubstitutions = static function ($rows, $lineup, $teamEvents) use ($normalizeEventName) {
                        if (!$rows || !$lineup) return $rows;
                        foreach ($teamEvents->where('type', 'subst') as $event) {
                            $outName = trim((string) data_get($event, 'player.name', data_get($event, 'player_out.name', '')));
                            $inName = trim((string) data_get($event, 'assist.name', data_get($event, 'player_in.name', data_get($event, 'substitution.player_in.name', ''))));
                            if ($outName === '' || $inName === '') continue;
                            foreach ($rows as &$row) {
                                foreach ($row as &$player) {
                                    if ($normalizeEventName($player['name'] ?? '') !== $normalizeEventName($outName)) continue;
                                    $player['_substituted_out'] = true;
                                    $player['_substituted_by'] = $inName;
                                    $player['_substitution_minute'] = data_get($event, 'time.elapsed');
                                    break 2;
                                }
                                unset($player);
                            }
                            unset($row);
                        }
                        return $rows;
                    };

                    $homeRows = $applySubstitutions($homeRows, $homeLineup, $homeEvents);
                    $awayRows = $applySubstitutions($awayRows, $awayLineup, $awayEvents);

                    // Carry substitution metadata into the actual lineup lists.
                    $annotateLineupSubstitutions = static function ($lineup, $teamEvents) use ($normalizeEventName) {
                        if (!$lineup) return $lineup;
                        foreach ($teamEvents->filter(fn ($event) => mb_strtolower((string) ($event['type'] ?? '')) === 'subst') as $event) {
                            $outName = trim((string) data_get($event, 'player.name', data_get($event, 'player_out.name', '')));
                            $inName = trim((string) data_get($event, 'assist.name', data_get($event, 'player_in.name', data_get($event, 'substitution.player_in.name', ''))));
                            $outKey = $normalizeEventName($outName);
                            $inKey = $normalizeEventName($inName);
                            if ($outKey === '' || $inKey === '') continue;
                            foreach ($lineup['startXI'] ?? [] as $index => $entry) {
                                if ($normalizeEventName(data_get($entry, 'player.name', '')) === $outKey) {
                                    $lineup['startXI'][$index]['player']['_substituted_out'] = true;
                                    $lineup['startXI'][$index]['player']['_substituted_by'] = $inName;
                                    $lineup['startXI'][$index]['player']['_substitution_minute'] = data_get($event, 'time.elapsed');
                                }
                            }
                            foreach ($lineup['substitutes'] ?? [] as $index => $entry) {
                                if ($normalizeEventName(data_get($entry, 'player.name', '')) === $inKey) {
                                    $lineup['substitutes'][$index]['player']['_substituted_in'] = true;
                                    $lineup['substitutes'][$index]['player']['_replaced_player_name'] = $outName;
                                    $lineup['substitutes'][$index]['player']['_substitution_minute'] = data_get($event, 'time.elapsed');
                                }
                            }
                        }
                        return $lineup;
                    };
                    $homeLineup = $annotateLineupSubstitutions($homeLineup, $homeEvents);
                    $awayLineup = $annotateLineupSubstitutions($awayLineup, $awayEvents);

                    // Keep used substitutes in the bench list: their green substitution mark
                    // and "بدل ..." label show who entered and whom they replaced.
                    $singlePitch = (bool) ($homeRows || $awayRows);

                    $namesByRaw = collect([$homeLineup, $awayLineup])->filter()
                        ->flatMap(fn ($l) => array_merge($l['startXI'] ?? [], $l['substitutes'] ?? []))
                        ->mapWithKeys(fn ($e) => [trim((string) data_get($e, 'player.name')) => $englishName($e['player'] ?? [])]);
                    $englishRaw = static fn ($raw) => $namesByRaw[trim((string) $raw)] ?? $raw;
                    $teamEnglish = static fn ($lineup, $team) => $englishName($lineup['team'] ?? []) ?: $team->name;

                    $ratingClass = static function ($r) {
                        $r = (float) $r;
                        return $r >= 7 ? 'r-hi' : ($r >= 6.5 ? 'r-mid' : ($r >= 6 ? 'r-low' : 'r-bad'));
                    };
                @endphp

                @if($singlePitch)
                    <div class="mp-pitch-heads" dir="ltr">
                        @foreach([
                            ['team' => $h, 'logo' => $homeLogo, 'lineup' => $homeLineup],
                            ['team' => $a, 'logo' => $awayLogo, 'lineup' => $awayLineup],
                        ] as $pitchTeam)
                            <div class="mp-pitch-head">
                                @if($pitchTeam['logo'])<img src="{{ $pitchTeam['logo'] }}" alt="" onerror="this.style.display='none'">@endif
                                <div>
                                    <b>{{ $teamEnglish($pitchTeam['lineup'], $pitchTeam['team']) }}</b>
                                    @if(!empty($pitchTeam['lineup']['formation']))
                                        <span class="mp-formation" dir="ltr">{{ $pitchTeam['lineup']['formation'] }}</span>
                                    @endif
                                    @if(!empty($pitchTeam['lineup']['coach']['name']))
                                        <div class="mp-coach">Manager: {{ $pitchTeam['lineup']['coach']['name'] }}</div>
                                    @elseif(empty($pitchTeam['lineup']))
                                        <div class="mp-coach">Waiting for lineups</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mp-pitch" dir="ltr">
                        <div class="pl-box a"></div>
                        <div class="pl-box h"></div>
                        <div class="pl-mid"></div>
                        <div class="pl-circle"></div>

                        @if($homeLogo)
                            <img class="pl-logo h" src="{{ $homeLogo }}" alt="" onerror="this.style.display='none'">
                        @endif
                        @if($awayLogo)
                            <img class="pl-logo a" src="{{ $awayLogo }}" alt="" onerror="this.style.display='none'">
                        @endif

                        @foreach([['rows' => $homeRows ?? [], 'side' => 'home'], ['rows' => $awayRows ?? [], 'side' => 'away']] as $team)
                            @php $rowCount = count($team['rows']); @endphp
                            @foreach($team['rows'] as $ri => $players)
                                @php
                                    $step = $rowCount > 1 ? 38 / ($rowCount - 1) : 0;
                                    $d = 7 + $ri * $step;           // البعد عن خط المرمى الخاص بالفريق
                                    $n = count($players);
                                @endphp
                                @foreach($players as $pi => $pl)
                                    @php
                                        $w = (($pi + 0.5) / $n) * 100;
                                        if ($team['side'] === 'home') {
                                            // أفقي: المستضيف يمين | عمودي: المستضيف أعلى
                                            $hx = 100 - $d; $hy = 100 - $w; $vx = 100 - $w; $vy = $d;
                                        } else {
                                            $hx = $d; $hy = $w; $vx = $w; $vy = 100 - $d;
                                        }
                                    @endphp
                                    <div class="pm" style="--hx: {{ round($hx, 2) }}%; --hy: {{ round($hy, 2) }}%; --vx: {{ round($vx, 2) }}%; --vy: {{ round($vy, 2) }}%">
                                        <span class="pm-ph">
                                            @if(!empty($pl['_substituted_in']) || !empty($pl['_substituted_out']))
                                                <span class="pm-sub-icon {{ !empty($pl['_substituted_out']) ? 'out' : 'in' }}" title="{{ !empty($pl['_substituted_out']) ? 'Substituted off' : 'Substituted on' }}" aria-label="{{ !empty($pl['_substituted_out']) ? 'Substituted off' : 'Substituted on' }}">
                                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                                        <path d="M20 7v5h-5M4 17v-5h5M5.6 9A7 7 0 0 1 18 6l2 2M4 16l2 2a7 7 0 0 0 12.4-3"/>
                                                    </svg>
                                                </span>
                                            @endif
                                            @if(!empty($pl['photo']))
                                                <img src="{{ $pl['photo'] }}" alt="{{ $englishName($pl) ?: 'Player' }}" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
                                            @endif
                                            <i>{{ mb_substr(trim((string) ($englishName($pl) ?: 'Player')), 0, 1) }}</i>
                                            @php $cards = $playerCards($team['side'], $pl['name'] ?? ''); @endphp
                                            @if($cards)<span class="pm-cards on-photo">@foreach($cards as $card)<span class="pm-card {{ $card }}" title="{{ ucfirst($card) }} card"></span>@endforeach</span>@endif
                                            @if(!empty($pl['rating']))
                                                <em class="pm-r {{ $ratingClass($pl['rating']) }}">{{ $pl['rating'] }}</em>
                                            @endif
                                        </span>
                                        <span class="pm-n">
                                            <b>{{ $pl['number'] ?? '' }}</b> {{ $lineupSurname($pl) }}
                                            @if(!empty($pl['_substituted_in']))<span class="pm-sub-mark" title="Substituted on">↻</span>@endif
                                            @php $playerGoalCount = $playerGoals($team['side'], $pl['name'] ?? ''); @endphp
                                            @if($playerGoalCount)<span class="pm-goal-balls">{!! $goalBalls($playerGoalCount) !!}</span>@endif
                                            @if(!empty($pl['_replaced_player_name']))<small class="pm-replaced">for {{ $lineupSurnameFromText($englishRaw($pl['_replaced_player_name'])) }}@if(!empty($pl['_substitution_minute'])) · {{ $pl['_substitution_minute'] }}'@endif</small>@endif
                                        </span>
                                    </div>
                                @endforeach
                            @endforeach
                        @endforeach
                    </div>
                @endif

                <div class="mp-lineups {{ $singlePitch ? 'subs-only' : '' }}">
                    @foreach([$homeLineup, $awayLineup] as $lineupIndex => $lineup)
                        @php $lineupSide = $lineupIndex === 0 ? 'home' : 'away'; @endphp
                        @continue(!$lineup)
                        <div class="mp-lu {{ $lineupSide }}">
                            <div class="mp-lu-head">
                                @php $benchLogo = ($lineupIndex === 0 ? $homeLogo : $awayLogo) ?: ($lineup['team']['logo'] ?? null); @endphp
                                @if($benchLogo)<img src="{{ $benchLogo }}" alt="" onerror="this.style.display='none'">@endif
                                <div>
                                    <h3>{{ $teamEnglish($lineup, $lineupIndex === 0 ? $h : $a) }}</h3>
                                    @if(!$singlePitch && !empty($lineup['formation']))
                                        <div class="mp-formation">Formation: <span dir="ltr">{{ $lineup['formation'] }}</span></div>
                                    @endif
                                </div>
                            </div>

                            @unless($singlePitch)
                                <h4>Starting XI</h4>
                                @forelse($lineup['startXI'] ?? [] as $p)
                                    @php $pl = $p['player'] ?? []; @endphp
                                    <div class="mp-pl">
                                        <span class="mp-num">{{ $pl['number'] ?? '-' }}</span>
                                        <span class="mp-pl-avatar">
                                            @if(!empty($pl['photo']))
                                                <img src="{{ $pl['photo'] }}" alt="{{ $englishName($pl) ?: 'Player' }}" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
                                            @endif
                                            <i>{{ mb_substr(trim((string) ($englishName($pl) ?: 'Player')), 0, 1) }}</i>
                                        </span>
                                        <span class="nm"><span class="pm-name">{{ $lineupSurname($pl) ?: 'Player' }}@php $cards = $playerCards($lineupSide, $pl['name'] ?? ''); @endphp@if($cards) <span class="pm-cards">@foreach($cards as $card)<span class="pm-card {{ $card }}" title="{{ ucfirst($card) }} card"></span>@endforeach</span>@endif</span>
                                            @php $playerGoalCount = $playerGoals($lineupSide, $pl['name'] ?? ''); @endphp
                                            @if($playerGoalCount)<span class="pm-goal-balls">{!! $goalBalls($playerGoalCount) !!}</span>@endif
                                            @if(!empty($pl['_substituted_in']))<span class="pm-sub-mark" title="Substituted on">↻</span>@endif
                                            @if(!empty($pl['_replaced_player_name']))<small class="pm-replaced">for {{ $englishRaw($pl['_replaced_player_name']) }}@if(!empty($pl['_substitution_minute'])) · {{ $pl['_substitution_minute'] }}'@endif</small>@endif
                                        </span>
                                    </div>
                                @empty
                                    <p class="mp-empty">Starting lineup unavailable</p>
                                @endforelse
                            @endunless

                            <h4>Substitutes</h4>
                            <div class="mp-subs">
                                @forelse($lineup['substitutes'] ?? [] as $p)
                                    @php $pl = $p['player'] ?? []; @endphp
                                    <div class="mp-pl">
                                        <span class="mp-num">{{ $pl['number'] ?? '-' }}</span>
                                        <span class="mp-pl-avatar">
                                            @if(!empty($pl['photo']))
                                                <img src="{{ $pl['photo'] }}" alt="{{ $englishName($pl) ?: 'Player' }}" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
                                            @endif
                                            <i>{{ mb_substr(trim((string) ($englishName($pl) ?: 'Player')), 0, 1) }}</i>
                                        </span>
                                        <span class="nm"><span class="pm-name">{{ $englishName($pl) ?: 'Player' }}@php $cards = $playerCards($lineupSide, $pl['name'] ?? ''); @endphp@if($cards) <span class="pm-cards">@foreach($cards as $card)<span class="pm-card {{ $card }}" title="{{ ucfirst($card) }} card"></span>@endforeach</span>@endif</span>
                                            @php $playerGoalCount = $playerGoals($lineupSide, $pl['name'] ?? ''); @endphp
                                            @if($playerGoalCount)<span class="pm-goal-balls">{!! $goalBalls($playerGoalCount) !!}</span>@endif
                                            @if(!empty($pl['_substituted_in']))<span class="pm-sub-mark" title="Substituted on">↻</span>@endif
                                            @if(!empty($pl['_substituted_out']))<span class="pm-sub-mark" title="Substituted off">↗</span>@endif
                                            @if(!empty($pl['_replaced_player_name']))<small class="pm-replaced">for {{ $englishRaw($pl['_replaced_player_name']) }}@if(!empty($pl['_substitution_minute'])) · {{ $pl['_substitution_minute'] }}'@endif</small>@endif
                                            @if(!empty($pl['_substituted_by']))<small class="pm-replaced">replaced by {{ $lineupSurnameFromText($englishRaw($pl['_substituted_by'])) }}@if(!empty($pl['_substitution_minute'])) · {{ $pl['_substitution_minute'] }}'@endif</small>@endif
                                        </span>
                                    </div>
                                @empty
                                    <p class="mp-empty">Substitutes unavailable</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="mp-empty">Lineup: N/A</p>
            @endif
        </section>

        {{-- EVENTS --}}
        <section class="mp-panel" data-panel="events">
            <div class="mp-panel-head">
                <div></div>
                <h2 class="mp-panel-title">
                    <svg viewBox="0 0 24 24"><path d="M7 2v2H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V6a2 2 0 00-2-2h-2V2h-2v2H9V2H7zm-2 8h14v10H5V10z"/></svg>
                    الأحداث
                </h2>
                <div></div>
            </div>

            @if($homeEvents->isNotEmpty() || $awayEvents->isNotEmpty() || $unassignedEvents->isNotEmpty())
                <div class="mp-event-columns">
                @foreach([
                    ['side' => 'home', 'name' => $h->name, 'logo' => $homeLogo, 'events' => $homeEvents],
                    ['side' => 'away', 'name' => $a->name, 'logo' => $awayLogo, 'events' => $awayEvents],
                ] as $teamGroup)
                    <div class="mp-event-team {{ $teamGroup['side'] }}">
                        <div class="mp-event-team-head">
                            @if($teamGroup['logo'])
                                <img src="{{ $teamGroup['logo'] }}" alt="{{ $teamGroup['name'] }}">
                            @else
                                <span class="ph">{{ mb_substr($teamGroup['name'], 0, 1) }}</span>
                            @endif
                            <span>{{ $teamGroup['name'] }}</span>
                        </div>
                        @forelse($teamGroup['events'] as $event)
                            <div class="mp-ev">
                                <div class="min">
                                    {{ $event['time']['elapsed'] ?? '?' }}'@if(!empty($event['time']['extra']))+{{ $event['time']['extra'] }}@endif
                                </div>
                                <div class="ic">
                                    @if(($event['type'] ?? '') === 'Goal')
                                        @php
                                            $ballClass = match($eventIcon($event)) {
                                                'goal-penalty' => 'penalty',
                                                'goal-own' => 'own',
                                                default => 'normal',
                                            };
                                        @endphp
                                        <svg class="goal-ball {{ $ballClass }}" viewBox="0 0 32 32" role="img" aria-label="كرة هدف">
                                            <circle cx="16" cy="16" r="14"></circle>
                                            <path d="M12 10 16 7 21 10 20 15 15 17 11 14Z M4 13 9 12 11 16 8 21 4 20Z M21 17 25 15 29 18 27 23 22 23Z M12 22 17 20 21 24 19 29 13 28Z M23 5 26 8 25 12 21 10Z"></path>
                                        </svg>
                                    @else
                                        {{ $eventIcon($event) }}
                                    @endif
                                </div>
                                <div>
                                    @if(($event['type'] ?? '') === 'subst')
                                        <div class="mp-player-out">خروج: {{ $englishName($event['player'] ?? []) ?: 'اللاعب الخارج' }}</div>
                                        @if(!empty($event['assist']['name']))
                                            <div class="mp-player-in">دخول: {{ $englishName($event['assist']) }}</div>
                                        @endif
                                    @else
                                        <div class="who">
                                            {{ $englishName($event['player'] ?? []) ?: $eventLabel($event) }}
                                            @if(!empty($event['player']['name'])) — {{ $eventLabel($event) }} @endif
                                        </div>
                                    @endif
                                    @if(!in_array($event['type'] ?? '', ['subst', 'Card'], true) && (!empty($event['comments']) || (($event['type'] ?? '') === 'Goal' && !empty($event['assist']['name']))))
                                        <div class="sub">
                                            @if(($event['type'] ?? '') === 'Goal' && !empty($event['assist']['name']))
                                                تمريرة حاسمة: {{ $englishName($event['assist']) }}
                                            @endif
                                            @if(!empty($event['comments'])) {{ $event['comments'] }} @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="mp-empty">لا توجد أحداث مسجلة لهذا الفريق</p>
                        @endforelse
                    </div>
                @endforeach
                </div>
                @if($unassignedEvents->isNotEmpty())
                    <div class="mp-event-unassigned">
                        <div class="mp-event-team-head"><span>أحداث لم يُحدَّد فريقها من المصدر</span></div>
                        @foreach($unassignedEvents as $event)
                            <div class="mp-ev">
                                <div class="min">{{ $event['time']['elapsed'] ?? '?' }}'@if(!empty($event['time']['extra']))+{{ $event['time']['extra'] }}@endif</div>
                                <div class="ic">
                                    @if(($event['type'] ?? '') === 'Goal')
                                        @php
                                            $ballClass = match($eventIcon($event)) {
                                                'goal-penalty' => 'penalty',
                                                'goal-own' => 'own',
                                                default => 'normal',
                                            };
                                        @endphp
                                        <svg class="goal-ball {{ $ballClass }}" viewBox="0 0 32 32" role="img" aria-label="كرة هدف">
                                            <circle cx="16" cy="16" r="14"></circle>
                                            <path d="M12 10 16 7 21 10 20 15 15 17 11 14Z M4 13 9 12 11 16 8 21 4 20Z M21 17 25 15 29 18 27 23 22 23Z M12 22 17 20 21 24 19 29 13 28Z M23 5 26 8 25 12 21 10Z"></path>
                                        </svg>
                                    @else
                                        {{ $eventIcon($event) }}
                                    @endif
                                </div>
                                <div class="who">
                                    {{ $englishName($event['player'] ?? []) ?: $eventLabel($event) }}
                                    @if(!empty($event['player']['name']) && ($event['type'] ?? '') !== 'subst') — {{ $eventLabel($event) }} @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @else
                <p class="mp-empty">لا توجد أحداث مسجلة لهذه المباراة حالياً</p>
            @endif
        </section>

        {{-- MATCH INFO --}}
        <h2 class="mp-info-title">معلومات المباراة</h2>
        <div class="mp-info">
            @foreach($infoItems as $item)
                <div class="mp-info-item">
                    <span class="ic">{{ $item['icon'] }}</span>
                    <div>
                        <small>{{ $item['label'] }}</small>
                        @if(!empty($item['value']))
                            <b>{{ $item['value'] }}</b>
                        @else
                            <b class="na">{{ $na }}</b>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- OTHER MATCHES --}}
    @if($others->count())
        <h2 class="sec-title">مباريات أخرى في نفس البطولة</h2>

        @foreach($others as $o)
            @php
                $otherHomeLogo = $logoUrl($o->homeTeam->logo);
                $otherAwayLogo = $logoUrl($o->awayTeam->logo);

                // Keep the same status rules used by the homepage match cards.
                $otherKoraGame = data_get($o->korafor_data, 'game', []);
                $otherKoraStatusId = (int) data_get($otherKoraGame, 'statusId', 0);
                $otherKoraStatusText = mb_strtolower((string) data_get($otherKoraGame, 'statusText', ''));
                $otherKoraShortStatus = mb_strtolower((string) data_get($otherKoraGame, 'shortStatusText', ''));
                $otherKoraFinished = $otherKoraStatusId === 3
                    || str_contains($otherKoraStatusText, 'انتهت')
                    || str_contains($otherKoraStatusText, 'نهاية المباراة')
                    || str_contains($otherKoraStatusText, 'finished')
                    || str_contains($otherKoraStatusText, 'full time')
                    || in_array($otherKoraShortStatus, ['ft', 'finished', 'ended', 'انتهت'], true);
                $otherFinished = $o->status === 'finished'
                    || in_array(mb_strtolower((string) $o->status), ['ft', 'aet', 'pen', 'انتهت'], true);
                $otherKickoffReached = $o->starts_at && $o->starts_at->lte(now());
                $otherLive = !$otherFinished && $otherKickoffReached
                    && (in_array(mb_strtolower((string) $o->status), ['1h', '2h', 'ht', 'et', 'p', 'live'], true)
                        || !empty($o->stream_url));
            @endphp

            <a href="{{ route('match.show', $o->id) }}" class="oth">
                <div class="t h">
                    <span>{{ $o->homeTeam->name }}</span>
                    @if($otherHomeLogo)<img src="{{ $otherHomeLogo }}" alt="{{ $o->homeTeam->name }}">@endif
                </div>

                <div class="mid {{ $otherLive ? 'is-live' : ($otherFinished ? 'is-finished' : '') }}">
                    @if($otherFinished)
                        <strong>{{ $o->home_score ?? '—' }} - {{ $o->away_score ?? '—' }}</strong>
                        <small>انتهت</small>
                    @elseif($otherLive)
                        <strong>{{ $o->home_score ?? 0 }} - {{ $o->away_score ?? 0 }}</strong>
                        <small class="om-live">مباشر</small>
                    @else
                        <strong>{{ $o->starts_at ? $o->starts_at->format('H:i') : '--:--' }}</strong>
                        <small>{{ $o->starts_at && $o->starts_at->isToday() ? 'اليوم' : ($o->starts_at ? $o->starts_at->format('m/d') : '') }}</small>
                    @endif
                </div>

                <div class="t a">
                    @if($otherAwayLogo)<img src="{{ $otherAwayLogo }}" alt="{{ $o->awayTeam->name }}">@endif
                    <span>{{ $o->awayTeam->name }}</span>
                </div>
            </a>
        @endforeach
    @endif

</div>
@endsection

{{-- TABS + AUTO REFRESH (كل 5 دقائق، بدون المساس بالمشغل) --}}
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const activeTabStorageKey = 'footlive_active_tab_' + window.location.pathname;
    const allowedTabs = ['stats', 'lineups', 'events'];
    let activeTab = 'stats';

    function applyTab() {
        document.querySelectorAll('#mp-data .mp-tab').forEach(function (b) {
            b.classList.toggle('active', b.dataset.tab === activeTab);
        });
        document.querySelectorAll('#mp-data .mp-panel').forEach(function (p) {
            p.classList.toggle('active', p.dataset.panel === activeTab);
        });
    }

    // event delegation: يبقى شغالاً بعد التحديث التلقائي
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('#mp-data .mp-tab');
        if (!btn) return;
        activeTab = btn.dataset.tab;
        if (allowedTabs.includes(activeTab)) {
            try { sessionStorage.setItem(activeTabStorageKey, activeTab); } catch (err) {}
        }
        applyTab();
    });

    // السحب بالإصبع بين الإحصائيات والتشكيلة والأحداث.
    document.getElementById('mp-data')?.classList.add('fl-swipe-area');
    window.flPager('#mp-data', function (step) {
        const current = document.querySelector('#mp-data .mp-panel.active');
        const tab = allowedTabs[allowedTabs.indexOf(activeTab) + step];
        const next = tab && document.querySelector('#mp-data .mp-panel[data-panel="' + tab + '"]');
        if (!current || !next) return null;
        const data = document.getElementById('mp-data');
        const tabsTop = data.getBoundingClientRect().top + window.scrollY;
        // The neighbouring panel is shown beside the current one while dragging.
        // Position the container first, so that the offsets below are measured inside it.
        data.style.position = 'relative';
        const top = current.offsetTop + Math.max(0, window.scrollY - (current.getBoundingClientRect().top + window.scrollY));
        return {
            els: [current],
            attach: function (ready) {
                next.style.cssText = 'display:block;position:absolute;margin:0;pointer-events:none;top:' + top + 'px;left:' +
                    current.offsetLeft + 'px;width:' + current.offsetWidth + 'px';
                ready(next);
            },
            commit: function () {
                activeTab = tab;
                try { sessionStorage.setItem(activeTabStorageKey, tab); } catch (err) {}
                applyTab();
                if (window.scrollY > tabsTop) window.scrollTo(0, tabsTop);
            },
            cleanup: function () { next.style.cssText = ''; data.style.position = ''; }
        };
    });

    // استرجاع نفس التبويب بعد تغيير اللغة أو إعادة تحميل الصفحة.
    try {
        const savedTab = sessionStorage.getItem(activeTabStorageKey);
        if (allowedTabs.includes(savedTab)) activeTab = savedTab;
    } catch (err) {}
    applyTab();

    // Refresh match/player state frequently so a newly saved stream appears quickly.
    const REFRESH_MS = 20 * 1000;

    setInterval(function () {
        if (document.hidden) return;

        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
            .then(function (html) {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                ['mp-hero', 'mp-data'].forEach(function (id) {
                    const fresh = doc.getElementById(id);
                    const current = document.getElementById(id);
                    if (fresh && current) current.innerHTML = fresh.innerHTML;
                });

                const freshPlayer = doc.getElementById('match-player');
                const currentPlayer = document.getElementById('match-player');
                if (currentPlayer) {
                    // If the server has ended the 15-minute grace period, an absent
                    // player element means the stream must be removed from this page too.
                    currentPlayer.dataset.streamUrl = freshPlayer ? (freshPlayer.dataset.streamUrl || '') : '';
                    currentPlayer.dataset.matchStatus = freshPlayer ? (freshPlayer.dataset.matchStatus || '') : 'finished';
                    if (typeof window.footLiveSyncPlayer === 'function') {
                        window.footLiveSyncPlayer();
                    }
                }
                applyTab();
            })
            .catch(function () { /* نحتفظ بالبيانات الحالية */ });
    }, REFRESH_MS);
});
</script>
@endpush

{{-- PLAYER JAVASCRIPT: يتعامل مع الرابط الحالي والجديد بعد التحديث --}}
@push('scripts')
@if($showPlayer && ($initialStreamIsHls ?? false))
<script defer src="https://cdn.jsdelivr.net/npm/hls.js@1.7.5"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    const player = document.getElementById('match-player');
    if (!player) return;

    let activeUrl = '';
    let hlsInstance = null;
    let activeMedia = null;
    let revealTimer = null;

    function cleanup() {
        if (revealTimer) {
            clearTimeout(revealTimer);
            revealTimer = null;
        }
        if (hlsInstance) {
            hlsInstance.destroy();
            hlsInstance = null;
        }
        if (activeMedia && activeMedia.tagName === 'VIDEO') {
            try { activeMedia.pause(); } catch (e) {}
            activeMedia.removeAttribute('src');
            activeMedia.load();
        }
        activeMedia = null;
        player.replaceChildren();
        player.hidden = true;
        player.classList.remove('is-embed');
    }

    function reveal() {
        if (!player.isConnected) return;
        player.hidden = false;
        const stage = player.querySelector('.player-stage');
        if (stage && player.dataset.matchStatus === 'live' && !stage.querySelector('.player-live')) {
            const badge = document.createElement('div');
            badge.className = 'player-live';
            badge.textContent = '● بث مباشر';
            stage.appendChild(badge);
        }
    }


    function mountPlayer(media) {
        const fit = document.createElement('div');
        fit.className = 'player-fit';
        const stage = document.createElement('div');
        stage.className = 'player-stage';
        stage.appendChild(media);

        fit.appendChild(stage);

        const fs = document.createElement('button');
        fs.type = 'button';
        fs.className = 'player-fs';
        fs.setAttribute('aria-label', 'ملء الشاشة');
        fs.title = 'ملء الشاشة';
        fs.textContent = '⛶';
        fs.addEventListener('click', function () {
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                const exit = document.exitFullscreen || document.webkitExitFullscreen;
                if (exit) {
                    const result = exit.call(document);
                    if (result && result.catch) result.catch(function (e) { console.error(e); });
                }
                return;
            }
            const request = player.requestFullscreen || player.webkitRequestFullscreen;
            if (!request) return;
            try {
                const result = request.call(player);
                if (result && result.catch) result.catch(function (e) { console.error(e); });
            } catch (e) { console.error(e); }
        });
        player.replaceChildren(fit, fs);
    }

    function startStream(rawUrl) {
        const url = String(rawUrl || '').trim();
        if (!url || url === activeUrl) return;
        cleanup();
        activeUrl = url;

        let parsed;
        try { parsed = new URL(url, window.location.href); }
        catch (e) { activeUrl = ''; return; }
        if (!['http:', 'https:'].includes(parsed.protocol)) { activeUrl = ''; return; }

        const isHls = /\.m3u8(?:$|[?#])/i.test(parsed.pathname + parsed.search);
        const isMedia = /\.(mp4|webm|ogg)(?:$|[?#])/i.test(parsed.pathname + parsed.search);

        if (isHls || isMedia) {
            const video = document.createElement('video');
            video.controls = true;
            video.autoplay = false;
            video.playsInline = true;
            video.preload = 'auto';
            video.setAttribute('controlsList', 'nodownload');
            activeMedia = video;
            mountPlayer(video);
            reveal();

            video.addEventListener('loadedmetadata', reveal, { once: true });
            video.addEventListener('error', function () {
                console.warn('FootLive stream failed to load.');
                cleanup();
                activeUrl = '';
            }, { once: true });

            if (isMedia) {
                video.src = url;
            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                video.src = url;
            } else if (window.Hls && Hls.isSupported()) {
                hlsInstance = new Hls();
                hlsInstance.loadSource(url);
                hlsInstance.attachMedia(video);
                hlsInstance.on(Hls.Events.MANIFEST_PARSED, reveal);
                hlsInstance.on(Hls.Events.ERROR, function (event, data) {
                    if (data && data.fatal) {
                        cleanup();
                        activeUrl = '';
                    }
                });
            } else {
                cleanup();
                activeUrl = '';
                return;
            }

            revealTimer = setTimeout(function () {
                if (player.hidden) {
                    cleanup();
                    activeUrl = '';
                }
            }, 20000);
            return;
        }

        // ملاحظة: تحميل iframe لا يثبت أن الفيديو داخله يعمل؛ المتصفح يمنع فحص محتواه عبر نطاق آخر.
        const frame = document.createElement('iframe');
        frame.loading = 'eager';
        frame.fetchPriority = 'high';
        frame.src = url;
        frame.title = 'مشغل المباراة';
        frame.allow = 'fullscreen; autoplay; encrypted-media; picture-in-picture';
        frame.setAttribute('allowfullscreen', '');
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        player.classList.add('is-embed');
        activeMedia = frame;
        mountPlayer(frame);
        reveal();
        frame.addEventListener('load', reveal, { once: true });
        revealTimer = setTimeout(function () {
            if (player.hidden) {
                cleanup();
                activeUrl = '';
            }
        }, 20000);
    }

    // A server-rendered embed is already loading; do not destroy/recreate it on startup.
    if (player.querySelector('iframe') && player.dataset.streamUrl) {
        activeUrl = String(player.dataset.streamUrl).trim();
        player.hidden = false;
        player.classList.add('is-embed');
    }

    window.footLiveSyncPlayer = function () {
        const nextUrl = player.dataset.streamUrl || '';
        const matchStatus = String(player.dataset.matchStatus || '').toLowerCase();

        // أظهر المشغل بمجرد حفظ الرابط؛ شارة المباشر لا تظهر إلا عند بلوغ وقت البداية.
        if (!nextUrl.trim()) {
            if (activeUrl || !player.hidden) {
                cleanup();
                activeUrl = '';
            }
            return;
        }

        startStream(nextUrl);
        if (!player.hidden) reveal();
    };

    window.footLiveSyncPlayer();
});
</script>
@endpush
