const BASE_URL = (process.env.FOOTLIVE_BASE_URL || "https://footlive.ethiodeploy.xyz").replace(/\/+$/, "");
const TOKEN = process.env.FOOTLIVE_BOT_TOKEN;
const AISCORE_HOME = "https://www.365scores.com/match-fixtures";
// Use Puppeteer as a normal browser: open pages, click visible tabs, and read rendered on-screen text.
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function clickMatchTab(page, label, expectedUrl) {
  return page.evaluate(({ target, expectedPath }) => {
    const norm = (value) => String(value || "").replace(/\s+/g, " ").trim().toLowerCase();
    const wanted = norm(target);
    const visible = (el) => {
      const rect = el.getBoundingClientRect();
      const style = window.getComputedStyle(el);
      return rect.width > 0 && rect.height > 0 &&
        style.visibility !== "hidden" && style.display !== "none" && !el.disabled;
    };

    // Only interact with real match-page tabs. Do not click generic "Stats",
    // "Live" or player/league links elsewhere in the page.
    const nodes = Array.from(document.querySelectorAll("[role='tab'], a[href]"))
      .filter(visible)
      .filter((el) => {
        const label = norm(el.innerText || el.getAttribute("aria-label") || el.textContent);
        if (label !== wanted) return false;
        if (el.matches("[role='tab']")) return true;
        try {
          const url = new URL(el.href, location.href);
          return url.origin === location.origin && url.pathname === expectedPath;
        } catch (_) {
          return false;
        }
      })
      .sort((a, b) => Number(b.matches("[role='tab']")) - Number(a.matches("[role='tab']")));

    const node = nodes[0];
    if (!node) return false;
    node.scrollIntoView({ block: "center", inline: "center" });
    node.click();
    return true;
  }, { target: label, expectedPath: new URL(expectedUrl).pathname });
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

  const variants = new Set([team]);
  const aliases = {
    parissaintgermain: ["psg", "paris"],
    crystalpalace: ["palace"],
    manchestercity: ["mancity"],
    manchesterunited: ["manutd", "manunited"],
    inter: ["intermilan", "internazionale"],
    atleticomadrid: ["atletico", "atleticodemadrid", "atlmadrid"],
    bayernmunich: ["bayernmunchen"],
    tottenhamhotspur: ["spurs"],
    wolverhamptonwanderers: ["wolves"],
    alnassr: ["alnassrriyadh", "alnassrfc"],
    alfeih: ["alfeihafc", "alfeihaclub"],
  };
  for (const alias of aliases[team] || []) variants.add(normalize(alias));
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

function extractScore(text) {
  const scoreSection = section(text, ["Score"], ["Venue", "Stadium", "Referee", "Status", "Lineups", "Stats", "Statistics", "Live"]);
  const m = (scoreSection || text.slice(0, 1800)).match(/\b(\d{1,2})\s*[-:]\s*(\d{1,2})\b/);
  return m ? { home: Number(m[1]), away: Number(m[2]) } : null;
}

function extractStatus(text) {
  const explicit = text.match(/(?:^|\n)\s*(?:Match\s+)?Status\s*:?\s*(Live|In Play|1st Half|2nd Half|Half Time|HT|Extra Time|Ended|Finished|Full Time|Not started|Scheduled|Upcoming|Postponed|Suspended|Cancelled|Canceled)\b/i);
  if (explicit) {
    const value = explicit[1].toLowerCase();
    if (["ended", "finished", "full time"].includes(value)) return "finished";
    if (["live", "in play", "1st half", "2nd half", "half time", "ht", "extra time"].includes(value)) return "live";
    if (["not started", "scheduled", "upcoming"].includes(value)) return "scheduled";
    if (value === "postponed") return "postponed";
    if (value === "suspended") return "suspended";
    return "cancelled";
  }
  if (/\b(Full Time|Match Finished|Ended|Finished)\b/i.test(text)) return "finished";
  if (/\b(In Play|1st Half|2nd Half|Half Time|Extra Time)\b/i.test(text) || /(?:^|\n)\s*Live\s*(?:\n|$)/i.test(text)) return "live";
  if (/\b(Not started|Scheduled|Upcoming)\b/i.test(text)) return "scheduled";
  if (/\b(Postponed)\b/i.test(text)) return "postponed";
  if (/\b(Suspended)\b/i.test(text)) return "suspended";
  if (/\b(Cancelled|Canceled)\b/i.test(text)) return "cancelled";
  return null;
}

function extractMinute(text) {
  const found = [...text.matchAll(/\b(\d{1,3})\s*(?:'|′|’)\s*(?:\+\s*\d+)?/g)].map((m) => Number(m[1])).filter((n) => n <= 150);
  return found.length ? Math.max(...found) : null;
}

function extractStatistics(text) {
  const stats = {};
  const labels = {
    possession: /(?:ball\s*)?possession/i,
    shots: /(?:total\s*)?shots(?!\s+on\s+(?:target|goal))/i,
    shots_on_target: /(?:shots?\s+on\s+(?:target|goal)|on\s+target)/i,
    corners: /(?:corner\s+kicks|corners)/i,
    fouls: /fouls/i,
    yellow_cards: /yellow\s+cards?/i,
    red_cards: /red\s+cards?/i,
    offsides: /offsides?/i,
    saves: /saves?/i,
    expected_goals: /expected\s+goals|\bxg\b/i,
  };
  const lines = text.replace(/\u00a0/g, " ").split(/\n+/).map((line) => line.trim()).filter(Boolean);
  const numeric = (line) => {
    const m = String(line || "").match(/^([0-9]+(?:\.[0-9]+)?)(\s*%)?$/);
    return m ? { value: m[1], percent: !!m[2] } : null;
  };
  for (const [key, label] of Object.entries(labels)) {
    for (let i = 0; i < lines.length; i++) {
      if (!label.test(lines[i])) continue;
      // 365Scores places home and away values on separate lines around the label.
      let before = null, after = null;
      for (let j = i - 1; j >= Math.max(0, i - 4); j--) {
        before = numeric(lines[j]);
        if (before) break;
      }
      for (let j = i + 1; j <= Math.min(lines.length - 1, i + 4); j++) {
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
  const raw = section(text, ["Expected lineups", "Lineups", "Line-up"], ["Match statistics", "Statistics", "Live text", "Match insights", "Stadium", "Referee"]);
  if (!raw) return [];
  const lines = raw.split(/\n+/).map((x) => x.trim()).filter(Boolean);
  const result = [];
  let current = null;
  for (const line of lines) {
    const clean = line.replace(/\s+/g, " ").trim();
    const n = normalize(clean);
    const isHome = n.includes(normalize(homeName));
    const isAway = n.includes(normalize(awayName));
    if (isHome || isAway) {
      current = { team: isHome ? homeName : awayName, formation: null, starters: [], substitutes: [] };
      result.push(current);
      continue;
    }
    if (!current) continue;
    const formation = clean.match(/\b(4-\d-\d(?:-\d)?|3-\d-\d(?:-\d)?|5-\d-\d(?:-\d)?)\b/);
    if (formation) current.formation = formation[1];
    if (/substitutes|bench|reserve/i.test(clean)) {
      current._subs = true;
      continue;
    }
    if (/expected lineups|lineups|starting xi|starting lineup|formation/i.test(clean)) continue;
    if (clean.length > 1 && clean.length < 90 && !/^\d{1,2}:\d{2}$/.test(clean)) {
      (current._subs ? current.substitutes : current.starters).push(clean);
    }
  }
  return result.slice(0, 2).map(({ _subs, ...team }) => team);
}

function extractEvents(text, homeName, awayName) {
  const raw = section(text, ["Live text", "Match events", "Events"], ["Match insights", "Last updated", "Statistics", "Lineups"]);
  if (!raw) return [];
  const events = [];
  for (const line of raw.split(/\n+/).map((x) => x.trim()).filter(Boolean)) {
    const minuteMatch = line.match(/^(\d{1,3})\s*(?:'|′|’)\s*(.*)$/);
    if (!minuteMatch) continue;
    const detail = minuteMatch[2].trim();
    if (!detail) continue;
    const lower = detail.toLowerCase();
    let type = "Other";
    if (/\b(goal|scored|scores|penalty goal|own goal)\b/.test(lower)) type = "Goal";
    else if (/\b(yellow card|red card|booked)\b/.test(lower)) type = "Card";
    else if (/\b(substitution|substituted|replaced)\b/.test(lower)) type = "subst";
    else if (/\b(var|video assistant)\b/.test(lower)) type = "Var";
    const ownGoal = /\b(own goal|og)\b/.test(lower);
    const penalty = /\b(penalty|pen\.)\b/.test(lower);
    const missedPenalty = penalty && /\b(missed|saved|miss)\b/.test(lower);
    let scorerText = detail;
    for (const teamName of [homeName, awayName]) {
      if (teamName) {
        const teamIndex = scorerText.toLowerCase().indexOf(teamName.toLowerCase());
        if (teamIndex >= 0) {
          scorerText = scorerText.slice(0, teamIndex) + " " + scorerText.slice(teamIndex + teamName.length);
        }
      }
    }
    scorerText = scorerText
      .replace(/^(?:goal!?|penalty goal|own goal|scored)\s*[:\-!]?\s*/i, "")
      .replace(/^[\s:—–-]+/, "")
      .replace(/\b(?:penalty|own goal|og|goal)\b/ig, " ")
      .trim();
    const playerMatch =
      scorerText.match(/^([A-Za-z][A-Za-z .'-]{1,50}?)(?:\s*[-–—,(]|$)/) ||
      detail.match(/^([A-Za-z][A-Za-z .'-]{1,50})\s+(?:scores|scored)\b/i);
    const normalizedLine = normalize(line);
    const teamName = normalizedLine.includes(normalize(homeName)) ? homeName :
      (normalizedLine.includes(normalize(awayName)) ? awayName : null);
    events.push({
      time: { elapsed: Number(minuteMatch[1]), extra: null },
      type,
      detail,
      player: { name: playerMatch ? playerMatch[1].trim() : null },
      team: { name: teamName },
      comments: ownGoal ? "هدف عكسي" : (missedPenalty ? "ضربة جزاء ضائعة" : (penalty ? "ضربة جزاء" : null)),
      own_goal: ownGoal,
      penalty,
      missed_penalty: missedPenalty,
    });
  }
  return events;
}

function parseMatch(text, url, id, match) {
  const normalizedText = text.replace(/\r/g, "").replace(/[ \t]+/g, " ").replace(/\n{2,}/g, "\n").trim();
  return {
    source: "365scores",
    source_url: url,
    source_match_id: id,
    raw_text: normalizedText.slice(0, 30000),
    status: extractStatus(normalizedText),
    score: extractScore(normalizedText),
    minute: extractMinute(normalizedText),
    stadium: firstLabel(normalizedText, "Venue") || firstLabel(normalizedText, "Stadium"),
    referee: firstLabel(normalizedText, "Referee"),
    statistics: extractStatistics(normalizedText),
    lineups: extractLineups(normalizedText, match.home_team_name, match.away_team_name),
    events: extractEvents(normalizedText, match.home_team_name, match.away_team_name),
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
            if (page.url() !== expectedMatchUrl) {
              await page.goto(expectedMatchUrl, { waitUntil: "domcontentloaded", timeout: 60000 });
              await sleep(1800);
            }
            const clicked = await clickMatchTab(page, name, expectedMatchUrl);
            if (!clicked) {
              console.log("Match-page tab not found (skipped):", name, "URL:", page.url());
              continue;
            }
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

        console.log("Read visible browser text:", text.length, "characters. URL:", link.url);
        checked++;
        if (!text.trim()) {
          console.log("Empty rendered page:", link.url);
          continue;
        }
        const data = parseMatch(text, link.url, link.id, match);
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
