#!/usr/bin/env node
/* Desktop shell quality gate. Set RN_AUDIT_BASE_URL and authenticated credentials. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

const root = path.resolve(__dirname, '../..');
const base = (process.env.RN_AUDIT_BASE_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const output = path.resolve(root, process.env.RN_DESKTOP_AUDIT_OUTPUT || 'tests-output/desktop/D1');
const email = process.env.RN_AUDIT_EMAIL;
const password = process.env.RN_AUDIT_PASSWORD;
const executablePath = process.env.BROWSER_EXECUTABLE || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
fs.mkdirSync(output, { recursive: true });

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath });
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
  const page = await context.newPage();
  const consoleErrors = [];
  const networkFlakes = [];
  page.on('pageerror', error => consoleErrors.push({url:page.url(),message:error.message}));
  const appOrigin = new URL(base).origin;
  page.on('console', message => {
    if (message.type() !== 'error') return;
    const source = message.location().url;
    if (/net::ERR_NO_BUFFER_SPACE/.test(message.text())) {
      networkFlakes.push({url:page.url(),message:message.text()});
      return;
    }
    if (source && new URL(source).origin === appOrigin && !/templates\.iqonic\.design|ERR_BLOCKED_BY_CLIENT/.test(message.text())) consoleErrors.push({url:page.url(),message:message.text()});
  });

  await page.goto(base + '/login', { waitUntil: 'networkidle' });
  if (email && password && await page.locator('#userMail').count()) {
    await page.locator('#userMail').fill(email);
    await page.locator('#password').fill(password);
    await Promise.all([
      page.waitForResponse(response => response.url().includes('/admin/login') && response.request().method() === 'POST'),
      page.locator('.rn-sign-in-button').click(),
    ]);
    await page.waitForURL(url => !url.pathname.endsWith('/login'), { waitUntil: 'networkidle' });
  }
  const initial = await page.goto(base + '/dashboard', { waitUntil: 'networkidle' });
  if (!initial || initial.status() >= 400) throw new Error('Dashboard did not load: ' + (initial && initial.status()));
  if (new URL(page.url()).pathname.endsWith('/login')) throw new Error('Audit fixture login failed; refusing to report unauthenticated results.');
  await page.waitForTimeout(500);
  const mainEntries = await page.locator('[data-desktop-shell] .rn-d-main-nav .rn-d-nav-item[href]').evaluateAll(nodes => nodes.map(node => ({route:node.dataset.desktopRoute,href:node.href})));
  const mainHrefs = [...new Set(mainEntries.map(node => node.href))];
  const routeByName = new Map(mainEntries.filter(node => node.route).map(node => [node.route,node.href]));
  const routeSet = new Set([base + '/dashboard', ...mainHrefs]);
  for (const url of mainHrefs) {
    await page.goto(url, {waitUntil:'networkidle'});
    const sectionEntries = await page.locator('[data-desktop-shell] .rn-d-section-nav a[href][data-desktop-route]').evaluateAll(nodes => nodes.map(node => ({route:node.dataset.desktopRoute,href:node.href})));
    sectionEntries.forEach(node => { routeSet.add(node.href); routeByName.set(node.route,node.href); });
  }
  const findings = [];
  const sizes = [[1440, 900], [1280, 800]];
  let hoverChecks = 0;

  for (const [width, height] of sizes) {
    await page.setViewportSize({ width, height });
    let keyboardChecked = false;
    for (const url of routeSet) {
      const routeFlakesBefore = networkFlakes.filter(flake => flake.url === url).length;
      await page.goto(url, { waitUntil: 'networkidle' });
      await page.waitForTimeout(500);
      if (networkFlakes.filter(flake => flake.url === url).length > routeFlakesBefore) {
        await page.reload({ waitUntil: 'networkidle' });
        await page.waitForTimeout(500);
      }
      const menuLinks = page.locator('[data-desktop-shell] .rn-d-main-nav .rn-d-nav-item');
      const menuCount = await menuLinks.count();
      if (url === routeSet.values().next().value) {
        for (let index = 0; index < menuCount; index++) {
          const before = await page.evaluate(() => [...document.querySelectorAll('.rn-d-nav-menu,[data-desktop-popup],.dropdown-menu,[role="menu"]')]
            .filter(el => { const rect=el.getBoundingClientRect(),style=getComputedStyle(el);return rect.width>0&&rect.height>0&&style.display!=='none'&&style.visibility!=='hidden'; })
            .map(el => el.id || el.className || el.tagName));
          await menuLinks.nth(index).hover();
          const after = await page.evaluate(() => [...document.querySelectorAll('.rn-d-nav-menu,[data-desktop-popup],.dropdown-menu,[role="menu"]')]
            .filter(el => { const rect=el.getBoundingClientRect(),style=getComputedStyle(el);return rect.width>0&&rect.height>0&&style.display!=='none'&&style.visibility!=='hidden'; })
            .map(el => el.id || el.className || el.tagName));
          const opened = after.filter(popup => !before.includes(popup));
          if (opened.length) findings.push({width,url,kind:'hover-popup',menu:index,popups:opened});
          hoverChecks++;
        }
      }
      const sectionNav = page.locator('[data-desktop-shell] .rn-d-section-nav');
      if (!keyboardChecked && await sectionNav.count()) {
        const lastMainItem = menuLinks.last();
        await lastMainItem.focus();
        await page.keyboard.press('Tab');
        const focusState = await page.evaluate(() => {
          const nav=document.querySelector('[data-desktop-shell] .rn-d-section-nav');
          const active=document.activeElement;
          const outline=active ? getComputedStyle(active).outlineStyle : 'none';
          return {insideSection:Boolean(nav&&active&&nav.contains(active)),outline};
        });
        if (!focusState.insideSection || focusState.outline === 'none') findings.push({width,url,kind:'keyboard-section-focus',focusState});
        keyboardChecked = true;
      }
      const result = await page.evaluate(() => {
        const visible = el => { if(!el)return false;const r=el.getBoundingClientRect(),s=getComputedStyle(el);return r.width>0&&r.height>0&&s.display!=='none'&&s.visibility!=='hidden'; };
        const shell=document.querySelector('[data-desktop-shell]');
        const side=document.querySelector('.rn-sidebar');
        const oldTop=document.querySelector('.rn-topbar');
        const gold=(el)=>{const c=getComputedStyle(el).backgroundColor;return c==='rgb(242, 179, 61)';};
        const money=[...document.querySelectorAll('.rn-d-money')].filter(visible).filter(el=>{const r=el.getBoundingClientRect();return r.width<el.scrollWidth;});
        const bannedTerms=[...document.querySelectorAll('body *')].filter(el=>el.children.length===0&&visible(el)&&/(?:^|[^\p{L}\p{M}])(?:মহাজন|পণ্য|মাল|বেচা|ক্রয়)(?=$|[^\p{L}\p{M}])/u.test(el.textContent.trim()))
          .slice(0,20).map(el=>({text:el.textContent.trim().slice(0,100),tag:el.tagName.toLowerCase()}));
        const mainNav=shell?.querySelector('.rn-d-main-nav');
        const sectionNav=shell?.querySelector('.rn-d-section-nav');
        const legacyBreadcrumbs=[...document.querySelectorAll('.breadcrumb,[class*="breadcrumb"]')].filter(visible).map(el=>el.className||el.tagName.toLowerCase());
        const mainActive=mainNav?.querySelector('[aria-current="page"]');
        const sectionActive=sectionNav?.querySelectorAll('a[aria-current="page"]')||[];
        const sectionGroup=sectionNav?.dataset.sectionGroup||null;
        const activeGroup=mainActive?.closest('[data-nav-group]')?.dataset.navGroup||null;
        return {shell:visible(shell),topRows:visible(shell?.querySelector('.rn-d-topbar'))&&visible(shell?.querySelector('.rn-d-main-nav')),
          sidebar:visible(side),legacyTopbar:visible(oldTop),overflow:document.documentElement.scrollWidth>innerWidth,
          bannedTerms,
          legacyBreadcrumbs,
          moneyWrap:money.slice(0,3).map(el=>el.innerText),
          activeNavigation:{sectionGroup,activeGroup,activeTabs:sectionActive.length},
          navCount:shell?.querySelectorAll('.rn-d-main-nav a').length||0,
          sectionHeight:shell?.querySelector('.rn-d-section-nav')?.getBoundingClientRect().height||0};
      });
      if (!result.shell || !result.topRows || result.sidebar || result.legacyTopbar) findings.push({width,url,kind:'shell',result});
      if (result.overflow) findings.push({width,url,kind:'horizontal-overflow'});
      if (result.bannedTerms.length) findings.push({width,url,kind:'banned-bengali-terms',details:result.bannedTerms});
      if (result.legacyBreadcrumbs.length) findings.push({width,url,kind:'legacy-breadcrumb',details:result.legacyBreadcrumbs});
      if (result.moneyWrap.length) findings.push({width,url,kind:'money-wrap',details:result.moneyWrap});
      if (result.activeNavigation.sectionGroup && result.activeNavigation.activeGroup !== result.activeNavigation.sectionGroup) findings.push({width,url,kind:'active-main-section',details:result.activeNavigation});
      if (result.activeNavigation.sectionGroup && result.activeNavigation.activeTabs !== 1) findings.push({width,url,kind:'active-section-tab',details:result.activeNavigation});
      if (!result.navCount) findings.push({width,url,kind:'missing-navigation'});
      if (result.sectionHeight && Math.round(result.sectionHeight) !== 44) findings.push({width,url,kind:'section-tab-height',actual:result.sectionHeight,expected:44});
      if (width === 1440 && url.endsWith('/dashboard')) await page.screenshot({path:path.join(output, 'dashboard-1440.png'),fullPage:true});
    }
  }
  await page.setViewportSize({width:1440,height:900});
  const screenRoutes = [
    ['sales-list-1440.png', routeByName.get('saleList')],
    ['products-1440.png', routeByName.get('productlist')],
    ['settings-1440.png', routeByName.get('addBusinessSetupPage')],
  ];
  for (const [filename,url] of screenRoutes) {
    if (!url) { findings.push({kind:'missing-screenshot-route',filename}); continue; }
    await page.goto(url,{waitUntil:'networkidle'});
    await page.waitForTimeout(500);
    await page.screenshot({path:path.join(output,filename),fullPage:true});
  }
  await page.goto(base+'/dashboard',{waitUntil:'networkidle'});
  await page.waitForTimeout(500);
  await page.locator('[data-desktop-shell] .rn-d-main-nav .rn-d-nav-item').nth(1).hover();
  await page.waitForTimeout(120);
  const hoverPopup = await page.locator('.rn-d-nav-menu:visible,[data-desktop-popup]:visible,.dropdown-menu:visible,[role="menu"]:visible').count();
  if (hoverPopup) findings.push({kind:'hover-popup-screenshot',count:hoverPopup});
  await page.screenshot({path:path.join(output,'navigation-hover-1440.png'),fullPage:false});

  const report={routes:[...routeSet],viewports:sizes,hoverChecks,findings,consoleErrors,networkFlakes};
  fs.writeFileSync(path.join(output,'audit.json'),JSON.stringify(report,null,2));
  await browser.close();
  console.log(JSON.stringify(report,null,2));
  if(findings.length||consoleErrors.length)process.exitCode=1;
})().catch(error=>{console.error(error);process.exit(1);});
