// Run against your local classroom instance. Each run creates unique synthetic records.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const axe = require('axe-core');
const { randomBytes } = require('node:crypto');
const url = process.env.TEST_URL || 'http://127.0.0.1:3000/';
const executablePath = process.env.CHROME || undefined;
const username = 'student_' + randomBytes(6).toString('hex');
const password = randomBytes(18).toString('hex');

async function exercise(browser) {
    const session = await browser.newContext({viewport:{width:1360,height:880}});
    const p = await session.newPage();
    const errors = [];
    p.setDefaultTimeout(7000);
    p.on('pageerror',error=>errors.push(error.message));
    p.on('console',msg=> { if (msg.type() === 'error') errors.push(msg.text()); });
    p.on('response',r=>{ if(r.status()>=400) errors.push(r.status()+' '+r.url()); });
    p.on('request',r=> { if(!r.url().startsWith(url) && !r.url().startsWith('blob:')) errors.push('Unexpected outbound request'); });
    const l = selector => p.locator(selector);
    const click = selector => l(selector).first().click();
    const text = selector => l(selector).first().innerText();
    const ready = selector => l(selector).first().waitFor({state:'visible'});
    const switchTo = async key => {
        await click('.demo-switch');
        await click('#roles [value='+key+']');
        await ready('main h1');
    };
    const nav = async key => { await click('nav a[href="/?page='+key+'"]'); };
    const submit = async selector => {await Promise.all([p.waitForEvent('load'),click(selector)]);};
    const med = async (selector,name) => {
        const opt = l(selector+' option').filter({hasText:name}).first();
        await l(selector).selectOption(await opt.getAttribute('value'));
    };
    const audit = async screen => {
        await p.evaluate(axe.source);
        const violations=await p.evaluate(async()=>{
            const result=await axe.run({runOnly:{
                type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']
            }});
            return result.violations.map(v => v.id + ' at ' + v.nodes[0].target);
        });
        assert.deepEqual(violations,[],'Accessibility on '+screen+': '+violations.join(', '));
    };
    const check = async w => {
        await p.setViewportSize({width:w,height:820});
        const width=await p.evaluate(()=>document.documentElement.scrollWidth);
        assert(width<=w,'Overflow on '+p.url()+' at '+w+' ('+width+')');
        const crowded=await p.evaluate(()=>Array.from(document.querySelectorAll('.toolbar,.page-title,.card-status'))
            .some(el => el.scrollWidth>el.clientWidth+1));
        assert(!crowded, 'Crowded controls on '+p.url()+' at '+w);
    };
    const home=await p.goto(url);
    assert.equal(home.status(),200);
    assert.match(home.headers()['content-security-policy'],/frame-ancestors 'none'/);
    assert.match(home.headers()['cache-control'],/no-store/);
    assert.equal(await l('.card:visible').count(),6);
    await audit('dashboard');
    for (const w of [320,375,390,440,640,768,970,1100,1360]) await check(w);
    await click('[data-filter=attention]');
    assert.equal(await l('.card:visible').count(),2);
    await click('[data-filter=past]');
    assert.equal(await l('.card:visible').count(),1);
    await click('[data-filter=current]');
    await l('[data-search]').fill('NV-2841');
    assert.equal(await l('.card:visible').count(),1);
    await l('[data-search]').fill('');
    await click('[data-mode=list]');
    await ready('.cards.list');
    await click('[data-mode=grid]');
    console.log('ok dashboard, responsive widths, search, filters and list toggle');
    const packetLink=await l('.card .symbol').first().getAttribute('href');
    const csrf=await l('input[name=csrf]').first().inputValue();
    // Send expected error requests in a separate tab in the same browser session.
    // Chrome handles Secure cookies on loopback consistently for pages and fetch().
    const guards = await session.newPage();
    await guards.goto(url);
    assert.equal(await guards.locator('input[name=csrf]').first().inputValue(),csrf);
    const status = (method,form) => guards.evaluate(async ({method,form}) => {
        const response=await fetch('/',{method,body:form?new URLSearchParams(form):undefined});
        return response.status;
    },{method,form});
    assert.equal(await status('HEAD'),200);
    assert.equal(await status('PUT'),405);
    assert.equal(await status('POST',{csrf:'invalid',action:'read_all'}),403);
    assert.equal(await status('POST',{csrf,action:'publish',id:'1'}),403);
    await guards.close();
    const foreign=await browser.newPage();
    await foreign.goto(url);
    assert.equal((await foreign.goto(new URL(packetLink,url).href)).status(),404);
    await foreign.close();
    console.log('ok CSRF, role guards, record isolation');
    await click('.hero .dark');
    await ready('#compare');
    await audit('recall details');
    await check(360);
    await l('#compare input').fill('NV-2842');
    await click('#compare .primary');
    assert.match(await text('#compare output'),/Different batch/);
    await click('[data-compare-scan]');
    await click('#try-scan');
    await l('#scan').waitFor({state:'hidden',timeout:30000});
    assert.equal(await l('#compare input').inputValue(),'NV-2841');
    await click('#compare .primary');
    assert.match(await text('#compare output'),/matches this notice/);
    await submit('.page-title button');
    assert.equal(await l('nav .count').count(),0);
    await click('[data-open=finder]');
    await click('#finder [aria-label="Triangle with a dot"]');
    assert.match(await text('main'), /NV-2841/);
    await click('.brand');
    await click('.page-title [data-scan]');
    const photo=await p.evaluate(()=>{
        const canvas=document.createElement('canvas');
        canvas.width=1000;
        canvas.height=300;
        const ctx=canvas.getContext('2d');
        ctx.fillStyle='white';
        ctx.fillRect(0,0,1000,300);
        ctx.fillStyle='black';
        ctx.font='54px monospace';
        ctx.fillText('Batch: NV-2841',60,100);
        ctx.fillText('Batch: NV-3012',60,200);
        return canvas.toDataURL().split(',')[1];
    });
    await l('#photo').setInputFiles({name:'two-batches.png',mimeType:'image/png',buffer:Buffer.from(photo,'base64')});
    await l('#scan-status').filter({hasText:'Several labels'}).waitFor({timeout:30000});
    assert(!await l('#add').isVisible());
    await click('#try-scan');
    await l('#add[open]').waitFor({state:'visible',timeout:30000});
    assert.match(await text('#add select[name=product] option:checked'),/Novacil/);
    assert.equal(await l('#add [name=batch]').inputValue(),'NV-2841');
    assert(!await l('#packet-form').evaluate(form => form.checkValidity()));
    await l('#add [name=verified]').check();
    await submit('#packet-form button');
    assert.match(await text('main'),/Recall match/);
    await l('[name=state]').selectOption('Finished');
    await submit('main .stack button');
    assert.match(await text('main'),/Recall match/);
    console.log('ok single and multi-batch OCR, human review, comparisons, read state and registration against an existing notice');
    await click('.brand');
    await click('.actions [data-add]');
    await audit('add medicine');
    await l('#add [name=product]').selectOption('new');
    await l('#add [name=name]').fill('Trial <b>X</b> 10 mg');
    await l('#add [name=maker]').fill('Demo Works');
    await l('#add [name=unknown]').check();
    await submit('#packet-form button');
    assert.match(await text('main h1'),/<b>X<\/b>/);
    assert.match(await text('main'),/Batch missing/);
    const incomplete=p.url();
    await switchTo('editor');
    await audit('notice editor');
    await med('main [name=product]','Trial');
    await l('main [name=batch]').fill('AB-0007');
    await l('main [name=reason]').fill('A fictional classroom issue.\nTraining example.');
    await submit('main form .primary');
    assert.match(await text('main'),/Draft submitted/);
    await switchTo('reviewer');
    await audit('recall review');
    await check(320);
    await l('main [name=confirm]').first().check();
    await submit('main form .primary');
    assert.match(await text('main'),/Notice updated/);
    await switchTo('customer');
    await p.goto(incomplete);
    assert.match(await text('main'),/Possible match/);
    await l('main [name=batch]').fill('AB-0007');
    await submit('main form .primary');
    assert.match(await text('main'),/Recall match/);
    await switchTo('reviewer');
    await l('main [name=confirm]').first().check();
    await submit('main form button');
    await switchTo('customer');
    await nav('alerts');
    await audit('inbox');
    assert.match(await text('main'),/Withdrawn/);
    await check(375);
    console.log('ok embedded text escaping, unknown batch, editor, reviewer, reconciling and withdrawal');
    await switchTo('cedar');
    await audit('pharmacy');
    await med('main [name=product]','Novacil');
    await l('main [name=batch]').fill('NV-2841');
    await submit('main form button');
    assert.match(await text('.flash'),/Sale blocked/);
    await med('main [name=product]','Novacil');
    await l('main [name=batch]').fill('ZZ01');
    await submit('main form button');
    const code=await l('[data-copy]').first().getAttribute('data-copy');
    assert(!p.url().includes(code));
    await check(360);
    await switchTo('river');
    assert.equal(await l('[data-copy]').count(),0);
    await switchTo('customer');
    await nav('purchases');
    await audit('purchases');
    await click('[data-open=receipt]');
    await l('#receipt [name=code]').fill(code);
    await submit('#receipt button.primary');
    await l('[name=consent]').check();
    await submit('main button.primary');
    assert.match(await text('main'),/ZZ01/);
    assert(!p.url().includes(code));
    await nav('purchases');
    await click('[data-open=receipt]');
    await l('#receipt [name=code]').fill(code);
    await submit('#receipt button.primary');
    assert.match(await text('.flash'),/already been claimed/);
    await check(320);
    console.log('ok blocked sale, store separation, receipt linking, prevention of repeat claims');
    await p.goto(url+'?page=account');
    await audit('account');
    await l('[name=WhatsApp]').check();
    await submit('.panel:nth-child(2) .btn');
    assert(await l('[name=WhatsApp]').isChecked());
    await l('#pharmacies [name=consent]').first().check();
    await submit('#pharmacies button');
    const customerCode=await l('#pharmacies [data-copy]').getAttribute('data-copy');
    assert.match(customerCode,/^DM-[A-F0-9]{8}$/);
    assert(!p.url().includes(customerCode));
    await switchTo('river');
    const checkout=async batch=>{
        await med('main [name=product]','Novacil');
        await l('main [name=batch]').fill(batch);
        await l('main [name=customer_code]').fill(customerCode);
        await submit('main form button');
    };
    await checkout('AUTO-033');
    assert.match(await text('.flash'),/No active connection/);
    await switchTo('cedar');
    await checkout('AUTO-033');
    assert.match(await text('main .checkout-mark'),/AUTO-033/);
    const mark=await text('.checkout-mark h3');
    await check(320);
    await switchTo('customer');
    await click('.callout.info');
    assert.match(await text('main'),/Purchase confirmation/);
    assert.equal(await text('.centered h3'),mark);
    assert.equal(await l('details.channel').count(),3);
    await click('details.channel summary');
    assert((await text('details.channel p')).includes(mark));
    await p.goto(url+'?page=account');
    await submit('#pharmacies .link');
    assert.equal(await l('#pharmacies [data-copy]').count(),0);
    await switchTo('cedar');
    await checkout('AUTO-034');
    assert.match(await text('.flash'),/No active connection/);
    await switchTo('customer');
    await nav('purchases');
    assert.match(await text('main'),/AUTO-033/);
    assert.doesNotMatch(await text('main'),/AUTO-034/);
    console.log('ok consent, shop-specific auto-link, mark at checkout, purchase previews and disconnection');
    await p.goto(url+'?page=account');
    await l('main [name=username]').fill(username);
    await l('main [name=password]').fill(password);
    await submit('main .primary');
    await click('.profile');
    await submit('.menu form button');
    await p.goto(url+'?page=account');
    await click('main [data-open=login]');
    await l('#login [name=username]').fill(username);
    await l('#login [name=password]').fill(password);
    await submit('#login .primary');
    assert.match(await text('main'),/Welcome back/);
    await nav('purchases');
    assert.match(await text('main'),/ZZ01/);
    console.log('ok preferences, account saving, sign-in and persistence');
    // Simulate a customer looking at an open dashboard while a different session
    // for the same practice account publishes a delayed recall.
    const viewer=await browser.newPage();
    viewer.setDefaultTimeout(7000);
    await viewer.goto(url+'?page=account');
    await viewer.click('main [data-open=login]');
    await viewer.fill('#login [name=username]',username);
    await viewer.fill('#login [name=password]',password);
    await viewer.click('#login .primary');
    await viewer.waitForSelector('.hero');
    const unread=Number(await viewer.innerText('nav .count'));
    const isolated=await p.evaluate(async() => {
        const response=await fetch('/updates.php',{headers:{'X-Dosemark-View':'invalid'}});
        return response.json();
    });
    assert.deepEqual(isolated,{changedSession:true});
    await switchTo('editor');
    await med('main [name=product]','Velora 10 mg');
    await l('main [name=batch]').fill('VL-9253');
    await l('main [name=reason]').fill('A delayed lab report in the classroom exercise.');
    await submit('main form .primary');
    await switchTo('reviewer');
    await l('main [name=confirm]').first().check();
    await submit('main form .primary');
    await switchTo('customer');
    await viewer.evaluate(()=>window.dispatchEvent(new Event('online')));
    await viewer.waitForSelector('#updates a');
    assert.match(await viewer.innerText('#updates'),/New recall information/);
    assert.equal(Number(await viewer.innerText('nav .count')),unread+1);
    await viewer.click('#updates a');
    assert.match(await viewer.innerText('.event:first-child'),/VL-9253/);
    await viewer.close();
    console.log('ok another signed-in customer session receives the new alert without a manual refresh');
    const card=l('.card').filter({hasText:'Velora 10 mg'});
    assert.match(await card.innerText(),/past packet/);
    assert.match(await card.locator('.matched-mark').getAttribute('title'),/VL-9253.*Finished/);
    assert.match(await card.locator('.symbol:not(.matched-mark)').getAttribute('title'),/VL-9308.*Current/);
    await click('.hero .dark');
    assert.match(await text('main'),/This is a past purchase/);
    await click('.brand');
    await card.locator('.symbol:not(.matched-mark)').click();
    assert.match(await text('main'),/Monitoring/);
    assert.equal(await l('main .callout.danger').count(),0);
    // Verify PWA manifest, service worker, offline fallback, icons, and router 404 handling.
    const pwa = await p.evaluate(async () => {
        const paths = [
            '/manifest.webmanifest',
            '/sw.js',
            '/offline.html',
            '/assets/icons/icon-192.png',
            '/assets/icons/icon-512.png',
            '/assets/icons/icon-maskable-512.png',
            '/assets/icons/apple-touch-icon.png',
        ];
        const statuses = {};
        for (const path of paths) {
            const r = await fetch(path);
            statuses[path] = { status: r.status, type: r.headers.get('content-type') || '' };
        }
        const manifest = await (await fetch('/manifest.webmanifest')).json();
        let swActive = false;
        if (navigator.serviceWorker) {
            const reg = await Promise.race([
                navigator.serviceWorker.ready,
                new Promise(resolve => setTimeout(() => resolve(null), 2000)),
            ]) || await navigator.serviceWorker.getRegistration();
            swActive = Boolean(reg && (reg.active || reg.waiting || reg.installing));
        }
        return { statuses, manifestName: manifest.short_name, swActive };
    });
    assert.equal(pwa.statuses['/manifest.webmanifest'].status, 200);
    assert.match(pwa.statuses['/manifest.webmanifest'].type, /manifest\+json/);
    assert.equal(pwa.statuses['/sw.js'].status, 200);
    assert.match(pwa.statuses['/sw.js'].type, /javascript/);
    assert.equal(pwa.statuses['/offline.html'].status, 200);
    assert.equal(pwa.statuses['/assets/icons/icon-192.png'].status, 200);
    assert.equal(pwa.statuses['/assets/icons/icon-512.png'].status, 200);
    assert.equal(pwa.statuses['/assets/icons/icon-maskable-512.png'].status, 200);
    assert.equal(pwa.statuses['/assets/icons/apple-touch-icon.png'].status, 200);
    assert.equal(pwa.manifestName, 'Dosemark');
    assert.equal(pwa.swActive, true);
    const missingRoute = await browser.newPage();
    const missingResp = await missingRoute.goto(new URL('/does-not-exist', url).href);
    assert.equal(missingResp.status(), 404);
    assert.equal(missingResp.headers()['set-cookie'], undefined);
    const anonUpdates = await missingRoute.evaluate(async () => (await fetch('/updates.php')).json());
    assert.deepEqual(anonUpdates, { changedSession: true });
    await missingRoute.goto(url);
    await missingRoute.click('.profile');
    assert.match(await missingRoute.locator('.menu-title').innerText(), /Guest/);
    await missingRoute.close();
    // Verify Easy Reading (larger text) toggle persists, passes axe-core, and has zero overflow at 320px.
    await p.goto(url);
    await click('footer [data-text-toggle]');
    assert.equal(await p.evaluate(() => document.documentElement.dataset.textSize), 'large');
    await p.reload();
    assert.equal(await p.evaluate(() => document.documentElement.dataset.textSize), 'large');
    await audit('dashboard large text');
    await check(320);
    await click('footer [data-text-toggle]');
    assert.equal(await p.evaluate(() => document.documentElement.dataset.textSize), undefined);
    // Verify clipboard button keeps its SVG icon intact after click.
    await p.goto(url + '?page=account');
    assert.equal(await l('#display [data-text-toggle]').count(), 1);
    await l('#pharmacies [name=consent]').first().check();
    await submit('#pharmacies button');
    await l('#pharmacies [data-copy]').first().click();
    assert.equal(await l('#pharmacies [data-copy] svg.icon').count(), 1);
    assert.deepEqual(errors,[]);
    console.log('ok PWA assets, router 404, Guest label, Easy Reading mode, and automated accessibility checks');
    console.log('ok delayed recall for a finished packet, separate current batch, no external page requests');
}

(async()=>{
    const browser=await chromium.launch({executablePath,headless:true});
    try { await exercise(browser); } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
