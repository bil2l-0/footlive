const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

(async () => {
  const puppeteer = (await import("puppeteer")).default;
  const browser = await puppeteer.launch({headless:true,args:["--no-sandbox","--disable-setuid-sandbox","--disable-dev-shm-usage"]});
  try {
    const page = await browser.newPage();
    await page.setUserAgent("Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36");
    await page.setViewport({width:1440,height:1000});
    await page.goto("https://www.365scores.com/match-fixtures",{waitUntil:"domcontentloaded",timeout:60000});
    await sleep(2500);
    const home = await page.evaluate(() => ({title:document.title,text:(document.body?.innerText||"").slice(0,1200),challenge:/verify you are not a bot|performing security verification/i.test(document.body?.innerText||"")}));
    console.log("HOMEPAGE:",JSON.stringify(home));
    if(home.challenge) throw new Error("365Scores challenge shown in browser");
    const matches = await page.evaluate(() => Array.from(document.querySelectorAll('a[href*="/football/match/"]')).map(a=>({url:a.href,text:(a.innerText||a.textContent||"").trim(),id:(a.href.match(/#id=(\\d+)/)||[])[1]||null})).filter(x=>x.url).filter((x,i,a)=>a.findIndex(y=>y.url===x.url)===i));
    console.log("MATCH LINKS:",JSON.stringify(matches.slice(0,12)));
    if(!matches.length) throw new Error("No visible match links found");
    const selected = matches.find(x=>x.text && x.text.length>5) || matches[0];
    console.log("OPEN MATCH:",selected.url);
    await page.goto(selected.url,{waitUntil:"domcontentloaded",timeout:60000});
    await sleep(3000);
    const initial = await page.evaluate(()=>document.body?.innerText||"");
    console.log("MATCH INITIAL TEXT:",initial.slice(0,10000));
    for(const label of ["Lineups","Stats","Commentary"]) {
      try {
        await page.getByText(label,{exact:true}).first().click({timeout:2500});
        await sleep(1200);
        const visible = await page.evaluate(()=>document.body?.innerText||"");
        console.log("SECTION "+label+" CLICKED; TEXT LENGTH:",visible.length);
        console.log("SECTION "+label+" TEXT:",visible.slice(0,8000));
      } catch(e) {
        console.log("SECTION "+label+" NOT CLICKABLE:",e.message);
      }
    }
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
