// What the first tests did not cover: Search Console with a pretend Google, what search engines read of businesses,
// events, recipes and jobs, words of other languages, links in the texts, old themes. Run by test.mjs.
import { generateKeyPairSync } from 'node:crypto';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { check, form, path, php, url, wp } from './lib.mjs';

const NS = '\\OpenPlug\\Seo\\';
const PAGE = '/wp-admin/admin.php?page=openplug-seo';
const b64 = (value) => Buffer.from(typeof value === 'string' ? value : JSON.stringify(value)).toString('base64');
const plain = (html) => html.replace(/<(script|style)[\s\S]*?<\/\1>/g, ' ').replace(/<[^>]*>/g, ' ').replace(/&#0?39;|&#8217;/g, "'").replace(/\s+/g, ' ');
const nap = () => new Promise((done) => setTimeout(done, 2100)); // PHP keeps the old files for two seconds.
const json = (value) => `json_decode(base64_decode('${b64(value)}'),true)`;
const post = (title, content, type = 'post') => php(`return wp_insert_post(wp_slash(array('post_title'=>base64_decode('${b64(title)}'),'post_content'=>base64_decode('${b64(content)}'),'post_status'=>'publish','post_type'=>'${type}')));`);
const link = (id) => php(`return str_replace(home_url(),'',get_permalink(${id}));`);
const need = `foreach(array('import','copy','linking') as $f)require_once WP_PLUGIN_DIR.'/openplug-seo/includes/'.$f.'.php';`;

export async function deep(admin, guest, { read }) {
  php(`update_option('openplug_seo',array('_setup'=>'done'));delete_option('openplug_seo_copy');update_option('show_on_front','posts');return 1;`);
  await google(admin);
  await told(read);
  await imports();
  scores();
  links();
  await kinds(guest, read);
}

/** Search Console, played by a filter that checks the key as Google does. */
async function google(admin) {
  const { privateKey, publicKey } = generateKeyPairSync('rsa', { modulusLength: 2048, publicKeyEncoding: { type: 'spki', format: 'pem' }, privateKeyEncoding: { type: 'pkcs8', format: 'pem' } });
  const file = `${path}/wp-content/mu-plugins/openplug-google.php`;
  writeFileSync(file, `<?php
add_filter('pre_http_request',function($pre,$a,$u){
 if(false===strpos($u,'googleapis.com'))return $pre;
 $c=get_option('test_google');
 $say=function($code,$d){return array('headers'=>array(),'body'=>json_encode($d),'response'=>array('code'=>$code,'message'=>''),'cookies'=>array(),'filename'=>null);};
 if('https://oauth2.googleapis.com/token'===$u){
  if(!empty($c['token']))return $say($c['token'][0],$c['token'][1]);
  $p=explode('.',$a['body']['assertion']);$d=function($s){return base64_decode(strtr($s,'-_','+/'));};$j=json_decode($d($p[1]),true);
  $ok=1===openssl_verify($p[0].'.'.$p[1],$d($p[2]),$c['key'],OPENSSL_ALGO_SHA256)&&'https://oauth2.googleapis.com/token'===$j['aud']&&3600>=$j['exp']-$j['iat']&&false!==strpos($j['scope'],'webmasters.readonly');
  return $ok?$say(200,array('access_token'=>'tok')):$say(400,array('error'=>'invalid_grant'));
 }
 if('Bearer tok'!==$a['headers']['Authorization'])return $say(401,array('error'=>array('message'=>'Invalid Credentials')));
 if('https://www.googleapis.com/webmasters/v3/sites'===$u)return !empty($c['off'])?$say(403,array('error'=>array('message'=>'Google Search Console API has not been used in project 1 before or it is disabled.'))):$say(200,array('siteEntry'=>$c['sites']));
 $b=json_decode($a['body'],true);update_option('test_google_asked',array_merge((array)get_option('test_google_asked',array()),array(array(rawurldecode(explode('/',$u)[6]),$b))));
 if(!empty($c['ask']))return $say($c['ask'][0],$c['ask'][1]);
 $by=isset($b['dimensions'])?$b['dimensions']:array();$row=array('clicks'=>10.0,'impressions'=>200.0,'position'=>6.5);
 if(!$by)return $say(200,array('rows'=>array($row)));
 $rows=array();foreach(1===count($by)?array(array('a')):array(array('a','sconto 50%de più'),array('a','red wine')) as $k){$k[0]=home_url('/found-here/');$rows[]=array('keys'=>$k)+$row;}
 return $say(200,array('rows'=>$rows));
},10,3);`);
  await nap();
  const host = new URL(url).hostname;
  const play = (more) => php(`update_option('test_google',${json(more)}+array('key'=>base64_decode('${b64(publicKey)}'),'sites'=>array(array('siteUrl'=>'sc-domain:${host}','permissionLevel'=>'siteFullUser'))));delete_option('test_google_asked');return 1;`);
  const connect = async (key = JSON.stringify({ client_email: 'reader@project.iam.gserviceaccount.com', private_key: privateKey })) => {
    const data = new FormData();
    for (const [name, value] of form((await admin.open(`${PAGE}&tab=google`)).text, 'openplug_seo_google_key')) data.append(name, value);
    data.append('key', new Blob([key]), 'key.json');
    return plain((await admin.follow(await admin.post('/wp-admin/admin-post.php', data))).text);
  };
  const errors = [
    ['a wrong file', {}, 'not the key of a service account', '{"a":1}'],
    ['a deleted key', { token: [400, { error: 'invalid_grant' }] }, 'Google refuses the key'],
    ['an account turned off', { token: [401, { error: 'disabled_client', error_description: 'The OAuth client was disabled.' }] }, 'service account is turned off'],
    ['the API turned off', { off: 1 }, 'API is not turned on'],
    ['no site', { sites: [] }, 'can read no site yet'],
    ['another site', { sites: [{ siteUrl: 'https://other.example/' }] }, 'other sites and not'],
    ['no permission', { ask: [403, { error: { message: 'User does not have sufficient permission' } }] }, 'may no longer read this site'],
    ['too many questions', { ask: [429, { error: { message: 'Quota exceeded' } }] }, 'error (429). Quota exceeded'],
  ];
  for (const [name, conf, words, key] of errors) {
    play(conf);
    const said = await connect(key);
    check(`google: says it is ${name}`, said.includes(words) && php(`return get_option('openplug_seo_google');`) === false, said.slice(300, 900));
  }
  play({});
  let page = await connect();
  const rows = php(`global $wpdb;return $wpdb->get_results("SELECT words,clicks,place FROM {$wpdb->prefix}openplug_seo_searches ORDER BY words",ARRAY_N);`);
  check('google: connected, with pages and searches', page.includes('Google is connected') && rows.length === 3 && rows[2][0] === 'sconto 50%de più', rows);
  check('google: the key is closed in the database', !JSON.stringify(php(`return get_option('openplug_seo_google');`)).includes('PRIVATE KEY'));
  const asked = () => php(`return get_option('test_google_asked');`);
  check('google: the whole domain is asked as it is', asked().length === 5 && asked().every(([name, body]) => name === `sc-domain:${host}` && !body.dimensionFilterGroups && body.rowLimit === 25000), asked()[0]);
  const above = host.split('.').slice(1).join('.') || 'local';
  play({ sites: [{ siteUrl: `sc-domain:${above}` }, { siteUrl: `${url}/` }] });
  php(`${NS}read_google();return 1;`);
  check('google: this site before the domain above it', asked()[0][0] === `${url}/` && !asked()[0][1].dimensionFilterGroups, asked()[0]);
  play({ sites: [{ siteUrl: `sc-domain:${above}` }] });
  php(`${NS}read_google();return 1;`);
  const filter = asked()[0]?.[1].dimensionFilterGroups?.[0].filters[0];
  check('google: of the domain above, only this site', filter?.operator === 'includingRegex' && new RegExp(filter.expression).test(`https://www.${host}/a/`) && !new RegExp(filter.expression).test(`https://shop.${above}/a/`), filter);
  play({ ask: [500, {}] });
  php(`${NS}read_google();return 1;`);
  page = plain((await admin.open(`${PAGE}&tab=google`)).text);
  check('google: a bad day keeps the numbers', page.includes('The last reading did not work') && page.includes('red wine'));
  await admin.follow(await admin.post('/wp-admin/admin-post.php', form((await admin.open(`${PAGE}&tab=google`)).text, 'openplug_seo_google_leave')));
  check('google: nothing left after leaving', php(`global $wpdb;return get_option('openplug_seo_google')===false&&!$wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}openplug_seo_searches'")&&!wp_next_scheduled('openplug_seo_google');`));
  rmSync(file);
  php(`delete_option('test_google');delete_option('test_google_asked');return 1;`);
  await nap();
}

/** What a page says it is about, next to what Google asks for. */
async function told(read) {
  const id = post('A page', '<p>Some words.</p>');
  const address = link(id);
  const about = async (fields) => {
    const words = php(`${NS}store('post',${id},array('about'=>${NS}clean_about(${json(fields)})));return ${NS}about_words(get_post(${id}),${NS}about_of(${id}));`);
    return [(await read(address)).graph.find((item) => item['@id']?.endsWith('#about')), words];
  };
  const event = { type: 'Event', start: '2031-05-14T19:30', place: 'Hall', city: 'Verona', country: 'IT' };
  let [item, words] = await about({ ...event, price: '12' });
  check('about: no price without its currency, and it says so', item?.['@type'] === 'Event' && !item.offers && words.includes('Price (Currency)'), [item, words]);
  [item, words] = await about({ ...event, price: '12', currency: 'EUR' });
  check('about: a price with its currency', item?.offers.price === '12' && item.offers.priceCurrency === 'EUR' && words === 'Complete.', [item, words]);
  [item] = await about({ ...event, price: '0' });
  check('about: free needs no currency', item?.offers.price === '0' && item.offers.priceCurrency, item);
  const job = { type: 'JobPosting', city: 'Verona', country: 'IT', currency: 'EUR' };
  [item, words] = await about({ ...job, to: '40000' });
  check('about: "up to" alone is not the pay', item && !item.baseSalary && words.includes('Pay, up to (Pay, from)'), [item, words]);
  [item] = await about({ ...job, from: '30000', to: '40000' });
  check('about: pay from and up to', item?.baseSalary.value.minValue === 30000 && item.baseSalary.value.maxValue === 40000, item);
  php(`update_post_meta(${id},'_openplug_seo_image',home_url('/pic.jpg'));return 1;`);
  const recipe = { type: 'Recipe', ingredients: ['Flour'], steps: ['Mix'], calories: '250' };
  [item, words] = await about(recipe);
  check('about: no calories without the servings', item && !item.nutrition && words.includes('Calories'), [item, words]);
  [item] = await about({ ...recipe, servings: '4' });
  check('about: calories with the servings', item?.nutrition.calories === '250 calories' && item.recipeYield === '4', item);
  [item] = await about({ type: 'VideoObject', video: 'https://videos.example/a-page' });
  check('about: a page is not a player', item?.thumbnailUrl && !item.embedUrl, item);
  php(`wp_delete_post(${id},true);return 1;`);

  // Special days, where Google reads them.
  const days = php(`${NS}settings()->update(array('entity'=>'LocalBusiness','name'=>'Da Anna','hours'=>'week','hours_1'=>'09:00-13:00','special_days'=>array('12-25')));return ${NS}coming_days();`);
  const owner = (await read('/')).graph[0];
  const closed = owner.openingHoursSpecification.find((one) => one.validFrom);
  check('business: closed days are among the opening hours', closed?.validFrom.endsWith('-12-25') && closed.opens === '00:00' && closed.closes === '00:00' && !owner.specialOpeningHoursSpecification, [days, owner]);
  php(`delete_option('openplug_seo');return 1;`);
}

/** What another plugin had turned off does not come back in the results. */
async function imports() {
  const clean = `foreach(array('openplug_seo','openplug_seo_copy','wpseo_titles','rank-math-options-titles','rank-math-options-general','seopress_titles_option_name','seopress_social_option_name','seopress_advanced_option_name','autodescription-site-settings','aioseo_options','aioseo_options_dynamic') as $o)delete_option($o);`;
  const run = (from, before) => php(`${need}${clean}update_option('wp_attachment_pages_enabled',1);${before}${NS}start_copy('${from}',false);${NS}run_copy(30);$s=get_option('openplug_seo_copy');$a=array(${NS}settings()->get('noindex_author'),${NS}settings()->get('noindex_date'),(int)get_option('wp_attachment_pages_enabled'),${NS}settings()->get('city'),${NS}settings()->get('profiles'),array_keys($s['left']));${clean}return $a;`);
  const off = { yoast: `update_option('wpseo_titles',array('disable-author'=>true,'disable-date'=>true,'noindex-author-wpseo'=>false,'noindex-archive-wpseo'=>false,'disable-attachment'=>true));`,
    rankmath: `update_option('rank-math-options-titles',array('disable_author_archives'=>'on','author_custom_robots'=>'off','disable_date_archives'=>'on','date_archive_robots'=>array('index')));update_option('rank-math-options-general',array('attachment_redirect_urls'=>'on'));`,
    seopress: `update_option('seopress_titles_option_name',array('seopress_titles_archives_author_disable'=>'1','seopress_titles_archives_date_disable'=>'1'));update_option('seopress_advanced_option_name',array('seopress_advanced_advanced_attachments'=>'1'));` };
  for (const [name, before] of Object.entries(off)) {
    const got = run(name, before);
    check(`copy: what ${name} had turned off stays out of the results`, got[0] == 1 && got[1] == 1 && got[2] === 0, got);
  }
  const on = run('yoast', `update_option('wpseo_titles',array('disable-author'=>false,'disable-date'=>false,'noindex-author-wpseo'=>false,'noindex-archive-wpseo'=>false,'disable-attachment'=>false));update_option('wpseo_social',array('mastodon_url'=>'https://m.example/@a'));`);
  check('copy: and what was on stays on', on[0] == 0 && on[1] == 0 && on[2] === 1 && on[4].includes('https://m.example/@a'), on);
  check('copy: the address of the business', run('seopress', `update_option('seopress_titles_option_name',array('a'=>1));update_option('seopress_social_option_name',array('seopress_social_knowledge_locality'=>'Verona'));`)[3] === 'Verona');
  php(`delete_option('wpseo_social');delete_option('wp_attachment_pages_enabled');return 1;`);
}

/** The words of a search in languages that write them in other ways. */
function scores() {
  const lost = (words, text) => php(`return ${NS}missing_words(${NS}search_words(base64_decode('${b64(words)}')),base64_decode('${b64(text)}'));`);
  const same = [['гостиница москва', 'Гостиницы Москвы'], ['ξενοδοχεία αθήνα', 'Ξενοδοχείο στην Αθήνα'], ['서울 호텔', '서울에서 호텔을 고르는 법'], ['فنادق دبي', 'أفضل الفنادق في دبي'], ['京都 旅館', '京都の旅館に泊まる'], ['camere umbria', 'Camera in Umbria']];
  for (const [words, text] of same) check(`score: "${words}" is in "${text}"`, lost(words, text).length === 0, lost(words, text));
  check('score: and other words are not', lost('гостиница', 'Рестораны Москвы').length === 1 && lost('서울', '부산에서').length === 1);
  const id = post('京都の旅館', '<p>' + '京都の旅館は、四季折々の景色と温泉を楽しめる宿です。'.repeat(12) + '</p>');
  const things = php(`update_post_meta(${id},'_openplug_seo_words','京都 旅館');return array_column(${NS}grade(get_post(${id}))['things'],'name');`);
  check('score: a long page without spaces needs headings too', things.includes('words_headings') && !things.includes('little_text'), things);
  php(`wp_delete_post(${id},true);return 1;`);
}

/** Links go on words, never inside an address. */
function links() {
  const target = post('Olive oil', '<p>x</p>');
  const put = (html) => php(`${need}$r=${NS}with_link((object)array('post_content'=>base64_decode('${b64(html)}')),get_post(${target}),base64_decode('${b64(html.match(/olive.oil/)[0])}'));$n=${NS}named_in(${NS}pieces_of(base64_decode('${b64(html)}')),${NS}phrases_of('Olive oil'));return array($r,(bool)$n);`);
  for (const html of ['See\n\nhttps://shop.example/olive-oil/\n\nend', '<p>Write to olive-oil@x.example now</p>', '<p>Open olive_oil.pdf</p>']) check(`links: not in ${plain(html).trim()}`, put(html).join() === ',false', put(html));
  const [html, named] = put('<p>Our <strong>olive oil</strong>.</p>');
  check('links: on the words', named && html === `<p>Our <strong><a href="${url}${link(target)}">olive oil</a></strong>.</p>`, html);
  php(`wp_delete_post(${target},true);return 1;`);
}

/** The path of a product, the home page of each language, a theme that writes the title by itself. */
async function kinds(guest, read) {
  const file = `${path}/wp-content/mu-plugins/openplug-deep.php`;
  const theme = `${path}/wp-content/themes/openplug-old`;
  writeFileSync(file, `<?php
add_action('init',function(){foreach(array('product_brand','product_cat') as $t)register_taxonomy($t,'product',array('public'=>true,'hierarchical'=>true,'label'=>$t));},5);
if(isset($_GET['english'])){function pll_current_language(){return 'en';}function pll_home_url(){return home_url('/en/');}add_filter('locale',function(){return 'de_DE_formal';});}`);
  mkdirSync(theme, { recursive: true });
  writeFileSync(`${theme}/style.css`, '/*\nTheme Name: Old\n*/');
  writeFileSync(`${theme}/index.php`, `<!DOCTYPE html><html><head><title><?php wp_title('|',true,'right'); bloginfo('name'); ?></title><?php wp_head(); ?></head><body><svg><title>Icon</title></svg><?php wp_footer(); ?></body></html>`);
  await nap();
  const id = post('A bottle', '<p>x</p>', 'product');
  php(`foreach(array('product_brand'=>'Rossi','product_cat'=>'Wines') as $t=>$n){$r=wp_insert_term($n,$t);wp_set_object_terms(${id},array($r['term_id']),$t);}return 1;`);
  const steps = (await read(link(id))).graph.find((item) => item['@type'] === 'BreadcrumbList').itemListElement.map((step) => step.name);
  check('path: a product goes through its category, not its brand', steps.includes('Wines') && !steps.includes('Rossi'), steps);
  const home = await read('/?english');
  check('languages: each home page is the right one for itself', home.canonical === `${url}/en/`, home.canonical);
  check('languages: written as search engines want', home.meta('og:locale') === 'de_DE' && home.graph.find((item) => item['@type'] === 'WebPage').inLanguage === 'de-DE', home.meta('og:locale'));
  const mine = post('Old page', '<p>x</p>');
  const before = php(`update_post_meta(${mine},'_openplug_seo_title','Mine & yours $1');$t=get_option('stylesheet');switch_theme('openplug-old');return $t;`);
  const page = await guest.open(link(mine));
  check('title: in a theme that writes it by itself', (page.text.match(/<title>[^<]*/g) ?? []).join() === '<title>Mine &amp; yours $1,<title>Icon', page.text.slice(0, 300));
  php(`switch_theme('${before}');wp_delete_post(${mine},true);wp_delete_post(${id},true);return 1;`);
  rmSync(theme, { recursive: true });
  rmSync(file);
  await nap();
}
