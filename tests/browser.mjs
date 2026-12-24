// What only a browser can say: titles built by clicking, the window of the column, Tab from a picture to the next.
// Called by test.mjs, on the same throwaway WordPress. It needs Chrome: its path is in CHROME, or the usual one of
// macOS. Without it, these checks are skipped.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { check, php, url, wp } from './lib.mjs';

const CHROME = process.env.CHROME ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const PAGE = '/wp-admin/admin.php?page=openplug-seo';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const KEYS = { Tab: [9], Enter: [13, '\r'], Backspace: [8], Escape: [27], ArrowLeft: [37], ' ': [32, ' '] };

async function open(cookies) {
  const folder = mkdtempSync(join(tmpdir(), 'openplug-'));
  const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${folder}`, '--no-first-run', '--window-size=1280,1400', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
  const port = await new Promise((done, stop) => {
    let said = '';
    chrome.stderr.on('data', (data) => { said += data; const m = said.match(/DevTools listening on ws:\/\/[^:]+:(\d+)/); if (m) done(m[1]); });
    setTimeout(() => stop(new Error('Chrome does not start')), 20000).unref();
  });
  let target;
  for (let i = 0; i < 40 && !target; i++) { target = (await (await fetch(`http://127.0.0.1:${port}/json`, {})).json()).find((t) => t.type === 'page'); if (!target) await sleep(100); }
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((done) => { ws.onopen = done; });
  let n = 0;
  const wait = {};
  const errors = [];
  const send = (method, params = {}) => new Promise((done) => { wait[++n] = done; ws.send(JSON.stringify({ id: n, method, params })); });
  ws.onmessage = ({ data }) => {
    const m = JSON.parse(data);
    if (m.id) wait[m.id]?.(m.result ?? m);
    else if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text);
    else if (m.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true });
  };
  const run = async (expression) => { const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true }); return r.exceptionDetails ? `ERROR ${r.exceptionDetails.exception?.description}` : r.result?.value; };
  const until = async (expression) => { for (let i = 0; i < 60; i++) { if (await run(expression) === true) return true; await sleep(150); } return false; };
  const go = async (path, ready) => { await send('Page.navigate', { url: url + path }); await sleep(300); const ok = await until(`document.readyState==='complete'&&!!document.querySelector(${JSON.stringify(ready)})`); await sleep(200); return ok; };
  const type = (text) => send('Input.insertText', { text });
  const press = async (key) => { const [code, text] = KEYS[key]; const event = { key, code: key === ' ' ? 'Space' : key, windowsVirtualKeyCode: code }; await send('Input.dispatchKeyEvent', { type: text ? 'keyDown' : 'rawKeyDown', ...event, ...(text ? { text } : {}) }); await send('Input.dispatchKeyEvent', { type: 'keyUp', ...event }); await sleep(60); };
  for (const domain of ['Page', 'Runtime', 'Network']) await send(`${domain}.enable`);
  for (const [name, value] of Object.entries(cookies)) await send('Network.setCookie', { name, value, url });
  const close = async () => { ws.close(); chrome.kill(); await sleep(500); rmSync(folder, { recursive: true, force: true, maxRetries: 5 }); };
  return { send, run, until, go, type, press, errors, close };
}

export async function browser(admin) {
  if (!existsSync(CHROME)) return console.log('  Chrome is not here: the checks in the browser are skipped');
  const [id] = php(`delete_option('openplug_seo');delete_option('openplug_seo_copy');update_option('blogdescription','A tagline much wider than the screen of any phone');wp_insert_term('Reds','category');
    $i=wp_insert_post(array('post_title'=>'Newest post','post_content'=>'<p>First words.</p><img src="/a-red-glass.jpg"><img src="/b.jpg"><img src="/c.jpg">','post_status'=>'publish','post_date'=>current_time('mysql')));OpenPlug\\Seo\\start_check();OpenPlug\\Seo\\check_pages(30);return array($i);`);
  const b = await open(admin.cookies);
  const setting = (name) => `document.querySelector('[name="openplug_seo[${name}]"]').value`;
  // The row of pieces of a setting, and what is shown under a pair.
  const row = (name) => `document.querySelector('[name="openplug_seo[${name}]"]').closest('td').querySelector('.openplug-seo-pieces')`;
  const pieces = (name) => b.run(`[...${row(name)}.children].map((e)=>e.matches('input')?e.value:'['+e.firstChild.textContent+']').join('')`);
  const shown = (name, part) => b.run(`document.querySelector('[name="openplug_seo[${name}]"]').closest('tr').parentElement.querySelector('[name="openplug_seo[${name.replace('title', 'description')}]"]').closest('td').querySelector('[data-part="${part}"]').textContent`);
  const add = (name, label) => b.run(`[...${row(name)}.parentElement.querySelectorAll('.openplug-seo-insert button')].find((e)=>e.firstChild.textContent==='${label}').click()`);
  try {
    // The home page: what is missing is said, and the button leads to its field.
    php(`update_option('blogdescription','');return 1;`);
    await b.go(`${PAGE}&tab=settings#openplug-home-description`, '.openplug-seo-pieces');
    check('home: says why there is no description', (await b.run(`document.querySelector('.openplug-seo-missing').textContent`)).includes('has no tagline') && await b.run(`document.querySelector('.openplug-seo-missing').hidden`) === false && await shown('home_title', 'description') === '');
    check('home: the address of the field leads there', await b.until(`document.activeElement.closest('.openplug-seo-pieces')===${row('home_description')}&&(({top,bottom})=>top>=0&&bottom<=innerHeight)(document.activeElement.getBoundingClientRect())`), await b.run('document.activeElement.outerHTML.slice(0,200)'));
    await b.type('Wines from Verona');
    check('home: and goes away while writing', await b.run(`document.querySelector('.openplug-seo-missing').hidden`) === true && await shown('home_title', 'description') === 'Wines from Verona', await shown('home_title', 'description'));
    await b.run(`document.querySelector('.openplug-save [type="reset"]').click()`);
    php(`update_option('blogdescription','A tagline much wider than the screen of any phone');return 1;`);

    // Something nobody knows writes the same things.
    const twice = `document.querySelector('#openplug-seo-twice')`;
    await b.go(PAGE, '#openplug-seo-twice');
    await sleep(1500);
    check('twice: silent when all is well', await b.run(`${twice}.hidden`) === true);
    wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-twice.php','<?php add_action("wp_head",function(){echo "<meta name=\\"description\\" content=\\"Mine\\">";});');`);
    await sleep(2100);
    await b.go(PAGE, '#openplug-seo-twice');
    check('twice: says that something else writes the same', await b.until(`${twice}.hidden===false&&!!${twice}.querySelector('a[href$="plugins.php"]')`));
    php(`wp_delete_file(WPMU_PLUGIN_DIR.'/openplug-twice.php');return 1;`);
    await sleep(2100);

    // Titles.
    await b.go(`${PAGE}&tab=settings`, '.openplug-seo-pieces');
    check('titles: pieces instead of codes', await pieces('title_type_post') === '[Title] [-] [Site name]' && await b.run(setting('title_type_post')) === '', await pieces('title_type_post'));
    const site = php(`return get_option('blogname');`);
    check('titles: with a real page beside', await shown('title_type_post', 'title') === `Newest post - ${site}` && await shown('title_type_post', 'description') === 'First words.', await shown('title_type_post', 'title'));
    check('titles: a page without a text does not ask to change the pattern', await b.run(`[...document.querySelectorAll('.openplug-seo-missing')].filter((e)=>!e.hidden).every((e)=>e.textContent.includes('Write one only for it'))`) === true);
    check('titles: nothing to save yet', await b.run(`document.querySelector('.openplug-save').matches('.is-needed')`) === false);
    await b.run(`${row('title_type_post')}.querySelector('input:last-of-type').focus()`);
    await b.type(', Verona');
    await add('title_type_post', 'This year');
    check('titles: words and pieces', await b.run(setting('title_type_post')) === '{title} {sep} {site}, Verona {year}' && (await shown('title_type_post', 'title')).startsWith(`Newest post - ${site}, Verona 20`), [await b.run(setting('title_type_post')), await shown('title_type_post', 'title')].join(' | '));
    check('titles: now there is something to save', await b.run(`document.querySelector('.openplug-save').matches('.is-needed')`) === true);
    await b.press('Backspace');
    if (/\{year\}/.test(await b.run(setting('title_type_post')))) await b.press('Backspace'); // The space first, if there is one.
    check('titles: Backspace takes a piece away', await b.run(setting('title_type_post')) === '{title} {sep} {site}, Verona' && await b.run(`document.activeElement.closest('.openplug-seo-pieces')===${row('title_type_post')}`) === true, await b.run(setting('title_type_post')));
    await b.run(`${row('title_type_post')}.querySelector('[aria-label="Remove Site name"]').click()`);
    check('titles: the cross too', await b.run(setting('title_type_post')) === '{title} {sep} , Verona' || await b.run(setting('title_type_post')) === '{title} {sep}, Verona', await b.run(setting('title_type_post')));
    await b.run(`[...${row('title_type_post')}.closest('td').querySelectorAll('button')].find((e)=>e.textContent==='Put back the usual one'&&!e.hidden).click()`);
    check('titles: back to the usual one', await b.run(setting('title_type_post')) === '' && await b.run(`document.querySelector('.openplug-save').matches('.is-needed')`) === false, await pieces('title_type_post'));
    await b.run(`(()=>{const s=document.querySelector('[name="openplug_seo[separator]"]');s.value='|';s.dispatchEvent(new Event('change',{bubbles:true}));})()`);
    check('titles: the separator everywhere at once', await pieces('title_type_page') === '[Title] [|] [Site name]' && await shown('title_type_post', 'title') === `Newest post | ${site}`);
    await b.run(`${row('title_type_page')}.querySelector('input:last-of-type').focus()`);
    await b.type(' {tagline}');
    check('titles: codes can still be written', await pieces('title_type_page') === '[Title] [|] [Site name] [Tagline]', await pieces('title_type_page'));
    await b.run(`document.querySelector('.openplug-save [type="reset"]').click()`);
    await sleep(200);
    check('titles: Discard', await pieces('title_type_page') === '[Title] [-] [Site name]' && await b.run(setting('title_type_page')) === '', await pieces('title_type_page'));
    await add('home_title', 'This year');
    await b.press('Enter');
    await b.until(`!!document.querySelector('.notice-success, .updated')`);
    check('titles: Enter saves', php(`return get_option('openplug_seo')['home_title'];`) === '{site} {sep} {tagline} {year}', php(`return get_option('openplug_seo')['home_title'];`));
    await b.send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 1, mobile: true });
    await b.go(`${PAGE}&setup=home`, '.openplug-seo-pieces');
    check('titles: in the first steps, on a phone', await b.run(`document.documentElement.scrollWidth<=391&&document.querySelectorAll('.openplug-seo-pieces').length===2&&[...document.querySelectorAll('.openplug-seo-code')].every((e)=>getComputedStyle(e).display==='none')&&!!document.querySelector('.openplug-seo-result')`) === true, await b.run('document.documentElement.scrollWidth'));
    await b.go(`${PAGE}&tab=settings`, '.openplug-seo-pieces');
    check('settings: no wider than a phone', await b.run('document.documentElement.scrollWidth') <= 391, await b.run('document.documentElement.scrollWidth'));
    check('tabs: the open one is in sight on a phone', await b.run(`(()=>{const t=document.querySelector('.openplug .nav-tab-active'),a=t.getBoundingClientRect(),r=t.parentElement.getBoundingClientRect();return a.left>=r.left-1&&a.right<=r.right+1&&scrollY===0;})()`) === true);
    await b.send('Emulation.clearDeviceMetricsOverride');

    // The window.
    await b.go('/wp-admin/edit.php', '.openplug-seo-open');
    const link = `document.querySelector('.openplug-seo-open[data-post="${id}"]')`;
    await b.run(`${link}.focus()`);
    await b.press(' ');
    check('window: opens with the keyboard', await b.until(`document.querySelector('#openplug-seo-window').open`));
    check('window: the page as it is', await b.run(`document.activeElement.name==='words'&&document.querySelector('#openplug-seo-window [name="title"]').placeholder.startsWith('Newest post')&&document.querySelector('#openplug-seo-window [data-part="description"]').textContent==='First words.'`) === true);
    await b.run(`document.querySelector('#openplug-seo-window [name="title"]').focus()`);
    await b.type('My own title');
    check('window: Google follows', await b.run(`document.querySelector('#openplug-seo-window [data-part="title"]').textContent`) === 'My own title');
    await b.press('Enter');
    check('window: saves, closes, and gives the focus back', await b.until(`!document.querySelector('#openplug-seo-window').open`) && php(`return get_post_meta(${id},'_openplug_seo_title',true);`) === 'My own title' && await b.run(`document.activeElement===${link}`) === true);
    await b.run(`${link}.click()`);
    await b.until(`document.querySelector('#openplug-seo-window').open`);
    await b.press('Escape');
    check('window: Escape', await b.until(`!document.querySelector('#openplug-seo-window').open`));
    // The key of the page is too old, as after a night with the computer closed.
    await b.run(`${link}.click()`);
    await b.until(`document.querySelector('#openplug-seo-window').open`);
    const key = await b.run(`document.querySelector('#openplug-seo-window').dataset.nonce`);
    await b.run(`document.querySelector('#openplug-seo-window').dataset.nonce='old'`);
    await b.run(`(()=>{const f=document.querySelector('#openplug-seo-window form');f.elements.title.value='Another title';f.requestSubmit();})()`);
    const away = `document.querySelector('.openplug-seo-away')`;
    check('window: away for a while, says it and keeps the text', await b.until(`${away}?.hidden===false&&document.querySelector('.openplug-seo-wrong').textContent.includes('away for a while')&&document.querySelector('#openplug-seo-window form').elements.title.value==='Another title'`), await b.run(`document.querySelector('.openplug-seo-wrong').textContent`));
    await b.run(`document.querySelector('#openplug-seo-window').dataset.nonce=${JSON.stringify(key)}`);
    await b.run(`document.querySelector('#openplug-seo-window form').requestSubmit()`);
    check('window: and then saves', await b.until(`!document.querySelector('#openplug-seo-window').open`) && php(`return get_post_meta(${id},'_openplug_seo_title',true);`) === 'Another title');
    // A kind that is hidden: the choice instead of the box.
    php(`OpenPlug\\Seo\\settings()->update(array('noindex_types'=>array('post')));return 1;`);
    await b.go('/wp-admin/edit.php', '.openplug-seo-open');
    await b.run(`${link}.click()`);
    await b.until(`document.querySelector('#openplug-seo-window').open`);
    const choice = `document.querySelector('#openplug-seo-window [name="choice"]')`;
    check('window: the choice when the kind is hidden', await b.run(`${choice}?.options.length===3&&${choice}.offsetHeight>0&&document.querySelector('#openplug-seo-window [name="noindex"]').offsetHeight===0`) === true);
    await b.run(`${choice}.value='shown'`);
    await b.run(`document.querySelector('#openplug-seo-window form').requestSubmit()`);
    check('window: shown all the same', await b.until(`!document.querySelector('#openplug-seo-window').open`) && php(`return get_post_meta(${id},'_openplug_seo_noindex',true);`) === 'shown');
    // The same choice in the panel of the editor.
    php(`delete_post_meta(${id},'_openplug_seo_noindex');return 1;`);
    await b.go(`/wp-admin/post.php?post=${id}&action=edit`, '.editor-header');
    // The panel of the page has the texts; its button opens the rest.
    await b.until(`(()=>{const e=document.querySelector('.openplug-seo-all');e?.click();return !!e;})()`);
    const always = `[...document.querySelectorAll('.interface-complementary-area select')].find((e)=>[...e.options].some((o)=>o.value==='shown'))`;
    await b.until(`!!(${always})||(()=>{[...document.querySelectorAll('.interface-complementary-area .components-panel__body-toggle[aria-expanded="false"]')].forEach((e)=>e.click());return false;})()`);
    await b.run(`(()=>{const s=${always};Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,'value').set.call(s,'shown');s.dispatchEvent(new Event('change',{bubbles:true}));})()`);
    await sleep(300);
    await b.run(`wp.data.dispatch('core/editor').savePost()`);
    check('editor: the choice is saved from the panel too', php(`return get_post_meta(${id},'_openplug_seo_noindex',true);`) === 'shown' && await b.run(`(${always})?.value`) === 'shown', await b.run(`(${always})?.outerHTML??document.querySelector('.interface-complementary-area')?.textContent.slice(0,300)`));
    php(`OpenPlug\\Seo\\settings()->update(array('noindex_types'=>array()));delete_post_meta(${id},'_openplug_seo_noindex');return 1;`);

    // Pictures.
    await b.go(`${PAGE}&tab=pictures`, '.openplug-seo-picture');
    const at = () => b.run(`[...document.querySelectorAll('.openplug-seo-picture')].indexOf(document.activeElement.closest('.openplug-seo-picture'))+' '+(document.activeElement.type??'')`);
    check('pictures: ready to write', await at() === '0 text', await at());
    await b.run(`document.querySelector('[data-idea]').click()`);
    check('pictures: a text to start from, with a click', await b.run(`document.activeElement.value`) === 'A red glass', await b.run(`document.activeElement.value`));
    await b.run(`document.querySelectorAll('.openplug-seo-picture [type="text"]')[0].focus()`);
    await b.type('One ');
    await b.press('Tab');
    check('pictures: Tab, and the next one', await at() === '1 text', await at());
    await b.run(`document.querySelectorAll('.openplug-seo-picture')[1].querySelector('[type="checkbox"]').click()`);
    check('pictures: only decoration, or a text', await b.run(`(()=>{const c=document.querySelectorAll('.openplug-seo-picture');return c[1].querySelector('[type="text"]').disabled&&c[0].querySelector('[type="checkbox"]').disabled;})()`) === true);
    await b.run(`(()=>{const f=document.querySelectorAll('.openplug-seo-picture [type="text"]');[...f].filter((e)=>!e.disabled&&!e.value).forEach((e)=>{e.focus();e.value='Written';e.dispatchEvent(new Event('input',{bubbles:true}));});})()`);
    check('pictures: something to save', await b.run(`document.querySelector('.openplug-save').matches('.is-needed')`) === true);
    await b.run(`document.querySelector('.openplug-seo-pictures [type="submit"]').click()`);
    await b.until(`!!document.querySelector('.notice-success')`);
    const html = php(`return get_post(${id})->post_content;`);
    check('pictures: all three on the page', (html.match(/ alt="[^"]+"/g) ?? []).length === 2 && (html.match(/ alt=""/g) ?? []).length === 1, html);
    check('no errors in the browser', b.errors.length === 0, b.errors.join('\n'));
  } finally {
    await b.close();
  }
}
