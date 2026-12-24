// First steps, the copy from another plugin, the column in the lists, the texts of the pictures. Run by test.mjs.
import { Browser, check, form, php, url, wp } from './lib.mjs';

const NS = '\\OpenPlug\\Seo\\';
const PAGE = '/wp-admin/admin.php?page=openplug-seo';
const POST = '/wp-admin/admin-post.php';
const AJAX = '/wp-admin/admin-ajax.php';
const b64 = (text) => Buffer.from(text).toString('base64');
const plain = (html) => html.replace(/<(script|style)[\s\S]*?<\/\1>/g, ' ').replace(/<[^>]*>/g, ' ').replace(/&#0?39;|&#8217;/g, "'").replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/\s+/g, ' ');
const meta = (id, key) => php(`return get_post_meta(${id},'_openplug_seo_${key}',true);`);
const settings = () => php(`return get_option('openplug_seo');`);
const checked = () => php(`${NS}start_check();${NS}check_pages(30);return 1;`);
const content = (id) => Buffer.from(php(`return base64_encode(get_post(${id})->post_content);`), 'base64').toString();
const post = (title, html, more = '') => php(`return wp_insert_post(wp_slash(array('post_title'=>base64_decode('${b64(title)}'),'post_content'=>base64_decode('${b64(html)}'),'post_status'=>'publish')+array(${more})));`);
const wait = () => new Promise((done) => setTimeout(done, 2100)); // PHP keeps the old files for two seconds.

export async function more(admin, guest, { read }) {
  php(`global $wpdb;foreach(get_posts(array('post_type'=>'any','post_status'=>'any','numberposts'=>-1)) as $p)if(!in_array($p->post_name,array('hello-world','sample-page')))wp_delete_post($p->ID,true);
    foreach(array('wpseo_titles','wpseo_social','wpseo_taxonomy_meta','rank-math-options-titles','openplug_seo','openplug_seo_copy') as $o)delete_option($o);
    $wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key REGEXP '^(_yoast|rank_math|_seopress|_genesis|slim_seo|_openplug_seo)'");$wpdb->query("DELETE FROM $wpdb->termmeta WHERE meta_key REGEXP '^(rank_math|autodescription|_openplug_seo)'");wp_cache_flush();delete_option('test_shop');return 1;`);
  await steps(admin, guest, read);
  await copies(admin, guest, read);
  await column(admin, read);
  await pictures(admin, guest);
}

async function steps(admin, guest, read) {
  const again = () => { wp('plugin', 'deactivate', 'openplug-seo'); wp('plugin', 'activate', 'openplug-seo'); };
  again();
  check('steps: not for who updates, even with the settings never saved', settings() === false && !(await admin.open(PAGE)).text.includes('openplug-setup'));
  php(`delete_option('openplug_seo_check');return 1;`);
  again();
  let page = (await admin.open(PAGE)).text;
  check('steps: a new site starts from who runs it', page.includes('openplug-setup') && page.includes('Who runs the site?') && !page.includes('Your texts'), plain(page).slice(0, 300));

  // With the texts of another plugin.
  const id = post('Harvest', 'Words');
  const link = php(`return str_replace(home_url(),'',get_permalink(${id}));`);
  php(`update_post_meta(${id},'_yoast_wpseo_title','%%title%% %%cf_place%% %%sep%% %%sitename%%');update_post_meta(${id},'_yoast_wpseo_metadesc','%%cf_only%%');update_post_meta(${id},'_yoast_wpseo_opengraph-title','Social %%page%%');
    update_post_meta(${id},'_yoast_wpseo_meta-robots-nofollow','1');update_post_meta(${id},'_yoast_wpseo_primary_category','1');update_post_meta(${id},'_yoast_wpseo_twitter-title','Only X');
    update_option('wpseo_titles',array('separator'=>'sc-star','company_or_person'=>'company','company_name'=>'Rossi & <b>Sons</b>','title-post'=>'%%title%% %%cf_x%%'));update_option('wpseo',array('googleverify'=>'goo','msverify'=>'<meta name="msvalidate.01" content="bin">'));
    update_option('wpseo_social',array('instagram_url'=>'https://instagram.com/x','pinterestverify'=>'pin'));return 1;`);
  const step = async (name, change = {}) => {
    const { text } = await admin.open(`${PAGE}&setup=${name}`);
    return admin.follow(await admin.post(POST, [...form(text, 'openplug-seo-setup').filter(([k]) => !(k in change)), ...Object.entries(change).filter(([, v]) => v !== null)]));
  };
  page = (await admin.open(PAGE)).text;
  check('steps: the texts come first, by name', page.includes('Bring your texts with you') && page.includes('From Yoast SEO:'));
  check('steps: the names of others stay in there', !(await admin.open(`${PAGE}&tab=settings`)).text.includes('Yoast'));
  check('old sitemap: an error before', (await guest.open('/sitemap_index.xml')).status === 404);
  page = (await step('copy')).text;
  check('steps: says what was copied, and goes on', page.includes('Who runs the site?') && /3 texts of single pages and \d+ settings copied/.test(page) && page.includes('Some things need a look') && page.includes('value="Rossi &amp; Sons"'), plain(page).match(/.{60}settings copied.{60}/)?.[0]);
  const now = settings();
  check('copy: settings, codes and profiles', now.separator === '*' && now.google === 'goo' && now.bing === 'bin' && now.pinterest === 'pin' && now.profiles.join() === 'https://instagram.com/x' && now.title_type_post === '{title}', JSON.stringify(now));
  for (const [from, to] of [['/sitemap_index.xml', '/wp-sitemap.xml'], ['/post-sitemap.xml', '/wp-sitemap.xml'], ['/product_cat-sitemap2.xml', '/wp-sitemap.xml'], ['/sitemaps.xml', '/wp-sitemap.xml']]) {
    const answer = await guest.open(from);
    check(`old sitemap: ${from}`, answer.status === 301 && answer.to === url + to, [answer.status, answer.to].join(' '));
  }
  check('old sitemap: nothing else is touched', (await guest.open('/nothing.xml')).status === 404 && (await guest.open('/a/post-sitemap.xml')).status === 404 && (await guest.open('/wp-sitemap.xml')).status === 200);
  await step('who', { 'openplug_seo[entity]': 'Person', 'openplug_seo[name]': 'Anna' });
  page = (await step('home', { 'openplug_seo[home_title]': 'Wines {sep} {site}' })).text;
  check('steps: done, and back to the overview', settings()._setup === 'done' && settings().name === 'Anna' && settings().entity === 'Person' && page.includes('openplug-status') && page.includes('Not everything could be copied'), plain(page).slice(0, 400));
  check('steps: the home page follows', (await read('/')).title.startsWith('Wines * '), (await read('/')).title);
  page = plain((await admin.open(`${PAGE}&tab=overview&copy=1`)).text);
  check('copy: lists what lost a piece, as it was and as it is', page.includes('3 texts to look at') && page.includes('%%title%% %%cf_place%% %%sep%% %%sitename%%') && page.includes('Harvest * ') && page.includes('%%cf_only%%') && page.includes('the usual one') && !page.includes('Social %%page%%'), page.slice(300, 1500));
  check('copy: says what stays behind', page.includes('What stays behind') && ['only for X', 'not to follow'].every((t) => page.includes(t)) && !page.includes('Redirects from'), page.slice(300, 1500));
  check('copy: said once on the overview', !(await admin.open(PAGE)).text.includes('Not everything could be copied'));
  check('copy: the page', (await read(link)).title.startsWith('Harvest * ') && (await read(link)).meta('og:title') === 'Social', (await read(link)).title);
  php(`$o=get_option('openplug_seo');unset($o['sitemap_old']);update_option('openplug_seo',$o);return 1;`);
  page = (await admin.open(PAGE)).text;
  check('old sitemap: offered, never decided', page.includes('The old address of the sitemap gives an error') && (await guest.open('/sitemap_index.xml')).status === 404);
  const lead = page.match(/href="([^"]*action=openplug_seo_sitemap[^"]*)"/)[1];
  check('old sitemap: not without its key', (await admin.open(`${POST}?action=openplug_seo_sitemap`)).status === 403 && !settings().sitemap_old);
  await admin.follow(await admin.open(lead));
  check('old sitemap: one click', settings().sitemap_old === 1 && (await guest.open('/sitemap_index.xml')).status === 301);
  php(`${NS}settings()->update(array('sitemap'=>0));return 1;`);
  check('old sitemap: not without a new one', (await guest.open('/sitemap_index.xml')).status === 404);
  php(`${NS}settings()->update(array('sitemap'=>1));return 1;`);
}

async function copies(admin, guest, read) {
  // The settings of the other four, as they save them.
  const get = (id, option, value, more = '') => php(`require_once WP_PLUGIN_DIR.'/openplug-seo/includes/import.php';update_option('${option}',${value});${more}$l=array();$r=${NS}their_settings('${id}',$l);delete_option('${option}');return array($r,$l);`);
  let [got] = get('seopress', 'seopress_titles_option_name', `array('seopress_titles_sep'=>'–','seopress_titles_home_site_title'=>'%%sitetitle%% now','seopress_titles_single_titles'=>array('page'=>array('title'=>'%%post_title%% P','noindex'=>'1')),'seopress_titles_tax_titles'=>array('category'=>array('title'=>'%%_category_title%% %%current_pagination%% C')),'seopress_titles_archives_date_noindex'=>'1')`, `update_option('seopress_social_option_name',array('seopress_social_knowledge_type'=>'Person','seopress_social_knowledge_name'=>'Ann','seopress_social_accounts_facebook'=>'https://f.com/a','seopress_social_accounts_extra'=>"https://a.com\\nhttps://b.com"));update_option('seopress_advanced_option_name',array('seopress_advanced_advanced_google'=>'g1'));`);
  check('settings: SEOPress', got.separator === '–' && got.home_title === '{site} now' && got.title_type_page === '{title} P' && got.noindex_types.join() === 'page' && got.title_tax_category === '{title} C' && got.noindex_date === 1 && got.entity === 'Person' && got.name === 'Ann' && got.profiles.length === 3 && got.google === 'g1', JSON.stringify(got));
  const robots = { robotsMeta: { default: false, noindex: true } };
  const aio = { searchAppearance: { global: { separator: '&raquo;', siteTitle: '#site_title #separator_sa #tagline', metaDescription: 'We', schema: { siteRepresents: 'organization', organizationName: '#site_title', phone: '+39' } }, archives: { author: { show: false, title: '#author_name' }, date: { show: true, advanced: { robotsMeta: { default: true, noindex: true } } } } }, social: { profiles: { urls: { facebookPageUrl: 'https://f.com/a', xUrl: null }, additionalUrls: 'https://a.com' } }, webmasterTools: { bing: 'b1' } };
  const dynamic = { searchAppearance: { postTypes: { page: { show: true, title: '#post_title #custom_field-x P', metaDescription: '#post_content', advanced: robots } }, taxonomies: { category: { show: true, title: '#taxonomy_title C' } } } };
  let lost;
  [got, lost] = get('aioseo', 'aioseo_options', `'${JSON.stringify(aio)}'`, `update_option('aioseo_options_dynamic','${JSON.stringify(dynamic)}');`);
  check('settings: All in One SEO', got.separator === '»' && got.home_title === '{site} {sep} {tagline}' && got.home_description === 'We' && got.name === '' && got.phone === '+39' && got.noindex_author === 1 && got.noindex_date === 0 && got.title_type_page === '{title} P' && got.description_type_page === '{excerpt}' && got.noindex_types.join() === 'page' && got.title_tax_category === '{title} C' && got.profiles.length === 2 && got.bing === 'b1' && lost.length === 1, JSON.stringify([got, lost]));
  [got] = get('framework', 'autodescription-site-settings', `array('title_separator'=>'mdash','title_location'=>'left','homepage_tagline'=>1,'homepage_title'=>'Us','homepage_title_tagline'=>'Best wines','home_title_location'=>'right','noindex_post_types'=>array('attachment'=>1,'page'=>1),'date_noindex'=>1,'knowledge_name'=>'Co','knowledge_instagram'=>'https://i.com','google_verification'=>'g2')`);
  check('settings: The SEO Framework', got.separator === '—' && got.home_title === 'Us {sep} Best wines' && got.title_type_post === '{site} {sep} {title}' && got.title_tax_category === '{site} {sep} Category: {title}' && got.title_author === '{site} {sep} Author: {title}' && got.noindex_types.join() === 'page' && got.name === 'Co' && got.google === 'g2' && got.profiles.join() === 'https://i.com', JSON.stringify(got));
  [got] = get('slim', 'slim_seo', `array('home'=>array('title'=>'{{ site.title }} H'),'page'=>array('title'=>'{{ post.title }} P','noindex'=>1),'category'=>array('description'=>'{{ term.description }} C'),'twitter_site'=>'@x')`);
  check('settings: Slim SEO', got.home_title === '{site} H' && got.title_type_page === '{title} P' && got.noindex_types.join() === 'page' && got.description_tax_category === '{excerpt} C' && got.x_account === '@x', JSON.stringify(got));

  // A big site: a piece at a time, from where it had arrived, and nothing twice.
  php(`global $wpdb;$i=(int)$wpdb->get_var("SELECT MAX(ID) FROM $wpdb->posts");$p=array();$m=array();for($n=1;$n<=450;$n++){$k=$i+$n;$p[]="($k,'publish','post','Big $n','','','','','',NOW(),NOW(),NOW(),NOW())";$m[]="($k,'rank_math_title','%title% %sep% Big $n')";}
    $wpdb->query("INSERT INTO $wpdb->posts (ID,post_status,post_type,post_title,post_content,post_excerpt,to_ping,pinged,post_content_filtered,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ".implode(',',$p));$wpdb->query("INSERT INTO $wpdb->postmeta (post_id,meta_key,meta_value) VALUES ".implode(',',$m));return 1;`);
  const parts = php(`$f=WP_PLUGIN_DIR.'/openplug-seo/includes/';require_once $f.'import.php';require_once $f.'copy.php';${NS}start_copy('rankmath',false);$l=array();$t=0;$s=get_option('openplug_seo_copy');$s['last']=${NS}copy_piece(${NS}copy_tasks('rankmath')[0],0,$t,$l);$s['texts']=$t;update_option('openplug_seo_copy',$s);$first=$t;$end=${NS}run_copy(30);return array($first,$end['texts'],$end['finished']>0,(int)wp_count_posts()->publish);`);
  check('copy: 200 at a time, from where it had arrived', parts[0] === 200 && parts[1] === 450 && parts[2], parts.join());
  check('copy: from cron too', php(`${NS}start_copy('rankmath',false);return 1;`.replace(/^/, `$f=WP_PLUGIN_DIR.'/openplug-seo/includes/';require_once $f.'import.php';require_once $f.'copy.php';`)) === 1 && (wp('eval', `do_action('openplug_seo_copy');`), php(`return get_option('openplug_seo_copy')['finished'];`) > 0));

  // The lists with hundreds of pages ask the table a few times only, however many rows there are.
  checked();
  wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-count.php','<?php add_filter("query",function($q){if(strpos($q,"openplug_seo_pages"))$GLOBALS["ours"]=1+(int)($GLOBALS["ours"]??0);return $q;});add_action("admin_footer",function(){echo "<i>OURS".(int)($GLOBALS["ours"]??0)."</i>";});');`);
  await wait();
  const listed = (await admin.open('/wp-admin/edit.php')).text;
  check('column: a few queries for the whole list', (listed.match(/class="openplug-seo-open"/g) ?? []).length === 20 && Number(listed.match(/OURS(\d+)/)[1]) <= 3, listed.match(/OURS(\d+)/)?.[1]);
  php(`global $wpdb;$wpdb->query("DELETE p,m FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_title LIKE 'Big %'");wp_delete_file(WPMU_PLUGIN_DIR.'/openplug-count.php');delete_option('openplug_seo');delete_option('openplug_seo_copy');wp_cache_flush();return 1;`);

  // Another plugin at work: never two of anything, and the button that turns it off.
  const id = post('Two plugins', 'Words here');
  const link = php(`return str_replace(home_url(),'',get_permalink(${id}));`);
  php(`$d=WP_PLUGIN_DIR.'/wordpress-seo';wp_mkdir_p($d);file_put_contents($d.'/wp-seo.php','<?php /* Plugin Name: Other */ define("WPSEO_VERSION","1");add_action("wp_head",function(){echo "<link rel=\\"canonical\\" href=\\"https://other.example/\\">";},1);remove_action("wp_head","rel_canonical");');wp_cache_flush();return 1;`);
  wp('plugin', 'activate', 'wordpress-seo');
  await wait();
  let p = await read(link);
  check('another plugin: one canonical, theirs', p.canonicals === 1 && p.canonical === 'https://other.example/' && !p.meta('og:title') && (p.text.match(/<title>/g) ?? []).length === 1, [p.canonicals, p.canonical].join());
  let page = (await admin.open(PAGE)).text;
  check('another plugin: said without its name, with what to do', page.includes('Another SEO plugin is active') && page.includes('Copy its texts') && !page.includes('Yoast'));
  check('another plugin: no column', !(await admin.open('/wp-admin/edit.php')).text.includes('class="openplug-seo-open"'));
  page = (await admin.follow(await admin.post(POST, form((await admin.open(`${PAGE}&tab=overview&copy=1`)).text, 'openplug_seo_copy')))).text;
  check('another plugin: after the copy, the last step', page.includes('One step left: turn off Yoast SEO') && page.includes('data-openplug-confirm'));
  const leave = form(page, 'openplug_seo_leave');
  page = (await admin.follow(await admin.post(POST, leave))).text;
  await wait();
  p = await read(link);
  check('another plugin: off, and ours takes its place', page.includes('Yoast SEO is off') && p.canonicals === 1 && p.canonical === url + link && p.meta('og:title') === p.title, [plain(page).slice(0, 200), p.canonical].join(' | '));
  php(`require_once ABSPATH.'wp-admin/includes/file.php';wp_delete_file(WP_PLUGIN_DIR.'/wordpress-seo/wp-seo.php');rmdir(WP_PLUGIN_DIR.'/wordpress-seo');delete_option('openplug_seo_copy');wp_delete_post(${id},true);return 1;`);
}

async function column(admin, read) {
  php(`wp_insert_user(array('user_login'=>'author1','user_pass'=>'author1','role'=>'author'));return 1;`);
  const author = php(`return get_user_by('login','author1')->ID;`);
  const good = post('Good one', 'A text to take the description from.');
  const none = post('Without "words" <3', '');
  const own = post('By the author', 'Another text', `'post_author'=>${author}`);
  const draft = post('A draft', 'x', `'post_type'=>'page'`);
  php(`wp_update_post(array('ID'=>${draft},'post_status'=>'draft'));return 1;`);
  checked();
  const cell = (html, id) => plain(html.match(new RegExp(`<tr id="post-${id}"[\\s\\S]*?</tr>`))?.[0].match(/<td class='openplug_seo[\s\S]*?<\/td>/)?.[0] ?? 'NO CELL').trim();
  const state = async (id, browser = admin, type = 'post') => cell((await browser.open(`/wp-admin/edit.php?post_type=${type}`)).text, id);
  let list = (await admin.open('/wp-admin/edit.php')).text;
  check('column: how each one stands', cell(list, good).startsWith('Good') && cell(list, none).startsWith('No description') && (await state(draft, admin, 'page')).startsWith('Not published'), [cell(list, good), cell(list, none)].join(' | '));
  check('column: names are escaped', /data-name="Without &quot;words&quot;/.test(list), list.match(/data-name="Without[^>]*/)?.[0]);
  const nonce = (html) => html.match(/id="openplug-seo-window"[^>]*data-nonce="(\w+)"/)[1];
  const key = nonce(list);
  const ask = async (browser, action, fields) => { const r = await browser.post(AJAX, { action, ...fields }); let data = {}; try { data = JSON.parse(r.text); } catch { /* Not ours. */ } return { status: r.status, ...data }; };
  let page = await ask(admin, 'openplug_seo_read', { _ajax_nonce: key, post: none });
  check('window: what it needs', page.success && page.data.fields.title === '' && page.data.preview.patterns.title.includes('{title}'), JSON.stringify(page).slice(0, 200));
  php(`update_post_meta(${none},'_openplug_seo_social_title','Stays');update_post_meta(${none},'_openplug_seo_canonical','');return 1;`);
  let saved = await ask(admin, 'openplug_seo_write', { _ajax_nonce: key, post: none, 'fields[description]': 'Written <script>x</script>"here" & now', 'was[description]': page.data.was.description });
  const link = php(`return str_replace(home_url(),'',get_permalink(${none}));`);
  check('window: saves, and the state changes at once', saved.success && plain(saved.data.cell).trim().startsWith('Good') && (await read(link)).meta('description') === 'Written "here" & now', JSON.stringify(saved).slice(0, 300));
  check('window: only what was sent', meta(none, 'social_title') === 'Stays' && meta(none, 'title') === '' && meta(none, 'noindex') === '');
  saved = await ask(admin, 'openplug_seo_write', { _ajax_nonce: key, post: none, 'fields[description]': 'Late', 'was[description]': page.data.was.description });
  check('window: does not write over somebody else', saved.status === 409 && meta(none, 'description') === 'Written "here" & now');
  saved = await ask(admin, 'openplug_seo_write', { _ajax_nonce: key, post: none, 'fields[noindex]': '1', 'was[noindex]': page.data.was.noindex });
  check('window: hide', plain(saved.data.cell).trim().startsWith('Hidden') && /noindex/.test((await read(link)).robots));
  check('window: not without its key', (await ask(admin, 'openplug_seo_write', { post: none, 'fields[title]': 'x' })).status === 403);
  const writer = new Browser();
  await writer.login('author1', 'author1');
  list = (await writer.open('/wp-admin/edit.php?post_type=post&all_posts=1')).text;
  check('column: an author sees all, and changes only their own', cell(list, good) === 'Good' && list.includes(`data-post="${own}"`) && !list.includes(`data-post="${good}"`), cell(list, good));
  const theirs = nonce(list);
  check('window: not the posts of others', (await ask(writer, 'openplug_seo_read', { _ajax_nonce: theirs, post: good })).status === 403 && (await ask(writer, 'openplug_seo_write', { _ajax_nonce: theirs, post: good, 'fields[title]': 'Hacked' })).status === 403 && meta(good, 'title') === '');
  page = await ask(writer, 'openplug_seo_read', { _ajax_nonce: theirs, post: own });
  saved = await ask(writer, 'openplug_seo_write', { _ajax_nonce: theirs, post: own, 'fields[title]': 'Mine', 'was[title]': page.data.was.title });
  check('window: but their own yes', saved.success && meta(own, 'title') === 'Mine');
  for (const action of ['openplug_seo_pictures', 'openplug_seo_copy', 'openplug_seo_leave', 'openplug_seo_sitemap']) check(`${action}: not for authors`, (await writer.post(POST, { action })).status === 403);
  check('openplug_seo_copy_step: not for authors', (await writer.post(AJAX, { action: 'openplug_seo_copy_step' })).status === 403);

  // The quick edit of WordPress, right after.
  const quick = (await admin.open('/wp-admin/edit.php')).text;
  const answer = await admin.post(AJAX, { action: 'inline-save', post_type: 'post', post_ID: String(good), _inline_edit: quick.match(/name="_inline_edit" value="(\w+)"/)[1], post_title: 'mine', post_name: 'good-one', _status: 'publish', post_view: 'list', screen: 'edit-post', edit_date: 'false', mm: '01', jj: '01', aa: '2026', hh: '10', mn: '00', ss: '00', post_author: '1', post_password: '' });
  php(`delete_post_meta(${own},'_openplug_seo_title');wp_update_post(array('ID'=>${own},'post_title'=>'mine'));return 1;`);
  check('column: there after the quick edit too', answer.text.includes('openplug-seo-open') && (await state(good)).startsWith('Same title as another'), (await state(good)));
  php(`foreach(array(${good},${none},${own},${draft}) as $i)wp_delete_post($i,true);wp_delete_user(${author},1);return 1;`);

  // A summary for the week, only when there is something to say.
  const weekly = () => php(`return apply_filters('openplug_weekly',array())['openplug-seo'];`);
  post('No words', '');
  checked();
  php(`delete_transient('openplug_seo_counts');return 1;`);
  const week = weekly();
  check('weekly: what can be better', week.lines.some((l) => /can be better/.test(l)) && week.lines.some((l) => /^No description: \d/.test(l)) && week.url.includes('admin.php?page=openplug-seo'), JSON.stringify(week));
}

async function pictures(admin, guest) {
  const file = (name, more = '') => php(`require_once ABSPATH.'wp-admin/includes/image.php';$i=imagecreatetruecolor(40,20);ob_start();imagepng($i);$f=wp_upload_bits('${name}',null,ob_get_clean());$a=wp_insert_attachment(array('post_mime_type'=>'image/png','post_title'=>'${name}'${more}),$f['file']);wp_update_attachment_metadata($a,wp_generate_attachment_metadata($a,$f['file']));return array($a,wp_get_attachment_url($a));`);
  const [one, oneUrl] = file('red-wine-glass.png');
  const [two, twoUrl] = file('IMG_0002.png');
  const [three, threeUrl] = file('three.png', ",'post_excerpt'=>'The caption'");
  const image = (id, src, alt = ' alt=""') => `<!-- wp:image {"id":${id},"sizeSlug":"full"} -->\n<figure class="wp-block-image"><img src="${src}"${alt} class="wp-image-${id}"/></figure>\n<!-- /wp:image -->`;
  const odd = `<!-- wp:html -->\n<script>if (a < b && c) { x = "<img src='no.png'>"; }</script><style>.a>b{}</style>\n<!-- /wp:html -->`;
  const cover = `<!-- wp:cover {"url":"${oneUrl}","id":${one},"dimRatio":50} -->\n<div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-${one}" alt="" src="${oneUrl}" data-object-fit="cover"/><div class="wp-block-cover__inner-container"><!-- wp:paragraph -->\n<p>In &amp; out \\ $1</p>\n<!-- /wp:paragraph --></div></div>\n<!-- /wp:cover -->`;
  const foreign = `<!-- wp:acme/slide {"alt":"","src":"${oneUrl}"} -->\n<div><img src="${oneUrl}" class="wp-image-${one}"></div>\n<!-- /wp:acme/slide -->`;
  const a = post('Page A', [image(one, oneUrl), odd, cover, foreign, image(two, twoUrl, ' alt="Said already"')].join('\n\n'), `'post_type'=>'page'`);
  const b = post('Page B', `<p>Classic <img class="alignleft wp-image-${one}" src='${oneUrl.replace('.png', '-300x200.png')}'> text</p><img src="/other/line.png"><img src="/deco.png" role="presentation">`);
  const c = post('Page C', image(one, 'https://elsewhere.example/another.png')); // The same number, from another site: not that picture.
  const d = post('Page D', 'x');
  php(`set_post_thumbnail(${d},${three});return 1;`);
  checked();
  const name = (id) => `b${String(id).padStart(20, '0')}`;
  const list = async (more = '') => (await admin.open(`${PAGE}&tab=pictures${more}`)).text;
  let page = await list();
  check('pictures: one row for each, with the pages it is on', page.includes(`name="text[${name(one)}]"`) && page.includes('On Page A and 1 other page') && !page.includes(`name="text[${name(two)}]"`) && page.includes('another.png') && page.includes('line.png') && !page.includes('deco.png'), plain(page).slice(300, 900));
  check('pictures: the featured one, with its caption to start from', page.includes(`name="text[${name(three)}]"`) && page.includes('data-idea="The caption"') && page.includes('data-idea="Red wine glass"'), [...page.matchAll(/data-idea="[^"]*"/g)].join());
  const send = async (html, values, browser = admin) => browser.follow(await browser.post(POST, [...form(html, 'openplug_seo_pictures').filter(([k]) => !(k in values)), ...Object.entries(values)]));
  const beforeA = content(a);
  const beforeC = content(c);
  const text = 'Red "wine" & a <b>glass</b> \\ $1 -->';
  let reply = (await send(page, { [`text[${name(one)}]`]: text })).text;
  const clean = 'Red "wine" & a glass \\ $1 -->';
  check('pictures: saved', reply.includes('1 text saved.') && php(`return get_post_meta(${one},'_wp_attachment_image_alt',true);`) === clean, php(`return get_post_meta(${one},'_wp_attachment_image_alt',true);`));
  const afterA = content(a);
  const blocks = (id) => php(`$o=array();foreach(parse_blocks(get_post(${id})->post_content) as $b)if($b['blockName'])$o[$b['blockName']][]=array($b['attrs'],$b['innerHTML']);return $o;`);
  const parsed = blocks(a);
  const alt = (html) => php(`$t=new WP_HTML_Tag_Processor(base64_decode('${b64(html)}'));$t->next_tag('IMG');return $t->get_attribute('alt');`);
  check('pictures: in the page, block by block', alt(parsed['core/image'][0][1]) === clean && alt(parsed['core/image'][1][1]) === 'Said already' && alt(parsed['core/cover'][0][1]) === clean && parsed['core/cover'][0][0].alt === clean && parsed['core/cover'][0][0].dimRatio === 50, JSON.stringify(parsed).slice(0, 600));
  check('pictures: the rest of the page to the letter', afterA.includes(odd) && afterA.includes(foreign) && afterA.includes('<p>In &amp; out \\ $1</p>') && afterA.replace(/ alt="[^"]*"/g, '').replace(/"alt":"[^"]*(?:\\u0022[^"]*)*",/, '') === beforeA.replace(/ alt="[^"]*"/g, ''), afterA);
  check('pictures: the page as it was stays among the revisions', php(`return in_array(base64_decode('${b64(beforeA)}'),wp_list_pluck(wp_get_post_revisions(${a}),'post_content'),true);`));
  check('pictures: in classic content too, small sizes included', alt(content(b)) === clean && content(b).includes('<img src="/other/line.png">'), content(b));
  check('pictures: not another one with the same number', content(c) === beforeC);
  page = await list();
  check('pictures: what is done leaves the list', !page.includes(`name="text[${name(one)}]"`) && page.includes('To change by hand'));
  check('pictures: a block of others is to change by hand', (await list('&view=hand')).includes('Edit Page A'));

  // The featured image, and only decoration.
  const line = page.split('<li ').find((m) => m.includes('line.png')).match(/name="text\[(\w+)\]"/)[1];
  reply = (await send(page, { [`text[${name(three)}]`]: 'A label', [`decoration[${line}]`]: '1' })).text;
  check('pictures: featured and decoration together', reply.includes('1 text saved. 1 picture marked as decoration.') && php(`return get_post_meta(${three},'_wp_attachment_image_alt',true);`) === 'A label' && content(b).includes('src="/other/line.png"') && /<img alt="" src="\/other\/line.png">/.test(content(b)), content(b));
  let deco = await list('&view=decoration');
  check('pictures: decoration has its list', deco.includes('line.png') && !(await list()).includes('line.png'));
  check('pictures: and does not count among what to do', php(`global $wpdb;return $wpdb->get_var("SELECT pictures FROM {$wpdb->prefix}openplug_seo_pages WHERE kind='post' AND object=${b}");`) === '0');
  reply = (await admin.follow(await admin.post(POST, form(deco, 'openplug_seo_pictures').filter(([k]) => !k.startsWith('decoration'))))).text;
  check('pictures: and comes back', reply.includes('1 picture is back') && (await list()).includes('line.png'));

  // Somebody is writing on the page.
  const [four, fourUrl] = file('four.png');
  const e = post('Page E', image(four, fourUrl));
  php(`update_post_meta(${e},'_edit_lock',time().':'.wp_insert_user(array('user_login'=>'busy','user_pass'=>'x','role'=>'editor')));return 1;`);
  reply = (await send(await list(), { [`text[${name(four)}]`]: 'Four' })).text;
  check('pictures: not on a page open in the editor of somebody', reply.includes('1 page was not changed') && content(e) === image(four, fourUrl), plain(reply).slice(200, 500));
  php(`delete_post_meta(${e},'_edit_lock');return 1;`);
  await send(await list(), { [`text[${name(four)}]`]: 'Four' });
  check('pictures: and then yes', alt(content(e)) === 'Four');

  // Who can't write every kind of HTML does not take away the code of others.
  const [five, fiveUrl] = file('five.png');
  const f = post('Page F', `${odd}\n\n${image(five, fiveUrl)}`);
  checked();
  wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-kses.php','<?php define("DISALLOW_UNFILTERED_HTML",true);');`);
  await wait();
  await send(await list(), { [`text[${name(five)}]`]: 'Five' });
  check('pictures: code of others stays', content(f).includes(odd) && alt(content(f).split(odd)[1]) === 'Five', content(f));
  php(`wp_delete_file(WPMU_PLUGIN_DIR.'/openplug-kses.php');return 1;`);
  await wait();

  // A text written in the Media Library, or a new featured image, are seen at once.
  const [six] = file('six.png');
  php(`set_post_thumbnail(${d},${six});return 1;`);
  const seen = (await list()).includes('six.png');
  php(`update_post_meta(${six},'_wp_attachment_image_alt','Six');return 1;`);
  check('pictures: the list follows the Media Library', seen && !(await list()).includes('six.png'), seen);
  check('pictures: a wrong name does nothing', (await admin.follow(await admin.post(POST, [...form(await list(), 'openplug_seo_pictures').filter(([k]) => k !== 'seen[]'), ['seen[]', "b1' OR 1=1"], ["text[b1' OR 1=1]", 'x']]))).text.includes('Nothing was changed'));

  // A job left half done goes on by itself.
  const [seven, sevenUrl] = file('seven.png');
  const g = post('Page G', image(seven, sevenUrl));
  php(`add_option('openplug_seo_pictures_test',array('texts'=>array('${name(seven)}'=>'Seven'),'last'=>0,'user'=>1),'',false);return 1;`);
  wp('eval', `do_action('openplug_seo_pictures');`);
  check('pictures: goes on from cron', alt(content(g)) === 'Seven' && php(`return get_option('openplug_seo_pictures_test');`) === false);
  check('pictures: the visitor sees the text', (await guest.open(php(`return str_replace(home_url(),'',get_permalink(${g}));`))).text.includes('alt="Seven"'));
  php(`require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user(get_user_by('login','busy')->ID);return 1;`);
}
