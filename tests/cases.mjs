// What an independent review found before the release, one check for each. Run by test.mjs.
import { check, form, php, url, wp, wpAsync } from './lib.mjs';

const NS = '\\OpenPlug\\Seo\\';
const PAGE = '/wp-admin/admin.php?page=openplug-seo';
const POST = '/wp-admin/admin-post.php';
const plain = (html) => html.replace(/<(script|style|template)[\s\S]*?<\/\1>/g, ' ').replace(/<[^>]*>/g, ' ').replace(/&#0?39;|&#8217;/g, "'").replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/\s+/g, ' ');
const nap = (ms) => new Promise((done) => setTimeout(done, ms));
const post = (title, html, more = '') => php(`return wp_insert_post(wp_slash(array('post_title'=>'${title}','post_content'=>base64_decode('${Buffer.from(html).toString('base64')}'),'post_status'=>'publish')+array(${more})));`);
const link = (id) => php(`return str_replace(home_url(),'',get_permalink(${id}));`);
const content = (id) => Buffer.from(php(`return base64_encode(get_post(${id})->post_content);`), 'base64').toString();
const set = (values) => php(`${NS}settings()->update(json_decode(base64_decode('${Buffer.from(JSON.stringify(values)).toString('base64')}'),true));return 1;`);
const checked = () => php(`${NS}start_check();${NS}check_pages(30);return 1;`);
const need = `$f=WP_PLUGIN_DIR.'/openplug-seo/includes/';require_once $f.'import.php';require_once $f.'copy.php';`;
const copied = (from) => php(`${need}${NS}start_copy('${from}',false);${NS}run_copy(30);return get_option('openplug_seo_copy');`);

export async function cases(admin, guest, { read }) {
  php(`delete_option('openplug_seo');delete_option('openplug_seo_copy');update_option('blogdescription','Tagline');update_option('show_on_front','posts');return 1;`);
  await shown(admin, guest, read);
  await copy(admin, read);
  await steps(admin, read);
  await texts(admin);
}

const hidden = (p) => /noindex/.test(p.robots);

/** A page can be shown even if all the others of its kind are hidden. */
async function shown(admin, guest, read) {
  const one = post('Kept in Google', 'x', `'post_type'=>'page','tags_input'=>array('Kept')`);
  const two = post('Left out', 'x', `'post_type'=>'page'`);
  const three = post('Hidden by hand', 'x', `'post_type'=>'page'`);
  const tag = php(`$i=wp_insert_post(array('post_title'=>'Tagged','post_content'=>'x','post_status'=>'publish','tags_input'=>array('Kept','Other')));return array(get_term_by('name','Kept','post_tag')->term_id,get_term_by('name','Other','post_tag')->term_id);`);
  const tagLink = (n) => php(`return str_replace(home_url(),'',get_term_link(${tag[n]}));`);
  set({ noindex_types: ['page'], noindex_taxes: ['post_format', 'post_tag'] });
  php(`update_post_meta(${three},'_openplug_seo_noindex','1');return 1;`);

  // The window of the list.
  const list = (await admin.open('/wp-admin/edit.php?post_type=page')).text;
  const key = list.match(/id="openplug-seo-window"[^>]*data-nonce="(\w+)"/)[1];
  const ask = async (action, fields) => JSON.parse((await admin.post('/wp-admin/admin-ajax.php', { action, _ajax_nonce: key, ...fields })).text);
  let page = await ask('openplug_seo_read', { post: one });
  check('shown: the window offers it when the kind is hidden', page.data.preview.choices?.length === 3 && /hidden/.test(page.data.preview.choices[0].label), JSON.stringify(page.data.preview.choices));
  let saved = await ask('openplug_seo_write', { post: one, 'fields[noindex]': 'shown', 'was[noindex]': page.data.was.noindex });
  check('shown: saved from the window, and no longer "Hidden"', saved.success && !plain(saved.data.cell).trim().startsWith('Hidden'), JSON.stringify(saved));
  check('shown: the page is, the others are not', !hidden(await read(link(one))) && hidden(await read(link(two))) && hidden(await read(link(three))));
  const map = async (what) => (await guest.open(`/wp-sitemap-${what}-1.xml`)).text;
  let pages = await map('posts-page');
  check('shown: in the sitemap, alone', pages.includes(`${link(one)}<`) && !pages.includes(`${link(two)}<`) && !pages.includes(`${link(three)}<`) && (await guest.open('/wp-sitemap.xml')).text.includes('posts-page'), pages.slice(-300));

  // A tag, from its own page.
  const edit = `/wp-admin/term.php?taxonomy=post_tag&tag_ID=${tag[0]}&post_type=post`;
  let fields = form((await admin.open(edit)).text, 'openplug_seo_nonce');
  check('shown: a tag has the choice too', fields.some(([k, v]) => k === 'openplug_seo[noindex]' && v === ''), JSON.stringify(fields.map(([k]) => k)));
  await admin.post('/wp-admin/edit-tags.php', [...fields.filter(([k]) => k !== 'openplug_seo[noindex]'), ['openplug_seo[noindex]', 'shown']]);
  check('shown: the tag is, the other is not', !hidden(await read(tagLink(0))) && hidden(await read(tagLink(1))));
  const tags = await map('taxonomies-post_tag');
  check('shown: the tag in the sitemap, alone', tags.includes(`${tagLink(0)}<`) && !tags.includes(`${tagLink(1)}<`), tags.slice(-300));

  // The classic editor and the block editor.
  const classic = (await admin.open(`/wp-admin/post.php?post=${one}&action=edit&classic=1`)).text;
  check('shown: the classic editor keeps it', form(classic, 'openplug_seo_nonce').some(([k, v]) => k === 'openplug_seo[noindex]' && v === 'shown'));
  const byHand = (await admin.open(`/wp-admin/post.php?post=${three}&action=edit&classic=1`)).text;
  check('shown: what is hidden by hand stays so', form(byHand, 'openplug_seo_nonce').some(([k, v]) => k === 'openplug_seo[noindex]' && v === '1'));
  checked();
  check('shown: the check says the same', php(`global $wpdb;return $wpdb->get_col("SELECT hidden FROM {$wpdb->prefix}openplug_seo_pages WHERE kind='post' AND object IN (${one},${two},${three}) ORDER BY object");`).join() === '0,1,1');

  // The kind is shown again: nobody is lost from the sitemap.
  set({ noindex_types: [], noindex_taxes: ['post_format'] });
  pages = await map('posts-page');
  check('shown: with the kind shown again, all but the one hidden by hand', pages.includes(`${link(one)}<`) && pages.includes(`${link(two)}<`) && !pages.includes(`${link(three)}<`), pages.slice(-400));
  check('shown: tags too', (await map('taxonomies-post_tag')).includes(`${tagLink(0)}<`) && (await map('taxonomies-post_tag')).includes(`${tagLink(1)}<`));
  check('shown: elsewhere there is only the box', /type="checkbox"[^>]*name="openplug_seo\[noindex\]"/.test((await admin.open(`/wp-admin/post.php?post=${two}&action=edit&classic=1`)).text));
  php(`foreach(array(${one},${two},${three}) as $i)wp_delete_post($i,true);wp_delete_term(${tag[0]},'post_tag');wp_delete_term(${tag[1]},'post_tag');return 1;`);
}

/** The copy from another plugin: what used to change in silence. */
async function copy(admin, read) {
  const reset = () => php(`foreach(array('openplug_seo','openplug_seo_copy','wpseo_titles','rank-math-options-titles','autodescription-site-settings','slim_seo') as $o)delete_option($o);global $wpdb;$wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key REGEXP '^(_yoast|rank_math|_genesis|slim_seo|_openplug_seo)'");$wpdb->query("DELETE FROM $wpdb->termmeta WHERE meta_key REGEXP '^(rank_math|_openplug_seo)'");wp_cache_flush();update_option('show_on_front','posts');return 1;`);
  reset();
  const ids = [1, 2, 3].map((n) => post(`Copied ${n}`, 'We make wines in Verona since 1950.', `'post_type'=>'page'`));
  // Shown on purpose, in the words of each.
  for (const [from, setup, value] of [
    ['yoast', `update_option('wpseo_titles',array('noindex-page'=>true));`, `update_post_meta(${ids[0]},'_yoast_wpseo_meta-robots-noindex','2');`],
    ['rankmath', `update_option('rank-math-options-titles',array('pt_page_custom_robots'=>'on','pt_page_robots'=>array('noindex')));`, `update_post_meta(${ids[0]},'rank_math_robots',array('index'));`],
    ['framework', `update_option('autodescription-site-settings',array('noindex_post_types'=>array('page'=>1)));`, `update_post_meta(${ids[0]},'_genesis_noindex','-1');`],
  ]) {
    php(`${setup}${value}return 1;`);
    copied(from);
    check(`copy, ${from}: shown on purpose stays shown`, !hidden(await read(link(ids[0]))) && hidden(await read(link(ids[1]))));
    reset();
  }
  // Where the kind is not hidden there, nothing is written: the page follows the settings, whatever they become.
  php(`update_option('rank-math-options-titles',array('title_separator'=>'|'));update_post_meta(${ids[0]},'rank_math_robots',array('index'));${NS}settings()->update(array('noindex_types'=>array('page')));return 1;`);
  copied('rankmath');
  check('copy: what was hidden here by hand stays hidden', hidden(await read(link(ids[0]))));
  reset();

  // A page chosen as home, without words of its own, and no tagline.
  php(`update_option('blogdescription','');update_option('show_on_front','page');update_option('page_on_front',${ids[1]});update_option('page_for_posts',${ids[2]});return 1;`);
  for (const [from, setup] of [['framework', `update_option('autodescription-site-settings',array('title_separator'=>'pipe'));`], ['slim', `update_option('slim_seo',array('page'=>array('title'=>'{{ post.title }} P {{ sep }} {{ site.title }}')));`]]) {
    php(`${setup}return 1;`);
    copied(from);
    const home = await read('/');
    check(`copy, ${from}: the home page keeps its description`, home.meta('description') === 'We make wines in Verona since 1950.', home.meta('description'));
    if (from === 'slim') check('copy, slim: the page of the posts keeps its title', (await read(link(ids[2]))).title.startsWith('Copied 3 P '), (await read(link(ids[2]))).title);
    php(`foreach(array('autodescription-site-settings','slim_seo','openplug_seo','openplug_seo_copy') as $o)delete_option($o);delete_post_meta(${ids[2]},'_openplug_seo_title');return 1;`);
  }
  php(`update_option('wpseo_titles',array('separator'=>'sc-pipe','title-page'=>'%%title%% P %%sep%% %%sitename%%','title-post'=>'%%title%% %%cf_x%% %%sep%% %%sitename%%'));return 1;`);
  copied('yoast');
  check('copy: the page of the posts follows the pattern of the pages', /^Copied 3 P \| /.test((await read(link(ids[2]))).title), (await read(link(ids[2]))).title);
  reset();
  php(`update_option('blogdescription','Tagline');return 1;`);

  // Some plugins take away the addresses of the sitemap, and leave without putting them back.
  php(`$r=get_option('rewrite_rules');foreach(array_keys($r) as $k){if(0===strpos($k,'^wp-sitemap'))unset($r[$k]);}update_option('rewrite_rules',$r);return 1;`);
  const found = async () => (await admin.open('/wp-sitemap.xml')).status;
  const lost = await found();
  await admin.open('/wp-admin/index.php');
  check('sitemap: found again after a plugin that took it away', lost === 404 && await found() === 200, lost);

  // All the categories of a post, and what is left behind, by name.
  const cats = post('Two cats', 'x', `'post_category'=>array_map(function($n){return wp_insert_term($n,'category')['term_id'];},array('Alfa','Beta'))`);
  php(`update_option('wpseo_titles',array('separator'=>'sc-pipe','title-post'=>'%%title%% %%cf_x%% %%sep%% %%sitename%%'));update_post_meta(${cats},'_yoast_wpseo_title','%%title%% in %%category%% %%cf_y%% %%sep%% %%sitename%%');update_post_meta(${cats},'_yoast_wpseo_primary_category','3');update_post_meta(${cats},'_yoast_wpseo_twitter-title','Only X');return 1;`);
  copied('yoast');
  const site = php(`return get_option('blogname');`);
  check('copy: every category of a post', (await read(link(cats))).title === `Two cats in Alfa, Beta | ${site}`, (await read(link(cats))).title);
  check('copy: only the first, where theirs did so', php(`${need}return array(${NS}convert_placeholders('%category% %categories%'),${NS}convert_placeholders('%%primary_category%% %%category%%'),${NS}convert_placeholders('%%post_category%%'),${NS}convert_placeholders('#category #categories',true));`).join('|') === '{category} {categories}|{category} {categories}|{category}|{category} {categories}');
  const html = (await admin.open(`${PAGE}&tab=overview&copy=1`)).text;
  const screen = plain(html);
  check('copy: the pages left behind, by name', new RegExp(`a text only for X[\\s\\S]*?<details[\\s\\S]*?href="[^"]*post=${cats}[^"]*"[^>]*>Two cats<`).test(html), screen.slice(300, 1500));
  check('copy: how it is now, without codes', screen.includes(`Two cats in Alfa, Beta | ${site}`) && !/\{(title|sep|site|categories)\}/.test(screen), screen.slice(300, 1800));
  php(`foreach(array(${[...ids, cats].join()}) as $i)wp_delete_post($i,true);return 1;`);
  reset();
}

/** The first steps end with what is true. */
async function steps(admin) {
  const finish = async (change = {}) => {
    const { text } = await admin.open(`${PAGE}&setup=home`);
    return plain((await admin.follow(await admin.post(POST, [...form(text, 'openplug-seo-setup').filter(([k]) => !(k in change)), ...Object.entries(change)]))).text);
  };
  php(`update_option('openplug_seo',array('_setup'=>'home'));update_option('blogdescription','');return 1;`);
  checked();
  let page = await finish();
  check('steps: never says what is not true', !page.includes('Every page now has') && page.includes('Done.'), page.slice(0, 500));
  check('steps: the home page without a description comes first, with its field', page.includes('Your home page has no description') && /href="[^"]*tab=settings#openplug-home-description"/.test((await admin.open(PAGE)).text), page.slice(0, 700));
  set({ home_description: 'Wines from Verona' });
  check('steps: and goes away once written', !(await admin.open(PAGE)).text.includes('Your home page has no description'));
  // With another plugin still active.
  wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-other.php','<?php define("WPSEO_VERSION","1");');`);
  await nap(2100);
  php(`update_option('openplug_seo',array('_setup'=>'home'));return 1;`);
  page = await finish();
  check('steps: with another plugin active, says that one thing is left', page.includes('One thing left') && !page.includes('Every page now has'), page.slice(0, 500));

  // One that has nothing to copy. New sites keep silent; those that had both go on, and are told.
  const both = post('Both of them', 'Words here');
  const canonicals = async () => (await admin.open(link(both))).text.match(/rel="canonical"/g)?.length ?? 0;
  wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-other.php','<?php define("SURERANK_VERSION","1");add_action("wp_head",function(){echo "<link rel=\\"canonical\\" href=\\"https://other.example/\\">";},1);remove_action("wp_head","rel_canonical");');`);
  await nap(2100);
  php(`update_option('openplug_seo',array('_setup'=>'done'));return 1;`);
  let own = (await admin.open(PAGE)).text;
  check('one more SEO plugin: ours keeps silent, and says it', await canonicals() === 1 && own.includes('Another SEO plugin is active') && own.includes('plugins.php">Open the Plugins page') && !own.includes('Copy its texts'), await canonicals());
  php(`delete_option('openplug_seo');return 1;`);
  own = (await admin.open(PAGE)).text;
  check('one more SEO plugin: a site from before goes on as it was, and is told', await canonicals() === 2 && own.includes('Two SEO plugins write on your pages') && own.includes('plugins.php">Open the Plugins page'), await canonicals());
  php(`wp_delete_file(WPMU_PLUGIN_DIR.'/openplug-other.php');wp_delete_post(${both},true);update_option('blogdescription','Tagline');return 1;`);
  await nap(2100);
}

/** The texts of the pictures. */
async function texts(admin) {
  const key = (src) => php(`return ${NS}picture_key(0,'${src}');`);
  const save = async (values) => {
    const page = (await admin.open(`${PAGE}&tab=pictures`)).text;
    return plain((await admin.follow(await admin.post(POST, [['action', 'openplug_seo_pictures'], ['_wpnonce', page.match(/openplug-seo-pictures[\s\S]*?name="_wpnonce" value="([^"]+)"/)[1]], ['view', ''], ...Object.entries(values).flatMap(([k, v]) => [['seen[]', k], [`text[${k}]`, v]])]))).text);
  };

  // Loaded late: the picture is not the empty one that holds its place.
  const empty = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
  const cat = post('Cat', `<img src="${empty}" data-src="/cat.jpg"><img src="${empty}">`);
  const dog = post('Dog', `<img src="${empty}" data-lazy-src="/dog.jpg">`);
  // In the settings of a shortcode, and between two of its parts.
  const short = post('Short', `[box image="<img src=/z.jpg>" size='2'] and [frame id="1"]<img src="/inside.jpg">[/frame] [see <img src="/said.jpg">]`);
  checked();
  const list = (await admin.open(`${PAGE}&tab=pictures`)).text;
  check('pictures: loaded late, each is its own', list.includes('cat.jpg') && list.includes('dog.jpg') && !list.includes('R0lGOD'), plain(list).slice(300, 900));
  check('pictures: says what it does not read', /synced patterns/.test(list));
  await save({ [key('/cat.jpg')]: 'A cat', [key('/z.jpg')]: "It's a box", [key('/inside.jpg')]: 'Inside' });
  check('pictures: the text goes only on the right one', (content(cat).match(/alt="A cat"/g) ?? []).length === 1 && !content(dog).includes('alt='), content(cat) + content(dog));
  check('pictures: the settings of a shortcode are left alone', content(short) === `[box image="<img src=/z.jpg>" size='2'] and [frame id="1"]<img alt="Inside" src="/inside.jpg">[/frame] [see <img src="/said.jpg">]`, content(short));
  check('pictures: and are to change by hand', (await admin.open(`${PAGE}&tab=pictures&view=hand`)).text.includes('z.jpg'));
  php(`foreach(array(${cat},${dog},${short}) as $i)wp_delete_post($i,true);return 1;`);

  // A second save while the first is on its way to many pages.
  wp('config', 'set', 'DISABLE_WP_CRON', 'true', '--raw');
  wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-slow.php','<?php add_action("save_post",function(){usleep(60000);});');`);
  php(`global $wpdb;$i=(int)$wpdb->get_var("SELECT MAX(ID) FROM $wpdb->posts");$p=array();for($n=1;$n<=260;$n++){$k=$i+$n;$p[]="($k,1,'publish','post','Many $n','<p>Words $n</p><img src=\\"/shared-one.jpg\\"><img src=\\"/shared-two.jpg\\">',0,'','','','','many-$n','2026-01-01 10:00:00','2026-01-01 10:00:00','2026-01-01 10:00:00','2026-01-01 10:00:00')";}$wpdb->query("INSERT INTO $wpdb->posts (ID,post_author,post_status,post_type,post_title,post_content,post_parent,post_excerpt,to_ping,pinged,post_content_filtered,post_name,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ".implode(',',$p));wp_cache_flush();return 1;`);
  await nap(2100);
  checked();
  const [one, two] = [key('/shared-one.jpg'), key('/shared-two.jpg')];
  const on = () => php(`global $wpdb;$c=function($t)use($wpdb){return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type='post' AND post_content LIKE '%$t%'");};return array($c('First text'),$c('Second text'),(bool)wp_next_scheduled('openplug_seo_pictures'));`);
  const first = await save({ [one]: 'First text' });
  check('pictures: many pages go on in the background', first.includes('goes on by itself') && on()[2] === true, on().join());
  php(`wp_clear_scheduled_hook('openplug_seo_pictures');return 1;`);
  const work = wpAsync('eval', `do_action('openplug_seo_pictures');`);
  for (let i = 0, was = on()[0]; i < 40 && on()[0] === was; i++) await nap(100);
  const answer = await save({ [two]: 'Second text' });
  const state = on();
  check('pictures: the second is saved while the first is on its way', answer.includes('1 text saved.') && state[0] < 260 && state[2] === true, [answer.match(/1 text saved[^.]*\.[^.]*\./)?.[0], state].join(' | '));
  await work;
  for (let i = 0; i < 8 && (on()[0] < 260 || on()[1] < 260) && on()[2]; i++) { php(`wp_clear_scheduled_hook('openplug_seo_pictures');return 1;`); wp('eval', `do_action('openplug_seo_pictures');`); }
  check('pictures: both texts reach every page', on().slice(0, 2).join() === '260,260', on().join());
  check('pictures: nothing is left waiting', php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE 'openplug\\\\_seo\\\\_pictures%'");`) === 0 && !(await admin.open(`${PAGE}&tab=pictures`)).text.includes('being put on the pages'));
  wp('config', 'delete', 'DISABLE_WP_CRON');
  php(`wp_delete_file(WPMU_PLUGIN_DIR.'/openplug-slow.php');global $wpdb;$wpdb->query("DELETE FROM $wpdb->posts WHERE post_title LIKE 'Many %'");wp_cache_flush();return 1;`);
  await nap(2100);
}
