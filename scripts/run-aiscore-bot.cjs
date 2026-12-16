const BASE_URL = (process.env.FOOTLIVE_BASE_URL || "https://footlive.ethiodeploy.xyz").replace(/\/+$/, "");
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const AISCORE_HOME = "https://www.365scores.com/match-fixtures";
// Use Puppeteer as a normal browser: open pages, click visible tabs, and read rendered on-screen text.
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function clickMatchTab(page, label, expectedUrl) {
  return page.evaluate(({ target, expectedPath, expectedHash }) => {
    const norm = (value) => String(value || "").replace(/\\s+/g, " ").trim().toLowerCase();
    const wanted = norm(target);
    const visible = (el) => {
      const rect = el.getBoundingClientRect();
      const style = getComputedStyle(el);
      return rect.width > 0 && rect.height > 0 && rect.top < 900 &&
        style.visibility !== "hidden" && style.display !== "none";
    };

    // Only use controls whose own destination remains on this exact match.
    // This prevents the global/league "Stats" links from being mistaken for
    // the match's Stats tab.
    const candidates = Array.from(document.querySelectorAll("a[href],button,[role='tab'],[role='button']"))
      .filter(visible)
      .filter((el) => norm(el.innerText || el.getAttribute("aria-label") || el.textContent) === wanted)
      .map((el) => {
        const anchor = el.matches("a[href]") ? el : el.closest("a[href]");
        const control = anchor || el.closest("button,[role='tab'],[role='button']") || el;
        const rect = control.getBoundingClientRect();
        let sameMatch = false;
        if (anchor) {
          try {
            const u = new URL(anchor.href, location.href);
            sameMatch = u.origin === location.origin &&
              u.pathname === expectedPath &&
              (!expectedHash || !u.hash || u.hash === expectedHash);
          } catch (_) { sameMatch = false; }
        } else {
          // Non-link controls are accepted only when explicitly marked as a
          // tab/button and nested in a match navigation container.
          const nav = control.closest("[class*='navigation-tabs'],[class*='match-tabs'],[role='tablist']");
          sameMatch = !!nav && (control.matches("button,[role='tab'],[role='button']"));
        }
        return { control, rect, sameMatch, cls: String(control.className || "") };
      })
      .filter((x) => x.sameMatch && x.rect.top >= 60 && x.rect.top <= 850 && x.rect.width < 600)
      .sort((a,b) => (a.rect.top-b.rect.top) || (a.rect.left-b.rect.left));

    const chosen = candidates[0];
    if (!chosen) return { clicked:false, candidates:candidates.length };
    chosen.control.scrollIntoView({ block:"center", inline:"center" });
    chosen.control.click();
    return { clicked:true, candidates:candidates.length, className:chosen.cls.slice(0,120) };
  }, {
    target: label,
    expectedPath: new URL(expectedUrl).pathname,
    expectedHash: new URL(expectedUrl).hash
  });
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
    ["alfeiha", "alfeih", "alfeihafc", "alfeihaclub", "alfaeha", "alfaeih"],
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

  // Prefer the match slug in the URL. Parent-card text can contain
  // neighbouring fixtures and made unrelated links look ambiguous.
  if (match.aiscore_match_id) {
    const existing = links.find((x) =>
      x.id === String(match.aiscore_match_id) ||
      x.url === String(match.aiscore_match_id) ||
      (x.url || "").includes("#id=" + String(match.aiscore_match_id))
    );
    if (existing) return existing;
  }

  const urlCandidates = links.filter((link) => {
    const url = String(link.url || "").split("#")[0].toLowerCase();
    return teamMatches(url, homeName) && teamMatches(url, awayName);
  });
  if (urlCandidates.length === 1) return urlCandidates[0];

  // If the URL slug is not descriptive enough, use the link's own visible
  // label only; never use parent context spanning multiple fixture cards.
  const textCandidates = links.filter((link) => {
    const source = String(link.text || "");
    return teamMatches(source, homeName) && teamMatches(source, awayName);
  });
  return textCandidates.length === 1 ? textCandidates[0] : null;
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

function extractFixtureHeader(text, match) {
  const lines = String(text || "").replace(/\r/g, "").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const pairs = [];
  for (let i = 0; i < lines.length; i++) {
    if (/\bvs\b/i.test(lines[i])) continue;
    if (!teamMatches(lines[i], match?.home_team_name)) continue;
    for (let j = Math.max(0, i - 2); j < Math.min(lines.length, i + 10); j++) {
      if (j === i || !teamMatches(lines[j], match?.away_team_name)) continue;
      const start = Math.min(i, j), end = Math.max(i, j);
      const snippet = lines.slice(Math.max(0, start - 2), Math.min(lines.length, end + 3)).join("\n");
      const score = /(?:^|\n)\s*\d{1,2}\s*(?:\n\s*[-–]\s*\n|[-–])\s*\d{1,2}(?:\n|$)/m.test(snippet);
      const status = /\b(Ended|Finished|Full Time|FT|Live|In Play|Halftime|HT)\b/i.test(snippet);
      pairs.push({ snippet, distance: end - start, score, status });
    }
  }
  pairs.sort((a,b) => Number(b.score) - Number(a.score) || Number(b.status) - Number(a.status) || a.distance - b.distance);
  return pairs[0]?.snippet || "";
}

function extractMatchHeader(text, match) {
  // Prefer the exact fixture row: the page may include other live scores
  // (for example Liverpool 4-2) above the requested match.
  const fixture = extractFixtureHeader(text, match);
  if (fixture) return fixture;
  const lines = String(text || "").replace(/\r/g, "").split(/\n+/);
  const home = normalize(match?.home_team_name);
  const away = normalize(match?.away_team_name);
  const titleIndex = lines.findIndex((line) => {
    const value = normalize(line);
    return value.includes(home) && value.includes(away) && /\bvs\b/i.test(line);
  });
  return titleIndex >= 0 ? lines.slice(titleIndex, titleIndex + 10).join("\n").slice(0, 900) : "";
}

function extractAboutScore(text, match) {
  // Explicit score sentence for this match only; never mine H2H score cards.
  const lines = String(text || "").replace(/\u00a0/g, " ").split(/\n+/);
  const aboutIndex = lines.findIndex(line => /^About\s+/i.test(line.trim()));
  if (aboutIndex < 0) return null;
  const block = lines.slice(aboutIndex, aboutIndex + 8).join(" ").replace(/\s+/g, " ");
  const home = String(match?.home_team_name || "").replace(/[.*+?^$|()[\]\\]/g, "\\$&");
  const away = String(match?.away_team_name || "").replace(/[.*+?^$|()[\]\\]/g, "\\$&");
  const re = new RegExp("score of\\s+" + home + "\\s+(\\d{1,2})\\s*[-–]\\s*(\\d{1,2})\\s+" + away, "i");
  const found = block.match(re);
  return found ? { home: Number(found[1]), away: Number(found[2]) } : null;
}

function extractFixtureScore(fixtureText, match) {
  const source = String(fixtureText || "").replace(/\u00a0/g, " ").replace(/\s+/g, " ").trim();
  if (!source || /\b(Penalties|Penalty Shootout)\b/i.test(source)) return null;
  if (!teamMatches(source, match?.home_team_name) || !teamMatches(source, match?.away_team_name)) return null;
  const found = source.match(/\b(\d{1,2})\s*[-–]\s*(\d{1,2})\b/);
  return found ? { home: Number(found[1]), away: Number(found[2]) } : null;
}

function extractScore(text, match, fixtureText) {
  // The fixture score shown while a shootout is underway is the penalty tally,
  // not the regular-time score. The About paragraph can repeat that same
  // misleading tally, so never save either as the match score.
  if (/\b(Penalties|Penalty Shootout)\b/i.test(String(fixtureText || ""))) return null;
  return extractAboutScore(text, match) || extractFixtureScore(fixtureText, match);
}

function extractStatus(text, match, fixtureText) {
  const source = String(fixtureText || "").replace(/\s+/g, " ").trim();
  // Check terminal states before the generic word "Penalties".
  if (/\b(After Penalties|Ended|Just Ended|Finished|Full Time)\b/i.test(source)) return "finished";
  if (/\b(Penalties|Penalty Shootout|Extra Time|Live|In Play|\d{1,3}\s*['′’]|\d{1,3}:\d{2})\b/i.test(source)) return "live";
  if (/\b(Postponed)\b/i.test(source)) return "postponed";
  if (/\b(Suspended)\b/i.test(source)) return "suspended";
  if (/\b(Cancelled|Canceled)\b/i.test(source)) return "cancelled";
  if (/\b(Not started|Scheduled|Upcoming|Tomorrow|Today)\b/i.test(source)) return "scheduled";
  return null;
}

function extractMinute(text) {
  const found = [...text.matchAll(/\b(\d{1,3})\s*(?:'|′|’)\s*(?:\+\s*\d+)?/g)].map((m) => Number(m[1])).filter((n) => n <= 150);
  return found.length ? Math.max(...found) : null;
}

function extractStatistics(text) {
  const stats = {};
  // Use the actual match Stats panel, not Key Players or Shot Map summaries.
  const marker = "\nStats\n";
  const start = text.lastIndexOf(marker);
  const raw = start >= 0 ? text.slice(start + marker.length) : text;
  const endMarkers = ["\nShot Map\n", "\nPredictions\n", "\nMatch Info\n", "\nHead to Head\n"];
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

function extractLineups(text, homeName, awayName) {
  // Restrict parsing to the Lineups panel. The previous broad section included
  // commentary, key players and unrelated page text as fake player names.
  const lines = text.replace(/\u00a0/g, " ").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const navIndex = lines.findIndex((x, i) => /^Lineups$/i.test(x) && i < 45);
  if (navIndex < 0) return [];
  let start = navIndex + 1;
  // Skip the tab navigation and find the actual team heading.
  while (start < lines.length && !teamMatches(lines[start], homeName) && !teamMatches(lines[start], awayName)) start++;
  if (start >= lines.length) return [];
  const result = [];
  let current = null;
  for (let i = start; i < lines.length; i++) {
    const clean = lines[i].replace(/\s+/g, " ").trim();
    if (/^(Stats|Trends|News|Head to Head|Commentary|Match Events|Key Players|Match Info)$/i.test(clean)) break;
    const isHome = teamMatches(clean, homeName) && clean.length < 80;
    const isAway = teamMatches(clean, awayName) && clean.length < 80;
    if (isHome || isAway) {
      const teamName = isHome ? homeName : awayName;
      if (result.some(x => x.team === teamName)) continue;
      current = { team: teamName, formation: null, starters: [], substitutes: [] };
      result.push(current);
      continue;
    }
    if (!current) continue;
    const formation = clean.match(/\b(4-\d-\d(?:-\d)?|3-\d-\d(?:-\d)?|5-\d-\d(?:-\d)?)\b/);
    if (formation) { current.formation = formation[1]; continue; }
    if (/^(substitutes|bench|reserves|starting xi|starting lineup|formation)$/i.test(clean)) {
      if (/substitutes|bench|reserves/i.test(clean)) current._subs = true;
      continue;
    }
    // Only accept plausible player-name rows, never stats, minutes or labels.
    if (
      clean.length >= 3 && clean.length <= 55 &&
      !/^\d+(?:\.\d+)?%?$/.test(clean) &&
      !/^\d{1,2}:\d{2}$/.test(clean) &&
      !/^(goalkeeper|defender|midfielder|attacker|coach|captain|lineups?)$/i.test(clean) &&
      !/^(substitutes|bench|reserves|starting xi|starting lineup)$/i.test(clean)
    ) {
      (current._subs ? current.substitutes : current.starters).push(clean);
    }
  }
  return result.length === 2 ? result.map(({ _subs, ...team }) => team) : [];
}

function extractEvents(text, homeName, awayName) {
  const lines = text.replace(/\u00a0/g, " ").split(/\n+/).map(x => x.trim()).filter(Boolean);
  const events = [];
  const seen = new Set();
  const isMinute = (line) => {
    const m = line.match(/^(?:\+\s*)?(\d{1,3})\s*(?:'|′|’)(?:\s*\+\s*\d+)?$/);
    return m ? Number(m[1]) : null;
  };
  for (let i = 0; i < lines.length; i++) {
    const minute = isMinute(lines[i]);
    if (minute === null || minute > 150) continue;
    const following = [];
    for (let j = i + 1; j < Math.min(lines.length, i + 5); j++) {
      if (isMinute(lines[j]) !== null) break;
      if (/^(?:Commentary|Live|All|Top|Halftime|Match Events|Key Players|See All)$/i.test(lines[j])) continue;
      if (/^\d{1,3}$/.test(lines[j])) continue;
      following.push(lines[j]);
    }
    const detail = following.find(x => /\b(goal|scor|foul|card|substitut|penalt|offside|corner|save|miss|var|kick|assist|yellow|red)\b/i.test(x))
      || following.slice(0, 2).join(" / ");
    if (!detail || detail.length < 3) continue;
    const key = minute + "|" + detail.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    const lower = detail.toLowerCase();
    let type = "Other";
    if (/\b(goal|scored|scores|own goal)\b/.test(lower)) type = "Goal";
    else if (/\b(yellow card|red card|booked)\b/.test(lower)) type = "Card";
    else if (/\b(substitution|substituted|replaced)\b/.test(lower)) type = "subst";
    else if (/\b(var|video assistant)\b/.test(lower)) type = "Var";
    const teamName = teamMatches(detail, homeName) ? homeName : (teamMatches(detail, awayName) ? awayName : null);
    events.push({
      time: { elapsed: minute, extra: null },
      type,
      detail,
      player: { name: null },
      team: { name: teamName },
      comments: null,
      own_goal: /\bown goal\b/i.test(detail),
      penalty: /\bpenalt\b/i.test(detail),
      missed_penalty: /\b(penalty|pen\.)\b.*\b(missed|saved|miss)\b/i.test(detail),
    });
  }
  return events;
}

function parseMatch(text, url, id, match, fixtureText) {
  const normalizedText = text.replace(/\r/g, "").replace(/[ \t]+/g, " ").replace(/\n{2,}/g, "\n").trim();
  const penalties = /\b(Penalties|Penalty Shootout)\b/i.test(String(fixtureText || ""));
  return {
    source: "365scores",
    source_url: url,
    source_match_id: id,
    raw_text: normalizedText.slice(0, 30000),
    status: extractStatus(normalizedText, match, fixtureText),
    // During a shootouts, 365Scores' visible score is the penalty tally.
    // Clear regular-time score rather than showing the penalty tally as match score.
    score: penalties ? { home: null, away: null } : extractScore(normalizedText, match, fixtureText),
    // A shootout has no match minute; never carry a stale minute from H2H/news.
    minute: penalties ? null : (() => { const m = String(fixtureText || "").match(/\b(\d{1,3})\s*(?:'|′|’)/); return m ? Number(m[1]) : null; })(),
    stadium: firstLabel(normalizedText, "Venue") || firstLabel(normalizedText, "Stadium") || (() => { const lines = normalizedText.split("\\n").map(x => x.trim()).filter(Boolean); const i = lines.findIndex(x => /^Referee:?$/i.test(x)); const value = i >= 0 ? lines.slice(i + 1).find(x => x && !/^Capacity:/i.test(x) && !/^(Predictions|Head to Head|Match Info)$/i.test(x)) : null; return value || null; })(),
    referee: firstLabel(normalizedText, "Referee"),
    // Suppress unverified page-wide data rather than mixing other matches.
    statistics: {},
    lineups: [],
    events: [],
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
      const m = a.href.match(/\/football\/match\/[^/]+\/([^/?#]+)/i);
      if (!m) return null;
      const idMatch = a.href.match(/#id=(\d+)/i);
      return {
        id: idMatch ? idMatch[1] : m[1],
        url: a.href,
        text: a.innerText || a.textContent || "",
        context: [a.parentElement, a.parentElement?.parentElement, a.parentElement?.parentElement?.parentElement]
          .filter(Boolean).map((n) => n.innerText || "").join(" "),
      };
    }).filter(Boolean));
    const uniqueLinks = Array.from(new Map(links.map((x) => [x.id, x])).values());
    console.log("365Scores homepage diagnostics:", JSON.stringify(pageDiagnostics));
    console.log("365Scores homepage loaded:", page.url(), "match links:", uniqueLinks.length);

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
      const link = matchLink(uniqueLinks, match);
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
      try {
        await page.goto(link.url, { waitUntil: "domcontentloaded", timeout: 60000 });
        await sleep(2500);

        // Click only tabs belonging to this exact match page. Broad text
        // matching used to click league/player "Stats" and unrelated "Live" links.
        const visibleSections = [];
        const expectedMatchUrl = link.url;
        const tabNames = ["Stats", "Lineups", "Live", "More"];

        for (const name of tabNames) {
          try {
            if (new URL(page.url()).pathname !== new URL(expectedMatchUrl).pathname) {
              await page.goto(expectedMatchUrl, { waitUntil: "domcontentloaded", timeout: 60000 });
              await sleep(1800);
            }
            const clickResult = await clickMatchTab(page, name, expectedMatchUrl);
            if (!clickResult?.clicked) {
              console.log("Match-page tab not found (skipped):", name, "URL:", page.url(), "candidates:", clickResult?.candidates ?? 0);
              continue;
            }
            console.log("Clicked match-page tab:", name, "candidates:", clickResult.candidates, "class:", clickResult.className);
            await sleep(1200);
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
            console.log("Captured match-page tab:", name, "characters:", visibleText.length, "URL:", page.url());
            if (name === "Stats") {
              console.log("Match Stats text sample:", visibleText.slice(-3500));
            }
          } catch (tabError) {
            console.log("Match tab interaction failed:", name, tabError.message);
          }
        }

        const currentVisibleText = await page.evaluate(() => document.body?.innerText || "");
        const text = [...visibleSections, currentVisibleText]
          .filter(Boolean)
          .join("\n\n")
          .slice(0, 30000);

        console.log("Read visible browser text:", text.length, "characters. URL:", link.url, "fixture row:", link.text);
        checked++;
        if (!text.trim()) {
          console.log("Empty rendered page:", link.url);
          continue;
        }
        const data = parseMatch(text, link.url, link.id, match, link.text);
        const result = await api("/api/bot/save-aiscore-data", {
          method: "POST",
          body: JSON.stringify({ match_game_id: match.match_game_id, aiscore_match_id: link.id, data }),
        });
        saved++;
        console.log("Saved 365Scores:", match.match_game_id, match.home_team_name, "vs", match.away_team_name, {
          score: data.score,
          stats: Object.keys(data.statistics),
          lineups: data.lineups.length,
          events: data.events.length,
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
