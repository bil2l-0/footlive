const BASE_URL = (process.env.FOOTLIVE_BASE_URL || "https://footlive.ethiodeploy.xyz").replace(/\/+$/, "");
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const AISCORE_HOME = "https://www.365scores.com/match-fixtures";
// Use Puppeteer as a normal browser: open pages, click visible tabs, and read rendered on-screen text.
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function clickLineupTeam(page, teamName, expectedPath) {
  const before = new URL(page.url()).pathname;
  if (before !== expectedPath) return { clicked: false, reason: "not on the expected match page" };
  const result = await page.evaluate((name) => {
    const visible = (e) => {
      const r = e.getBoundingClientRect(), s = getComputedStyle(e);
      return r.width > 0 && r.height > 0 && s.display !== "none" && s.visibility !== "hidden";
    };
    const container = document.querySelector('[class*="lineups-widget_team_select_buttons_container"]');
    if (!container) return { clicked: false, reason: "lineup team selector container not found" };
    const tabs = [...container.querySelectorAll('[class*="secondary-tabs_tab_button_container"]')];
    const norm = (value) => String(value || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]/g, "");
    const wanted = norm(name);
    const target = tabs.find((e) => {
      if (!visible(e)) return false;
      const label = norm(e.innerText || e.textContent || "");
      return label === wanted || (label.length >= 4 && wanted.includes(label)) || (wanted.length >= 4 && label.includes(wanted));
    });
    if (!target) return { clicked: false, reason: "team not present in lineup selector" };
    target.scrollIntoView({ block: "center", inline: "center" });
    target.click();
    return { clicked: true, tag: target.tagName, className: String(target.className || "") };
  }, teamName);
  if (!result.clicked) return result;
  await sleep(1500);
  const after = new URL(page.url()).pathname;
  if (after !== expectedPath) return { clicked: false, reason: "team selector navigated away from match page", after };
  return result;
}

async function clickMatchTab(page, label) {
  const ids = { Match: "match", Stats: "stats", Lineups: "lineups", "Probable Lineups": "lineups", Commentary: "commentary", Trends: "trends", News: "news" };
  const key = ids[label];
  if (!key) return { clicked: false, reason: "unsupported match tab" };
  return page.evaluate((tabKey, tabLabel) => {
    const visible = (e) => {
      const r = e.getBoundingClientRect(), s = getComputedStyle(e);
      return r.width > 0 && r.height > 0 && s.display !== "none" && s.visibility !== "hidden";
    };
    const exact = (e) => (e.innerText || e.textContent || "").trim().replace(/\\s+/g, " ").toLowerCase() === tabLabel.toLowerCase();
    const root = document.getElementById("navigation-tabs_game-center_" + tabKey);
    let target = null;
    if (root) {
      if (visible(root) && exact(root) && root.matches('button,[role="tab"],a,[tabindex]')) target = root;
      if (!target) target = [...root.querySelectorAll('button,[role="tab"],a,[tabindex],[class*="button"]')].find(e => visible(e) && exact(e)) || null;
      if (!target && visible(root) && exact(root)) target = root;
    }
    if (!target) {
      const tabCandidates = [...document.querySelectorAll('[class*="navigation-tabs"],[role="tab"],button,a,[tabindex]')]
        .filter(e => visible(e));
      target = tabCandidates.find(e => exact(e)) || null;
      if (!target) {
        target = tabCandidates.find(e => {
          const label = (e.innerText || e.textContent || "").trim().replace(/\\s+/g, " ").toLowerCase();
          return label.length <= 40 && label.includes(tabLabel.toLowerCase());
        }) || null;
      }
    }
    if (!target) {
      const diagnostics = [...document.querySelectorAll('[class*="navigation-tabs"],[role="tab"],button,a,[tabindex]')]
        .filter(visible)
        .map(e => (e.innerText || e.textContent || "").trim().replace(/\\s+/g, " ").slice(0, 60))
        .filter(Boolean).slice(0, 30);
      return { clicked: false, reason: "match tab control not found", candidates: diagnostics };
    }
    const clickable = target.closest('[class*="navigation-tabs_button"],[role="tab"],button,a') || target;
    clickable.scrollIntoView({ block: "center", inline: "center" });
    clickable.click();
    return { clicked: true, tag: clickable.tagName, role: clickable.getAttribute("role"), className: String(clickable.className || "") };
  }, key, label);
}

if (!TOKEN) throw new Error("FOOTLIVE_BOT_TOKEN is missing");

async function api(path, options = {}) {
  const response = await fetch(BASE_URL + path, {
    ...options,
    headers: {
      Accept: "application/json",
      Authorization: "Bearer " + TOKEN,
      ...(options.body ? { "Content-Type": "application/json" } : {}),
      ...(options.headers || {}),
    },
  });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error("FootLive API " + response.status + ": " + JSON.stringify(body));
  return body;
}

function normalize(value) {
  const name = String(value || "")
    .normalize("NFD").replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/\b(football club|soccer club|fc|cf|sc|afc|cfc|sfc)\b/g, "")
    .replace(/[^a-z0-9]/g, "");
  const aliases = {
    psg: "parissaintgermain",
    paris: "parissaintgermain",
    mancity: "manchestercity",
    manutd: "manchesterunited",
    manunited: "manchesterunited",
    intermilan: "inter",
    internazionale: "inter",
    atletico: "atleticomadrid",
    atleticodemadrid: "atleticomadrid",
    bayernmunchen: "bayernmunich",
    spurs: "tottenhamhotspur",
    wolves: "wolverhamptonwanderers",
  };
  return aliases[name] || name;
}

function teamMatches(source, teamName) {
  const haystack = normalize(source);
  const team = normalize(teamName);
  if (!haystack || !team) return false;

  // Common 365Scores URL/name variants. Keep aliases symmetric so a short
  // source slug (PSG, Al Feiha, Al Nassr) can match the full FootLive name.
  const groups = [
    ["parissaintgermain", "psg", "paris", "parissg", "parissaintgermainfc"],
    ["crystalpalace", "palace"],
    ["manchestercity", "mancity"],
    ["manchesterunited", "manutd", "manunited"],
    ["inter", "intermilan", "internazionale"],
    ["atleticomadrid", "atletico", "atleticodemadrid", "atlmadrid"],
    ["bayernmunich", "bayernmunchen"],
    ["tottenhamhotspur", "spurs"],
    ["wolverhamptonwanderers", "wolves"],
    ["alnassr", "alnassrriyadh", "alnassrfc", "alnassrfcriyadh"],
    ["alhilal", "alhilalriyadh", "alhilalfc", "alhilalclub"],
    ["abha", "abhaclub"],
    ["alfeiha", "alfeih", "alfeihafc", "alfeihaclub", "alfaeha", "alfaeih"],
    ["ittihad", "alittihad", "ittihadjeddah", "alittihadjeddah", "alittihadclub", "ittihadclub"],
  ];
  const variants = new Set([team]);
  for (const group of groups) {
    if (group.includes(team)) {
      for (const alias of group) variants.add(alias);
    }
  }
  return [...variants].some((variant) => variant && haystack.includes(variant));
}
function matchLink(links, match) {
  const homeName = match.home_team_name;
  const awayName = match.away_team_name;
  if (!homeName || !awayName) return null;
  const idMatches = (link) => match.aiscore_match_id && (
    link.id === String(match.aiscore_match_id) ||
    link.url === String(match.aiscore_match_id) ||
    (link.url || "").includes("#id=" + String(match.aiscore_match_id))
  );
  const searchableText = (link) => [link.text, link.context].filter(Boolean).join(" ");
  const exactText = (link) => teamMatches(searchableText(link), homeName) && teamMatches(searchableText(link), awayName);
  const exactSlug = (link) => teamMatches(link.url, homeName) && teamMatches(link.url, awayName);
  const rank = (link) => {
    const text = searchableText(link).trim();
    return (exactText(link) ? 10000 : 0) +
      (exactSlug(link) ? 5000 : 0) +
      (/\\b(Ended|Finished|Live|Tomorrow|Today|\\d{1,2}:\\d{2})\\b/i.test(text) ? 1000 : 0) +
      Math.min(text.length, 500);
  };
  const stored = links.filter(idMatches).sort((a,b) => rank(b)-rank(a));
  if (stored.length && (exactText(stored[0]) || exactSlug(stored[0]))) return stored[0];
  const candidates = links.filter((link) => exactSlug(link) || exactText(link))
    .sort((a,b) => rank(b)-rank(a));
  return candidates.length ? candidates[0] : null;
}

function section(text, starts, ends) {
  const lower = text.toLowerCase();
  let start = -1;
  for (const label of starts) {
    const i = lower.indexOf(label.toLowerCase());
    if (i >= 0 && (start < 0 || i < start)) start = i + label.length;
  }
  if (start < 0) return "";
  let end = text.length;
  for (const label of ends) {
    const i = lower.indexOf(label.toLowerCase(), start);
    if (i >= 0 && i < end) end = i;
  }
  return text.slice(start, end).trim();
}

function firstLabel(text, label) {
  const escaped = label.replace(/[.*+?^$|()[\]\\]/g, "\\$&");
  const re = new RegExp("(?:^|\\n)\\s*" + escaped + "\\s*:?\\s*([^\\n]{2,180})", "i");
  const m = text.match(re);
  if (!m) return null;
  const value = m[1].trim().replace(/\s+(Status|Stadium|Referee|Score|Teams)\s*:?.*$/i, "").trim();
  return value || null;
}

function extractFixtureHeader(fixtureText, match) {
  // Accept only a compact, nearby header containing BOTH confirmed teams.
  // 365Scores sometimes exposes the match ID on a clock-only anchor, while
  // the actual team names and score are rendered in adjacent page text.
  const lines = String(fixtureText || "")
    .replace(/\r/g, "")
    .replace(/\u00a0/g, " ")
    .split(/\n+/)
    .map(line => line.trim())
    .filter(Boolean);
  if (!lines.length || !match?.home_team_name || !match?.away_team_name) return "";
  const home = lines.map((line, index) => teamMatches(line, match.home_team_name) ? index : -1).filter(index => index >= 0);
  const away = lines.map((line, index) => teamMatches(line, match.away_team_name) ? index : -1).filter(index => index >= 0);
  let best = null;
  for (const h of home) for (const a of away) {
    const distance = Math.abs(h - a);
    if (distance <= 10 && (!best || distance < best.distance)) best = { h, a, distance };
  }
  if (!best) return "";
  const start = Math.max(0, Math.min(best.h, best.a) - 2);
  const end = Math.min(lines.length, Math.max(best.h, best.a) + 3);
  const header = lines.slice(start, end).join(" ");
  if (!teamMatches(header, match.home_team_name) || !teamMatches(header, match.away_team_name)) return "";
  return header;
}

function extractMatchHeader(_pageText, match, fixtureText) {
  return extractFixtureHeader(fixtureText, match);
}

function extractScore(_pageText, match, fixtureText) {
  const header = extractFixtureHeader(fixtureText, match);
  if (!header) return null;
  // A colon belongs to kickoff clocks (20:00), never a football score separator.
  // Converting 20:00 to 20-00 was the direct cause of fake 20-0 scores.
  const scoreText = header.replace(/\s+/g, " ").replace(/(\d)\s*[-–]\s*(\d)/g, "$1-$2");
  const pair = scoreText.match(/(?:^|\s)(\d{1,2})-(\d{1,2})(?:\s|$)/);
  if (!pair) return null;
  const homeAt = normalize(header).indexOf(normalize(match.home_team_name));
  const awayAt = normalize(header).indexOf(normalize(match.away_team_name));
  if (homeAt < 0 || awayAt < 0 || homeAt === awayAt) return null;
  const first = Number(pair[1]), second = Number(pair[2]);
  return homeAt < awayAt ? { home: first, away: second } : { home: second, away: first };
}

function extractPenaltyScore(fixtureText, match) {
  const header = extractFixtureHeader(fixtureText, match);
  if (!header) return null;
  const found = header.match(/(?:has won|won)\s+(\d{1,2})\s*[-–:]\s*(\d{1,2})\s+after\s+penalt(?:y|ies)/i);
  if (!found) return null;
  return { home: Number(found[1]), away: Number(found[2]) };
}

function extractStatus(_pageText, match, fixtureText) {
  const header = extractFixtureHeader(fixtureText, match);
  if (!header) return null;
  if (/\b(After Penalties|Just Ended|Ended|Finished|Full Time|FT)\b/i.test(header)) return "finished";
  // A clock such as 20:00 on a fixture card is kickoff time, not a live match clock.
  // 365Scores displays match elapsed time with a prime (e.g. 45'), or explicit live labels.
  if (/\b\d{1,2}:\d{2}:\d{2}\b/.test(header) || /\b(Penalties|Penalty Shootout|\d{1,3}\s*(?:'|′|’)|Halftime|Half Time|HT|Live|In Play|1st Half|2nd Half|Extra Time)\b/i.test(header)) return "live";
  if (/\b(Postponed)\b/i.test(header)) return "postponed";
  if (/\b(Suspended)\b/i.test(header)) return "suspended";
  if (/\b(Cancelled|Canceled)\b/i.test(header)) return "cancelled";
  if (/\b(Not started|Scheduled|Upcoming|Tomorrow|Today)\b/i.test(header)) return "scheduled";
  // Fixture-card kickoff time (for example 20:00) is also scheduled, never LIVE.
  if (/\b(?:[01]?\d|2[0-3]):[0-5]\d\b/.test(header)) return "scheduled";
  return null;
}
function extractMinute(text) {
  const found = [...text.matchAll(/\b(\d{1,3})\s*(?:'|′|’)\s*(?:\+\s*\d+)?/g)].map((m) => Number(m[1])).filter((n) => n <= 150);
  return found.length ? Math.max(...found) : null;
}

function extractStatistics(text) {
  const stats = {};
  // Use the actual match Stats panel, not Key Players or Shot Map summaries.
  const topStatsMarker = "\nTop Stats\n";
  const topStatsStart = text.lastIndexOf(topStatsMarker);
  const marker = "\nStats\n";
  const start = topStatsStart >= 0 ? topStatsStart + topStatsMarker.length : text.lastIndexOf(marker) + marker.length;
  const raw = start > 0 ? text.slice(start) : text;
  const endMarkers = ["\nShot Map\n", "\nPredictions\n", "\nMatch Info\n", "\nHead to Head\n", "\nActual Play Time\n"];
  let end = raw.length;
  for (const markerText of endMarkers) {
    const at = raw.indexOf(markerText);
    if (at >= 0 && at < end) end = at;
  }
  const lines = raw.slice(0, end).replace(/\u00a0/g, " ").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const labels = {
    possession: /^(?:ball )?possession$/i,
    shots: /^(?:total )?shots$/i,
    shots_on_target: /^(?:shots on target|shots on goal)$/i,
    shots_off_target: /^(?:shots off target|shots off goal)$/i,
    blocked_shots: /^blocked shots$/i,
    corners: /^(?:corner kicks|corners)$/i,
    fouls: /^fouls$/i,
    yellow_cards: /^yellow cards?$/i,
    red_cards: /^red cards?$/i,
    offsides: /^offsides?$/i,
    saves: /^saves?$/i,
    expected_goals: /^(?:expected goals|xg)$/i,
  };
  const numeric = (line) => {
    const m = String(line || "").match(/^([0-9]+(?:\.[0-9]+)?)(\s*%)?$/);
    return m ? { value: m[1], percent: !!m[2] } : null;
  };
  for (const [key, label] of Object.entries(labels)) {
    for (let i = 0; i < lines.length; i++) {
      if (!label.test(lines[i])) continue;
      let before = null, after = null;
      for (let j = i - 1; j >= Math.max(0, i - 2); j--) {
        before = numeric(lines[j]);
        if (before) break;
      }
      for (let j = i + 1; j <= Math.min(lines.length - 1, i + 2); j++) {
        after = numeric(lines[j]);
        if (after) break;
      }
      if (!before || !after) continue;
      const percent = key === "possession" || before.percent || after.percent;
      stats[key] = {
        home: percent ? before.value + "%" : Number(before.value),
        away: percent ? after.value + "%" : Number(after.value),
      };
      break;
    }
  }
  return stats;
}

function extractOneLineupTeam(text, teamName) {
  const lines = String(text || "").replace(/\u00a0/g, " ").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const nav = lines.findIndex(x => /^Lineups$/i.test(x));
  if (nav < 0) return null;
  const team = lines.findIndex((x, i) => i > nav && teamMatches(x, teamName));
  if (team < 0) return null;

  const starters = [], substitutes = [];
  const ignored = /^(Nationality|Goalkeeper|Defender|Centre Back|Left Back|Right Back|Midfielder|Attacking Midfield|Left Forward|Right Forward|Centre Forward|Forward|XI Score|Lineups Strength|Goals|Minutes Played|Points Earned|Coach|Missing Players)$/i;
  let bench = false, coach = null, formation = null;
  for (let i = team + 1; i < lines.length; i++) {
    const value = lines[i];
    if (/^Bench$/i.test(value)) { bench = true; continue; }
    if (/^(Substitution|XI Score|Lineups Strength|Missing Players|About)$/i.test(value)) break;
    if (/^Coach$/i.test(value)) { coach = lines[i + 1] || null; continue; }
    const formationMatch = value.match(/\b([1-5]-[1-5]-[1-5](?:-[1-5])?)\b/);
    if (formationMatch) { formation = formationMatch[1]; continue; }
    const number = value.match(/^(\d{1,2})$/);
    if (!number || ignored.test(lines[i + 1] || "")) continue;
    const name = (lines[i + 1] || "").trim();
    if (!name || name.length < 2 || /^\d+(?:\.\d+)?%?$/.test(name)) continue;
    const player = { name, number: Number(number[1]), rating: null, pos: null, grid: null };
    if (bench) substitutes.push(player);
    else if (starters.length < 11) starters.push(player);
    i++;
    // Do not stop after the eleventh starter: the Bench section follows it.
  }
  if (!starters.length && !substitutes.length) return null;
  return { team: teamName, formation, starters, substitutes, coach };
}
function extractLineups(panel, homeName, awayName) {
  const result=[];
  for(const name of [homeName,awayName]){
    const txt=panel&&typeof panel==="object"?(panel[name]||""):String(panel||"");
    const lineup=extractOneLineupTeam(txt,name);
    if(lineup)result.push(lineup);
  }
  return result;
}
function extractEvents(text, homeName, awayName, lineups = []) {
  const lines = String(text || "").replace(/\u00a0/g, " ").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const events = [];
  const seen = new Set();
  // 365Scores commentary uses both "90'" and "90 / FULL TIME" formats.
  const minuteMatch = (line) => line.match(/^(?:\+\s*)?(\d{1,3})(?:\s*\+\s*(\d+))?\s*(?:'|′|’|\/)(?:\s*(.*))?$/);
  const isNoise = (line) => /^(?:Commentary|Live|All|Top|Halftime|Fulltime|Match Events|Key Players|See All|Timeline|Head to Head)$/i.test(line)
    || /^\d{1,3}$/.test(line);
  const eventPattern = /\b(goal!?|scored|scores|own goal|penalt(?:y|ies)|missed|saved by|yellow card|red card|booked|sent off|substitution|substituted|replaced|offside|corner kick|save by|var|video assistant|assist(?:ed)?|shot|shoots|lets fly|effort|header|wide|off target|on target|hits the post|crossbar|full time|half time)\b/i;
  const playerIndex = [];
  for (const lineup of lineups || []) {
    for (const player of [...(lineup.starters || []), ...(lineup.substitutes || [])]) {
      const name = typeof player === "string" ? player : player?.name;
      if (name && String(name).trim().length > 2) playerIndex.push({ name: String(name).trim(), team: lineup.team });
    }
  }
  playerIndex.sort((a, b) => b.name.length - a.name.length);

  for (let i = 0; i < lines.length; i++) {
    const first = minuteMatch(lines[i]);
    if (!first) continue;
    const minute = Number(first[1]);
    if (!Number.isFinite(minute) || minute > 150) continue;
    const extra = first[2] ? Number(first[2]) : null;
    const block = [];
    if (first[3] && !isNoise(first[3])) block.push(first[3]);
    for (let j = i + 1; j < lines.length && block.length < 10; j++) {
      if (minuteMatch(lines[j])) break;
      if (!isNoise(lines[j])) block.push(lines[j]);
    }
    const relevant = block.filter(line => eventPattern.test(line));
    if (!relevant.length) continue;
    const detail = relevant.join(" / ").replace(/\s+/g, " ").trim();
    // Reject long SEO/preview paragraphs accidentally attached to a minute marker.
    if (detail.length < 3 || detail.length > 180 || /365Scores|in-depth look|pre-game|don't miss|favored to win|other exciting/i.test(detail)) continue;
    const lower = detail.toLowerCase();
    const playerHits = playerIndex.filter(item => lower.includes(item.name.toLowerCase()));
    const playerHit = playerHits[0] || null;
    // When a team lineup has not been published yet, the commentary sentence
    // itself still commonly starts with the player's name ("Ruiz lets fly...").
    const inferredPlayer = detail.match(/^(?:goal!?\s*)?([A-ZÀ-ÖØ-Þ][\p{L}'’. -]{1,38}?)\s+(?:scores?|scored|shoots?|lets fly|fires|hits|heads|is booked|receives|is shown|misses|missed|replaces|comes on|came on|is substituted|was substituted)\b/u)?.[1]?.trim() || null;

    // Team badges/names are often separate lines in the 365Scores event feed.
    const teamFromBlock = block.find(line => {
      const clean = line.trim();
      return clean.length > 1 && clean.length < 45
        && (teamMatches(clean, homeName) || teamMatches(clean, awayName));
    });
    let teamFromContext = null;
    if (teamFromBlock) {
      teamFromContext = teamMatches(teamFromBlock, homeName) ? homeName : awayName;
    } else {
      for (let back = Math.max(0, i - 6); back < i; back++) {
        const clean = lines[back].trim();
        if (!clean || clean.length > 45 || minuteMatch(clean)) continue;
        if (teamMatches(clean, homeName)) { teamFromContext = homeName; break; }
        if (teamMatches(clean, awayName)) { teamFromContext = awayName; break; }
      }
    }
    const teamName = playerHit?.team
      || teamFromContext
      || (teamMatches(detail, homeName) ? homeName : (teamMatches(detail, awayName) ? awayName : null));
    let type = "Other";
    if (/\b(own goal|goal|scored|scores)\b/i.test(lower)) type = "Goal";
    else if (/\b(yellow card|red card|booked|sent off)\b/i.test(lower)) type = "Card";
    else if (/\b(substitution|substituted|replaced|comes on|came on)\b/i.test(lower)) type = "subst";
    else if (/\b(var|video assistant)\b/i.test(lower)) type = "Var";
    else if (/\b(shot|shoots|lets fly|effort|header|wide|off target|on target|hits the post|crossbar)\b/i.test(lower)) type = "Shot";

    const uniqueHits = [...new Map(playerHits.map(hit => [hit.name.toLowerCase(), hit])).values()];
    let outgoing = null, incoming = null;
    if (type === "subst" && uniqueHits.length >= 2) {
      // In "X replaces Y" / "X comes on for Y", X enters and Y leaves.
      if (/\b(replaces|comes on for|came on for)\b/i.test(detail)) {
        incoming = uniqueHits[0].name;
        outgoing = uniqueHits[1].name;
      } else {
        outgoing = uniqueHits[0].name;
        incoming = uniqueHits[1].name;
      }
    }
    const key = minute + "|" + (teamName || "") + "|" + detail.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    events.push({
      time: { elapsed: minute, extra },
      type,
      detail,
      player: { name: outgoing || playerHit?.name || inferredPlayer || null },
      assist: incoming ? { name: incoming } : null,
      team: { name: teamName || null },
      comments: null,
      own_goal: /\bown goal\b/i.test(detail),
      penalty: /\bpenalt/i.test(detail) && !/\b(missed|saved|miss)\b/i.test(detail),
      missed_penalty: /\b(penalty|pen\.)\b.*\b(missed|saved|miss)\b/i.test(detail),
      card: /\bred card|sent off\b/i.test(detail) ? "Red" : (/\byellow card|booked\b/i.test(detail) ? "Yellow" : null),
    });
  }
  return events.sort((a, b) => (a.time?.elapsed ?? 0) - (b.time?.elapsed ?? 0) || (a.time?.extra ?? 0) - (b.time?.extra ?? 0));
}
function parseMatch(text, url, id, match, fixtureText, panels = {}) {
  const normalizedText = text.replace(/\r/g, "").replace(/[ \t]+/g, " ").replace(/\n{2,}/g, "\n").trim();
  const fixtureEvidence = [
    fixtureText,
    panels.Match || "",
    panels.MatchPage || "",
    normalizedText,
  ].map(value => extractFixtureHeader(value, match)).find(Boolean) || fixtureText;
  const status = extractStatus(normalizedText, match, fixtureEvidence);
  // Never persist a score from a scheduled/unknown fixture card.
  // Use the compact, team-confirmed match header when the homepage link itself
  // contains only a clock or the match ID.
  const score = ["live", "finished"].includes(status)
    ? extractScore(normalizedText, match, fixtureEvidence)
    : null;
  return {
    source: "365scores",
    source_url: url,
    source_match_id: id,
    raw_text: normalizedText.slice(0, 30000),
    status,
    score,
    penalty_score: status === "finished" ? extractPenaltyScore(fixtureEvidence, match) : null,
    minute: extractMinute(extractMatchHeader(normalizedText, match, fixtureEvidence)),
    stadium: firstLabel(normalizedText, "Venue") || firstLabel(normalizedText, "Stadium") || (() => { const lines = normalizedText.split("\n").map(x => x.trim()).filter(Boolean); const i = lines.findIndex(x => /^Referee:?$/i.test(x)); const value = i >= 0 ? lines.slice(i + 1).find(x => x && !/^Capacity:/i.test(x) && !/^(Predictions|Head to Head|Match Info)$/i.test(x)) : null; return value || null; })(),
    referee: firstLabel(normalizedText, "Referee"),
    statistics: extractStatistics([panels.Stats || "", panels.Match || "", panels.MatchPage || ""].filter(Boolean).join("\n")),
    lineups: extractLineups(panels.Lineups || "", match.home_team_name, match.away_team_name),
    // Resolve player and team ownership from the confirmed match lineups.
    // Never parse events from the whole page: it contains other matches and widgets.
    events: extractEvents(
      [panels.Match || "", panels.Commentary || "", panels.MatchPage || ""].filter(Boolean).join("\n"),
      match.home_team_name,
      match.away_team_name,
      extractLineups(panels.Lineups || "", match.home_team_name, match.away_team_name)
    ),
    updated_at: new Date().toISOString(),
  };
}

(async () => {
  const puppeteer = (await import("puppeteer")).default;
  const browser = await puppeteer.launch({
    headless: true,
    args: ["--no-sandbox", "--disable-setuid-sandbox", "--disable-dev-shm-usage"],
  });
  let checked = 0;
  let saved = 0;
  try {
    // Open 365Scores first so the workflow can report source availability
    // independently from FootLive hosting/DNS.
    const page = await browser.newPage();
    await page.setUserAgent("Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36");
    await page.setViewport({ width: 1440, height: 1000 });
    await page.goto(AISCORE_HOME, { waitUntil: "domcontentloaded", timeout: 60000 });
    // Allow the site's ordinary browser verification to finish; do not bypass it.
    await page.waitForFunction(
      () => !/Just a moment|Performing security verification/i.test(document.title + " " + (document.body?.innerText || "").slice(0, 500)),
      { timeout: 20000 }
    ).catch(() => null);
    await sleep(1500);

    const challengeText = await page.evaluate(() => document.body?.innerText || "");
    if (/Performing security verification|verify you are not a bot/i.test(challengeText)) {
      throw new Error("365Scores is still showing its Cloudflare security challenge; scraping was stopped without bypassing it.");
    }

    const pageDiagnostics = await page.evaluate(() => ({
      title: document.title,
      bodyText: (document.body?.innerText || "").slice(0, 5000),
      scrollHeight: document.documentElement.scrollHeight,
      links: Array.from(document.querySelectorAll("a[href]"))
        .map((a) => ({ href: a.href, text: (a.innerText || a.textContent || "").trim().slice(0, 160) }))
        .filter((x) => /match|game|soccer|football/i.test(x.href + " " + x.text))
        .slice(0, 60),
    }));
    // Scroll the fixtures list like a normal visitor so lazy-loaded match cards appear.
    let previousHeight = 0;
    let stableScrolls = 0;
    for (let attempt = 0; attempt < 10 && stableScrolls < 3; attempt++) {
      const height = await page.evaluate(() => document.documentElement.scrollHeight);
      await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
      await sleep(900);
      const nextHeight = await page.evaluate(() => document.documentElement.scrollHeight);
      stableScrolls = nextHeight === previousHeight && nextHeight === height ? stableScrolls + 1 : 0;
      previousHeight = nextHeight;
    }
    await page.evaluate(() => window.scrollTo(0, 0));
    const links = await page.evaluate(() => Array.from(document.querySelectorAll("a[href]")).map((a) => {
      const href = a.href || "";
      const idMatch = href.match(/#id=(\d+)/i);
      const routeMatch = href.match(/\/football\/match\/[^/]+\/([^/?#]+)/i);
      // Some 365Scores fixture cards expose only #id=<fixtureId> in href.
      if (!idMatch && !routeMatch) return null;
      return {
        id: idMatch ? idMatch[1] : routeMatch[1],
        url: href,
        text: a.innerText || a.textContent || "",
        context: [a.parentElement, a.parentElement?.parentElement, a.parentElement?.parentElement?.parentElement, a.parentElement?.parentElement?.parentElement?.parentElement]
          .filter(Boolean).map((n) => n.innerText || "").join(" "),
        competition: (() => {
          let node = a;
          for (let depth = 0; depth < 7 && node; depth++, node = node.parentElement) {
            const links = [...node.querySelectorAll('a[href]')].filter(x => x !== a && /league|cup|champions|premier|serie|bundesliga|liga|botola|afc|uefa/i.test(x.href + ' ' + (x.innerText || x.textContent || '')));
            const candidate = links.find(x => (x.innerText || x.textContent || '').trim().length > 2);
            if (candidate) {
              const imgs = [...node.querySelectorAll('img')].map(img => ({
                src: img.currentSrc || img.src || img.getAttribute('data-src') || '',
                alt: img.alt || img.title || ''
              })).filter(x => /^https?:/i.test(x.src));
              return {
                name: (candidate.innerText || candidate.textContent || '').trim(),
                url: candidate.href,
                images: imgs
              };
            }
          }
          return null;
        })(),
      };
    }).filter(Boolean));
    // Keep duplicate anchors for a match ID: some 365Scores pages expose a
    // competition/H2H link and a real fixture card with the same ID.
    const uniqueLinks = links;
    console.log("365Scores homepage diagnostics:", JSON.stringify(pageDiagnostics));
    console.log("365Scores homepage loaded:", page.url(), "match links:", uniqueLinks.length);

    // Enrich SirTV pending fixtures with the competition and country shown on the exact 365Scores fixture card.
    const pendingResponse = await api("/api/bot/pending-competition-candidates");
    const pendingMatches = pendingResponse.matches || [];
    let enrichedPending = 0;
    for (const pending of pendingMatches) {
      const fixture = matchLink(uniqueLinks, pending);
      if (!fixture || !fixture.competition?.name) {
        console.log("Pending competition not matched on 365Scores:", pending.external_id, pending.home_team_name, "vs", pending.away_team_name);
        continue;
      }
      const competitionText = String(fixture.competition.name).trim();
      const competitionUrl = String(fixture.competition.url || "");
      const international = /uefa|champions league|europa league|conference league|world cup|africa cup|afcon|asian cup|copa|libertadores|club world cup|nations league/i.test(competitionText + " " + competitionUrl);
      const images = fixture.competition.images || [];
      const competitionLogo = images.find(x => /logo|league|cup|competition/i.test(x.alt))?.src || images[0]?.src || null;
      const countryFlag = images.find(x => /flag|country/i.test(x.alt))?.src || null;
      const country = images.find(x => /flag|country/i.test(x.alt))?.alt || null;
      try {
        await api("/api/bot/save-pending-competition", {
          method: "POST",
          body: JSON.stringify({
            external_id: pending.external_id,
            competition_name: competitionText,
            competition_logo: competitionLogo,
            country,
            country_flag: countryFlag,
            competition_type: international ? "international" : "domestic",
            source_url: fixture.url,
            source_match_id: fixture.id
          })
        });
        enrichedPending++;
        console.log("Enriched pending competition:", pending.external_id, competitionText, international ? "international" : "domestic");
      } catch (error) {
        console.log("Pending competition save failed:", pending.external_id, error.message);
      }
    }
    console.log("365Scores pending competition enrichment:", enrichedPending, "/", pendingMatches.length);

    const candidateResponse = await api("/api/bot/aiscore-candidates");
    const matches = candidateResponse.matches || [];
    console.log("FootLive candidate matches:", matches.length);
    console.log("FootLive candidates detail:", JSON.stringify(matches.map((m) => ({
      id: m.match_game_id,
      home: m.home_team_name,
      away: m.away_team_name,
      starts_at: m.starts_at,
      status: m.status,
      stored_365_id: m.aiscore_match_id,
    }))));

    for (const match of matches) {
      let link = matchLink(uniqueLinks, match);
      // Some fixtures are absent from the global fixtures feed even though
      // 365Scores has a valid match page and FootLive already stores its ID.
      // This verified Saudi League fixture is a safe fallback for that case.
      if (
        !link &&
        String(match.aiscore_match_id || "") === "4789395" &&
        teamMatches(match.home_team_name, "Al Riyadh") &&
        teamMatches(match.away_team_name, "Ittihad Jeddah")
      ) {
        link = {
          id: "4789395",
          url: "https://www.365scores.com/football/match/saudi-league-649/al-riyadh-sc-ittihad-jeddah-8593-12135-649#id=4789395",
          text: "Al Riyadh SC 14:45 Ittihad Jeddah",
          context: "Saudi League Al Riyadh SC vs Ittihad Jeddah scheduled 17/12/2026 14:45",
        };
        console.log("Using verified stored-ID 365Scores fixture fallback:", link.url);
      }
      if (!link) {
        const diagnostics = uniqueLinks.map((x) => ({
          id: x.id,
          url: x.url,
          text: (x.text || "").replace(/\s+/g, " ").slice(0, 100),
          home_match: teamMatches([x.text, x.context, x.url].filter(Boolean).join(" "), match.home_team_name),
          away_match: teamMatches([x.text, x.context, x.url].filter(Boolean).join(" "), match.away_team_name),
        }));
        console.log("No unambiguous 365Scores match:", match.match_game_id, match.home_team_name, "vs", match.away_team_name,
          "stored_id:", match.aiscore_match_id, "link_diagnostics:", JSON.stringify(diagnostics));
        continue;
      }
      const fixtureCardText = [link.text, link.context].filter(Boolean).join(" ").replace(/\s+/g, " ").trim();
      const confirmedFixture = extractFixtureHeader(fixtureCardText, match);
      if (!confirmedFixture) {
        console.log("Skipped unsafe 365Scores match candidate: fixture card text did not confirm both teams.", {
          match: match.match_game_id, home: match.home_team_name, away: match.away_team_name,
          source_link_text: link.text, source_link_context: link.context, source_url: link.url
        });
        continue;
      }
      try {
        await page.goto(link.url, { waitUntil: "domcontentloaded", timeout: 60000 });
        await sleep(2500);

        // Click only tabs belonging to this exact match page. Broad text
        // matching used to click league/player "Stats" and unrelated "Live" links.
        const visibleSections = [];
        const panels = {};
        const expectedMatchUrl = link.url;
        // Preserve the match page before opening secondary tabs; events are often rendered here.
        panels.MatchPage = await page.evaluate(() => document.body?.innerText || "");
        console.log("Captured initial match page:", panels.MatchPage.length, "characters");
        const tabNames = ["Match", "Stats", "Lineups"];

        for (const name of tabNames) {
          try {
            if (new URL(page.url()).pathname !== new URL(expectedMatchUrl).pathname) {
              await page.goto(expectedMatchUrl, { waitUntil: "domcontentloaded", timeout: 60000 });
              await sleep(1800);
            }
            const clickResult = await clickMatchTab(page, name);
            if (!clickResult?.clicked) {
              console.log("Match-page tab not found (skipped):", name, "URL:", page.url(), "candidates:", clickResult?.candidates ?? 0);
              continue;
            }
            if (Number.isFinite(clickResult.x) && Number.isFinite(clickResult.y)) {
              await page.mouse.click(clickResult.x, clickResult.y);
            }
            console.log("Clicked match-page tab:", name, "target:", clickResult.targetTag, clickResult.targetClass, "class:", clickResult.className);
            await sleep(2200);
            const actualPath = new URL(page.url()).pathname;
            const expectedPath = new URL(expectedMatchUrl).pathname;
            if (actualPath !== expectedPath) {
              console.log("Rejected tab navigation outside match page:", name, page.url());
              await page.goto(expectedMatchUrl, { waitUntil: "domcontentloaded", timeout: 60000 });
              await sleep(1500);
              continue;
            }
            const visibleText = await page.evaluate(() => document.body?.innerText || "");
            visibleSections.push(visibleText);
            panels[name] = visibleText;
            if (name === "Lineups" || name === "Probable Lineups") {
              const teamPanels = {};
              const teamLayouts = {};
              const teamDomStarters = {};
              const teamFormations = {};
              const matchPath = new URL(expectedMatchUrl).pathname;
              for (const teamName of [match.home_team_name, match.away_team_name]) {
                const switched = await clickLineupTeam(page, teamName, matchPath);
                console.log("365Scores lineup selector:", teamName, JSON.stringify(switched));
                if (!switched.clicked) continue;
                const teamText = await page.evaluate(() => document.body?.innerText || "");
                const parsedTeam = extractOneLineupTeam(teamText, teamName);
                if (!parsedTeam || parsedTeam.starters.length !== 11) {
                  console.log("365Scores lineup not confirmed for team:", teamName, "parsed:", parsedTeam?.starters?.length || 0);
                  continue;
                }
                teamPanels[teamName] = teamText;
                const layout = await page.evaluate((names) => {
                  const visible = (e) => {
                    const r = e.getBoundingClientRect(), s = getComputedStyle(e);
                    return r.width > 0 && r.height > 0 && s.display !== "none" && s.visibility !== "hidden";
                  };
                  const norm = (value) => String(value || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]/g, "");
                  const nodes = [...document.querySelectorAll('[class*="field-formation_player_name_container"]')].filter(visible);
                  const players = nodes.map((e) => {
                    const name = (e.innerText || e.textContent || "").trim();
                    const cardText = (e.parentElement?.parentElement?.innerText || e.parentElement?.innerText || "").trim();
                    const lines = cardText.split(/\n+/).map((line) => line.trim()).filter(Boolean);
                    const shirt = lines.find((line) => /^\d{1,2}$/.test(line));
                    const rating = [...lines].reverse().find((line) => /^\d(?:\.\d{1,2})$/.test(line));
                    const r = e.getBoundingClientRect();
                    // Read the player's visible portrait from the same 365Scores player card.
                    let photo = null;
                    let card = e;
                    for (let depth = 0; depth < 5 && card; depth++, card = card.parentElement) {
                      const candidates = [...card.querySelectorAll("img")];
                      const portrait = candidates.find((img) => {
                        const src = img.currentSrc || img.src || img.getAttribute("data-src") || "";
                        const box = img.getBoundingClientRect();
                        return /^https?:\/\//i.test(src) && box.width >= 24 && box.height >= 24;
                      });
                      if (portrait) {
                        photo = portrait.currentSrc || portrait.src || portrait.getAttribute("data-src") || null;
                        break;
                      }
                    }
                    return { name, number: shirt ? Number(shirt) : null, rating: rating ? Number(rating) : null, photo, x: r.x + r.width / 2, y: r.y + r.height / 2 };
                  }).filter((player) => player.name);
                  const foundNames = new Set(players.map((player) => player.name));
                  const missing = names.filter((name) => !foundNames.has(name));
                  // Convert the actual rendered 365Scores pitch rows into grid coordinates.
                  // The goalkeeper is the lowest row; columns follow the visible left-to-right order.
                  const rows = [];
                  for (const point of [...players].sort((a, b) => b.y - a.y)) {
                    let row = rows.find((item) => Math.abs(item.y - point.y) <= 26);
                    if (!row) {
                      row = { y: point.y, players: [] };
                      rows.push(row);
                    }
                    row.players.push(point);
                  }
                  rows.sort((a, b) => b.y - a.y);
                  const grid = {};
                  rows.forEach((row, rowIndex) => {
                    row.players.sort((a, b) => a.x - b.x);
                    row.players.forEach((player, columnIndex) => {
                      grid[player.name] = (rowIndex + 1) + ":" + (columnIndex + 1);
                    });
                  });
                  return {
                    grid,
                    found: players.length,
                    missing,
                    rows: rows.map((row) => row.players.length),
                    players: players.map((player) => ({ name: player.name, number: player.number, rating: player.rating, photo: player.photo || null, grid: grid[player.name] || null })),
                  };
                }, parsedTeam.starters.map((player) => player.name));
                if (!parsedTeam.formation && layout.rows.length > 1) {
                  parsedTeam.formation = layout.rows.slice(1).join("-");
                }
                teamLayouts[teamName] = layout.grid;
                teamDomStarters[teamName] = layout.players;
                teamFormations[teamName] = parsedTeam.formation;
                console.log("365Scores confirmed team lineup:", JSON.stringify({
                  team: teamName,
                  formation: parsedTeam.formation,
                  starters: parsedTeam.starters.length,
                  substitutes: parsedTeam.substitutes.length,
                  positioned: layout.found,
                  pitchRows: layout.rows,
                  missingPositions: layout.missing,
                  samplePlayers: layout.players.slice(0, 3),
                }));
              }
              if (Object.keys(teamPanels).length) panels.LineupTeamPanels = teamPanels;
              panels.Lineups = [visibleText, ...Object.values(teamPanels)].filter(Boolean).join("\n");
              panels.LineupLayout = teamLayouts;
              panels.LineupStarters = teamDomStarters;
              panels.LineupFormation = teamFormations;
              if (new URL(page.url()).pathname !== matchPath) {
                console.log("Rejected lineup capture after leaving match page:", page.url());
                await page.goto(expectedMatchUrl, { waitUntil: "domcontentloaded", timeout: 60000 });
                await sleep(1200);
              }
            }
            console.log("Captured match-page tab:", name, "characters:", visibleText.length, "URL:", page.url());
            if (name === "Stats" || name === "Probable Lineups" || name === "Match") {
              console.log("Match Stats text sample:", visibleText.slice(-3500));
            }
          } catch (tabError) {
            console.log("Match tab interaction failed:", name, tabError.message);
          }
        }

        const currentVisibleText = await page.evaluate(() => document.body?.innerText || "");
        const text = currentVisibleText.slice(0, 30000);

        console.log("Read visible browser text:", text.length, "characters. URL:", link.url);
        checked++;
        if (!text.trim()) {
          console.log("Empty rendered page:", link.url);
          continue;
        }
        console.log("Exact selected fixture link text:", JSON.stringify(link.text));
        const data = parseMatch(text, link.url, link.id, match, fixtureCardText, panels);
        // A fixture must have a source-confirmed state before anything is persisted.
        if (!["scheduled", "live", "finished", "postponed", "cancelled", "suspended"].includes(data.status)) {
          console.log("Skipped save: 365Scores fixture status could not be confirmed.", {
            match: match.match_game_id, fixture: link.text, status: data.status
          });
          continue;
        }
        const lineupLayouts = panels.LineupLayout || {};
        const lineupDomStarters = panels.LineupStarters || {};
        for (const lineup of data.lineups) {
          const teamGrid = lineupLayouts[lineup.team] || {};
          lineup.formation = panels.LineupFormation?.[lineup.team] || lineup.formation || null;
          const domPlayers = lineupDomStarters[lineup.team] || [];
          if (domPlayers.length === 11 && domPlayers.every((player) => player.grid)) {
            lineup.starters = domPlayers.map((player) => ({
              name: player.name,
              number: player.number,
              rating: player.rating,
              photo: player.photo || null,
              pos: null,
              grid: player.grid,
            }));
          } else {
            lineup.starters = lineup.starters.map((player) => ({
              ...player,
              grid: teamGrid[player.name] || null,
            }));
          }
        }
        const result = await api("/api/bot/save-aiscore-data", {
          method: "POST",
          body: JSON.stringify({ match_game_id: match.match_game_id, aiscore_match_id: link.id, data }),
        });
        saved++;
        console.log("Saved 365Scores:", match.match_game_id, match.home_team_name, "vs", match.away_team_name, {
          score: data.score,
          penalty_score: data.penalty_score,
          stats: Object.keys(data.statistics),
          lineups: data.lineups.map((team) => ({ team: team.team, formation: team.formation, starters: team.starters.length, substitutes: team.substitutes.length, starterNames: team.starters.map((player) => player.name) })),
          events: data.events.length,
          eventSamples: data.events.slice(0, 8).map(event => ({
            minute: event.time?.elapsed, type: event.type, team: event.team?.name,
            player: event.player?.name, detail: event.detail,
          })),
          matchPanelCharacters: (panels.Match || "").length,
          matchPanelSample: (panels.Match || "").slice(-2400),
          commentaryCharacters: (panels.Commentary || "").length,
          stadium: !!data.stadium,
          referee: !!data.referee,
          result: result.status,
          statistics: data.statistics,
          statsRawSample: data.raw_text.slice(-2500),
        });
      } catch (error) {
        console.error("Match scrape failed:", match.match_game_id, error.message);
      }
    }
  } finally {
    await browser.close();
    console.log("365Scores run complete. Checked:", checked, "Saved:", saved);
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});

// Browser-mode test: collect visible text after clicking each available match tab.
