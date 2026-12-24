import { Browser, check, finish, form, php, settingsPages, suite, uninstall, url, wp } from './lib.mjs';
import { more as firstRound } from './more.mjs';
import { cases } from './cases.mjs';
import { deep } from './deep.mjs';
import { browser } from './browser.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-seo';
const admin = new Browser();
const guest = new Browser();
await admin.login();
// Content types, a shop page in the way of WooCommerce, and the classic editor when the address asks for it.
wp('eval', `$f=WPMU_PLUGIN_DIR.'/openplug-test.php';wp_mkdir_p(WPMU_PLUGIN_DIR);file_put_contents($f,(file_exists($f)?'':'<?php')."\nadd_action('init',function(){register_post_type('book',array('public'=>true,'label'=>'Books','has_archive'=>true));register_post_type('product',array('public'=>true,'label'=>'Products','has_archive'=>'shop-page'));});function wc_get_page_id(\\$p){return (int)get_option('test_shop');}add_filter('use_block_editor_for_post',function(\\$on){return \\$on&&!isset(\\$_GET['classic']);});\n",FILE_APPEND);`);
await new Promise((done) => setTimeout(done, 2100)); // PHP keeps the old files for two seconds.
await settingsPages(admin, PAGE, 'openplug_seo');
await suite(admin, 'openplug-seo');
// The copy from another plugin, up to the end.
const copyFrom = async (from) => {
  const page = (await admin.open(`${PAGE}&tab=overview&copy=1&again=1`)).text;
  return admin.follow(await admin.post('/wp-admin/admin-post.php', form(page, 'openplug_seo_copy').map(([k, v]) => [k, k === 'from' ? from : v])));
};
wp('option', 'update', 'blogname', 'Test site');
wp('option', 'update', 'blogdescription', 'Wines & "hills"');
const decode = (s) => s?.replace(/&#0?39;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&#038;|&amp;/g, '&');
const read = async (target) => {
  const r = await guest.open(target);
  const meta = (n) => decode(r.text.match(new RegExp(`<meta (?:name|property)="${n}" content="([^"]*)"`))?.[1]);
  const ld = r.text.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)?.[1];
  return { ...r, meta, title: decode(r.text.match(/<title>([\s\S]*?)<\/title>/)?.[1]), canonical: decode(r.text.match(/<link rel="canonical" href="([^"]*)"/)?.[1]), canonicals: (r.text.match(/rel="canonical"/g) ?? []).length, robots: r.text.match(/<meta name='robots' content='([^']*)'/)?.[1] ?? '', graph: ld ? JSON.parse(ld)['@graph'] : null };
};
const home = await read('/');
check('home', home.title === 'Test site - Wines & "hills"' && home.meta('description') === 'Wines & "hills"' && home.canonical === `${url}/`, [home.title, home.meta('description'), home.canonical].join(' | '));
const make = (o) => php(`$i=wp_insert_post(wp_slash(json_decode('${JSON.stringify(o).replaceAll('\\', '\\\\').replaceAll("'", "\\'")}',true)+['post_status'=>'publish']));return [$i,str_replace(home_url(),'',get_permalink($i))];`);
const long = 'Word '.repeat(60);
const [id, link] = make({ post_title: `It's </script><b>"new"</b>`, post_content: `<!-- wp:paragraph --><p>${long}</p><!-- /wp:paragraph -->` });
let p = await read(link);
check('automatic title', p.title === 'It’s “new” - Test site' && p.graph.find((g) => g['@type'] === 'Article')?.headline === 'It’s “new”', p.title);
check('automatic description fits', php(`return OpenPlug\\Seo\\text_width(OpenPlug\\Seo\\shorten(str_repeat('WWWW mmm ',40)),14);`) <= 960 && php(`return OpenPlug\\Seo\\text_width(OpenPlug\\Seo\\shorten(str_repeat('東京',90)),14);`) <= 960);
check('automatic description', p.meta('description').length <= 160 && p.meta('description').endsWith('Word…'), p.meta('description'));
check('one canonical', p.canonicals === 1 && p.canonical === url + link, p.canonical);
check('social', p.meta('og:type') === 'article' && p.meta('og:title') === p.title && p.meta('twitter:card') === 'summary', p.meta('og:title'));
check('structured data', ['Article', 'BreadcrumbList', 'WebPage', 'WebSite', 'Organization'].every((t) => p.graph?.some((g) => [].concat(g['@type']).includes(t))), JSON.stringify(p.graph?.map((g) => g['@type'])));

// Fields of a post, sent as the editor does.
const editor = (await admin.open(`/wp-admin/post.php?post=${id}&action=edit&classic=1`)).text;
check('box in the editor', editor.includes('openplug_seo'));
const names = [...editor.matchAll(/<(?:input|textarea)[^>]*name="(openplug_seo[^"]*)"[^>]*>/g)].map((m) => m[1]);
const field = (k) => names.find((n) => n.includes(k));
const nonce = editor.match(/name="(openplug_seo[^"]*nonce[^"]*)" value="(\w+)"/);
const post = (await admin.open('/wp-admin/edit.php')).text; // Warm session.
const save = async (values) => admin.post('/wp-admin/post.php', {
  action: 'editpost', post_ID: String(id), post_type: 'post', post_status: 'publish',
  _wpnonce: php(`return 1;`) && (editor.match(/name="_wpnonce" value="(\w+)"/)?.[1] ?? ''),
  ...(nonce ? { [nonce[1]]: nonce[2] } : {}),
  ...Object.fromEntries(Object.entries(values).map(([k, v]) => [field(k), v])),
});
check('fields there', ['title', 'description', 'noindex', 'canonical', 'image'].every(field), names);
const saved = await save({ title: `My "title" {sep} {site}`, description: "An author's words \\ ok", noindex: '1', canonical: 'https://example.com/x?a=1&b=2', image: 'https://example.com/i.jpg' });
p = await read(link);
check('own values', p.title === 'My "title" - Test site' && p.meta('description') === "An author's words \\ ok" && p.canonical === 'https://example.com/x?a=1&b=2' && p.meta('og:image') === 'https://example.com/i.jpg', [saved.status, p.title, p.meta('description'), p.canonical].join(' | '));
check('hidden', /noindex/.test(p.robots), p.robots);
const map = async (n) => (await guest.open(`/wp-sitemap-posts-${n}-1.xml`)).text;
check('hidden post not in the sitemap', !(await map('post')).includes(link) && (await map('post')).includes('/hello-world/'));
check('authors not in the sitemap', !(await guest.open('/wp-sitemap.xml')).text.includes('users'));
check('author pages hidden', /noindex/.test((await read('/author/admin/')).robots));
check('search has no canonical', (await read('/?s=x')).canonical === undefined);
check('page 2', (await read('/category/uncategorized/')).canonical === `${url}/category/uncategorized/`);

await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { noindex_types: ['page'], robots: 'User-agent: X\nDisallow: /', google: '<meta name="google-site-verification" content="abc123">' });
check('pages hidden', /noindex/.test((await read('/sample-page/')).robots) && !(await guest.open('/wp-sitemap.xml')).text.includes('posts-page'));
check('robots.txt', (await guest.open('/robots.txt')).text.includes('User-agent: X\nDisallow: /'), (await guest.open('/robots.txt')).text);
check('verification accepts the whole tag', (await read('/')).meta('google-site-verification') === 'abc123', (await read('/')).meta('google-site-verification'));
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { entity: 'LocalBusiness', name: "Bear's Diner", city: 'Verona', phone: '+39 045 1' });
const business = (await read('/')).graph?.find((g) => g['@type'] === 'LocalBusiness');
check('local business', business?.name === "Bear's Diner" && business.address.addressLocality === 'Verona', JSON.stringify(business));

const [other, otherLink] = make({ post_title: 'From before', post_content: 'x' });
php(`update_post_meta(${other},'_yoast_wpseo_title','%%title%% %%sep%% My %%sitename%%');update_post_meta(${other},'_yoast_wpseo_metadesc','Old words');update_post_meta(${other},'_yoast_wpseo_meta-robots-noindex','1');return 1;`);
const done = await copyFrom('yoast');
p = await read(otherLink);
check('import finds the data by itself', p.title === 'From before - My Test site' && p.meta('description') === 'Old words' && /noindex/.test(p.robots), [done.text.match(/<div[^>]*notice[\s\S]{0,200}/)?.[0], p.title, p.robots].join(' | '));
const [second, secondLink] = make({ post_title: 'Second', post_content: 'x' });
php(`update_post_meta(${second},'rank_math_title','%title% %sep% Two');update_post_meta(${second},'rank_math_robots',array('noindex'));update_post_meta(${other},'rank_math_title','Not this');return 1;`);
await copyFrom('rankmath');
const two = await read(secondLink);
check('import reads the other format, and keeps what is there', two.title === 'Second - Two' && /noindex/.test(two.robots) && (await read(otherLink)).title === 'From before - My Test site', [two.title, two.robots].join(' | '));
wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/y.php',"<?php define('WPSEO_VERSION','1');");`.replace('file_put', 'wp_mkdir_p(WPMU_PLUGIN_DIR);file_put'));
check('stands down for another plugin', (await read(otherLink)).title !== 'From before - My Test site' && /Another SEO plugin is active/.test((await admin.open(PAGE)).text));
wp('eval', `wp_delete_file(WPMU_PLUGIN_DIR.'/y.php');`);

// Lists of content, with a shop in the way of WooCommerce: a page shown as the archive of the products.
const [shop] = make({ post_title: 'Our shop', post_name: 'shop-page', post_type: 'page', post_content: 'What we sell' });
wp('option', 'update', 'test_shop', String(shop));
const [bottle, bottleLink] = make({ post_title: 'Bottle', post_type: 'product', post_content: 'Red' });
make({ post_title: 'Novel', post_type: 'book', post_content: 'x' });
php(`flush_rewrite_rules();return 1;`);
p = await read('/shop-page/');
check('shop: automatic texts', p.title === 'Our shop - Test site' && p.meta('description') === 'What we sell' && p.canonical === `${url}/shop-page/`, [p.status, p.title, p.meta('description'), p.canonical].join(' | '));
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { title_archive_product: 'Buy {title}', title_archive_book: 'All our {title}', description_archive_book: 'Every book', title_author: 'By {title}' });
check('pattern of a list', (await read('/shop-page/')).title === 'Buy Our shop' && (await read('/book/')).title === 'All our Books' && (await read('/book/')).meta('description') === 'Every book', [(await read('/shop-page/')).title, (await read('/book/')).title].join(' | '));
check('pattern of the authors', (await read('/author/admin/')).title === 'By admin', (await read('/author/admin/')).title);
php(`foreach(array('title'=>'Shop by hand','description'=>'My shop','noindex'=>'1') as $k=>$v)update_post_meta(${shop},'_openplug_seo_'.$k,$v);return 1;`);
p = await read('/shop-page/');
check('shop: the fields of its page count', p.title === 'Shop by hand' && p.meta('description') === 'My shop' && /noindex/.test(p.robots), [p.title, p.robots].join(' | '));
check('shop: not for a search', (await read('/?s=Bottle&post_type=product')).title.startsWith('Search results'), (await read('/?s=Bottle&post_type=product')).title);
check('shop: name in the breadcrumbs', (await read(bottleLink)).graph.find((g) => g['@type'] === 'BreadcrumbList')?.itemListElement[1]?.name === 'Our shop');

// An address elsewhere leaves the sitemap; its own address does not.
php(`update_post_meta(${bottle},'_openplug_seo_canonical','https://example.com/bottle');return 1;`);
const gone = !(await map('product')).includes(bottleLink);
php(`update_post_meta(${bottle},'_openplug_seo_canonical',str_replace('http:','https:',get_permalink(${bottle})));return 1;`);
check('canonical elsewhere is not in the sitemap', gone && (await map('product')).includes(bottleLink), gone);

// Social texts and pictures of the Media Library.
const picture = php(`require_once ABSPATH.'wp-admin/includes/image.php';$i=imagecreatetruecolor(40,20);ob_start();imagepng($i);$f=wp_upload_bits('seo-test.png',null,ob_get_clean());$a=wp_insert_attachment(array('post_mime_type'=>'image/png','post_title'=>'t'),$f['file']);wp_update_attachment_metadata($a,wp_generate_attachment_metadata($a,$f['file']));update_post_meta($a,'_wp_attachment_image_alt','A black box');return wp_get_attachment_url($a);`);
await save({ title: 'For search', description: 'D', social_title: 'For friends {sep} {site}', social_description: 'Look "here"', image: picture });
p = await read(link);
check('social texts', p.title === 'For search' && p.meta('og:title') === 'For friends - Test site' && p.meta('og:description') === 'Look "here"' && p.meta('description') === 'D', [p.meta('og:title'), p.meta('og:description')].join(' | '));
check('size and text of the picture', p.meta('og:image') === picture && p.meta('og:image:width') === '40' && p.meta('og:image:alt') === 'A black box', [p.meta('og:image'), p.meta('og:image:width')].join(' | '));
check('fields left out of the form stay', p.canonical === 'https://example.com/x?a=1&b=2', p.canonical);
await save({ title: '', social_title: '', social_description: '', image: '', canonical: '' });
p = await read(link);
check('emptied fields leave', p.canonical === url + link && p.meta('og:image') === undefined && p.meta('og:title') === p.title, [p.canonical, p.meta('og:image')].join(' | '));
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { image: picture });
check('default picture', (await read('/')).meta('og:image:width') === '40', (await read('/')).meta('og:image:width'));
php(`foreach(array('book','product') as $t)foreach(get_posts(array('post_type'=>$t,'numberposts'=>-1)) as $q)wp_delete_post($q->ID,true);wp_delete_attachment(attachment_url_to_postid('${picture}'),true);return 1;`);

// Preview and pictures in the editor.
const screens = { post: (await admin.open(`/wp-admin/post.php?post=${other}&action=edit&classic=1`)).text, term: (await admin.open('/wp-admin/term.php?taxonomy=category&tag_ID=1')).text };
const preview = JSON.parse(decode(screens.post.match(/data-openplug-seo="([^"]*)"/)[1]));
check('preview knows the page', preview.patterns.title === '{title} {sep} {site}' && preview.values['{site}'] === 'Test site' && preview.url === url + otherLink && preview.text === 'x', JSON.stringify(preview));
check('script in the editor and for terms', Object.values(screens).every((text) => text.includes('openplug-seo/includes/editor.js') && text.includes('openplug-seo/includes/preview.js') && text.includes('data-preview="search"') && text.includes('data-preview="social"')));
check('every id is used once', Object.values(screens).every((text) => { const ids = [...text.matchAll(/\sid=["'](openplug-seo[^"']*)["']/g)].map((m) => m[1]); return ids.length > 7 && new Set(ids).size === ids.length; }));
check('nowhere else', !(await admin.open('/wp-admin/edit.php')).text.includes('includes/editor.js'));

// Terms, settings and the data of the other plugins.
const old = php(`global $wpdb;
  $t=function($n){return wp_insert_term($n,'category')['term_id'];};$q=function($n){return wp_insert_post(array('post_title'=>$n,'post_content'=>'x','post_status'=>'publish'));};
  $r=array('a'=>$t('Term A'),'b'=>$t('Term B'),'c'=>$t('Term C'),'d'=>$q('Post D'),'e'=>$q('Post E'),'f'=>$q('Post F'),'g'=>$q('Post G'));
  update_option('wpseo_taxonomy_meta',array('category'=>array($r['a']=>array('wpseo_title'=>'%%term_title%% %%page%% %%sep%% A','wpseo_noindex'=>'noindex','wpseo_opengraph-title'=>'Social A'))));
  update_term_meta($r['b'],'rank_math_title','%term% %page% %sep% B');
  update_term_meta($r['c'],'autodescription-term-settings',array('doctitle'=>'Only C','title_no_blog_name'=>1,'noindex'=>-1));
  update_post_meta($r['d'],'_seopress_titles_title','%%post_title%% %%sep%% D');update_post_meta($r['d'],'_seopress_robots_index','yes');
  update_post_meta($r['e'],'_genesis_title','Title E');update_post_meta($r['e'],'_social_image_url','javascript:alert(1)');
  update_post_meta($r['f'],'slim_seo',array('title'=>'{{ post.title }} {{ page }} {{ sep }} F','description'=>'<b>Words</b> F','facebook_image'=>array('x')));
  $wpdb->query("CREATE TABLE {$wpdb->prefix}aioseo_posts (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, post_id bigint, title text, description text, robots_default tinyint, robots_noindex tinyint)");
  $wpdb->insert($wpdb->prefix.'aioseo_posts',array('post_id'=>$r['g'],'title'=>'#post_title #separator_sa G','description'=>'We are #1 #madeinitaly','robots_default'=>1,'robots_noindex'=>1));
  update_option('wpseo_titles',array('separator'=>'sc-pipe','title-post'=>'%%title%% %%page%% %%sep%% News %%sep%% %%sitename%%','title-page'=>'%%title%% %%page%% %%sep%% %%sitename%%','title-author-wpseo'=>'Not this','noindex-tax-post_tag'=>true,'noindex-archive-wpseo'=>false,'company_or_person'=>'company','company_name'=>'Not this','company_logo'=>array('broken')));
  update_option('wpseo_social',array('facebook_site'=>'https://facebook.com/x','other_social_urls'=>array('https://x.org/y')));
  update_option('rank-math-options-titles',array('email'=>'a@example.com','local_address'=>array('streetAddress'=>'Main street 1'),'pt_page_title'=>'%title% %sep% Pages'));
  $r['links']=array_map(function($k)use($r){return str_replace(home_url(),'',in_array($k,array('a','b','c'))?get_term_link($r[$k]):get_permalink($r[$k]));},array('a','b','c','d','e','f','g'));return $r;`);
const copied = [];
for (const from of ['yoast', 'rankmath', 'seopress', 'framework', 'slim', 'aioseo']) copied.push((await copyFrom(from)).text);
check('import says what it did', /5 texts of single pages and 5 settings copied|\d texts of single pages and \d settings copied/.test(copied[0]) && copied.every((text) => /openplug-status openplug-good/.test(text)), copied.map((text) => text.match(/[^>]*settings copied[^<]*/)?.[0]).join(' | '));
const pages = [];
for (const target of old.links) pages.push(await read(target));
check('import: texts of six plugins', JSON.stringify(pages.map((page) => page.title)) === JSON.stringify(['Term A | A', 'Term B | B', 'Only C', 'Post D | D', 'Title E | Test site', 'Post F | F', 'Post G | G']), pages.map((page) => page.title).join(', '));
check('import: hidden pages', pages.map((page) => Number(/noindex/.test(page.robots))).join('') === '1001000', pages.map((page) => page.robots).join(', '));
check('import: descriptions and social', pages[0].meta('og:title') === 'Social A' && pages[5].meta('description') === 'Words F' && pages[6].meta('description') === 'We are #1 #madeinitaly' && pages[4].meta('og:image') === picture, [pages[5].meta('description'), pages[6].meta('description'), pages[4].meta('og:image')].join(' | '));
const kept = php(`return get_option('openplug_seo');`);
check('import: settings, and what was chosen here stays', kept.title_type_post === '{title} {sep} News {sep} {site}' && kept.title_author === 'By {title}' && kept.name === "Bear's Diner" && kept.email === 'a@example.com' && kept.street === 'Main street 1' && kept.title_type_page === '{title} {sep} Pages' && kept.noindex_date === 0 && kept.noindex_taxes.join() === 'post_format,post_tag' && kept.profiles.length === 2, JSON.stringify(kept));
const again = await copyFrom('yoast');
check('import: nothing left to copy', again.text.includes('Everything was already here'), again.text.match(/[^>]*settings copied[^<]*/)?.[0]);
php(`global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}aioseo_posts");return 1;`);


// Block editor: the panel instead of the box, and its fields through the REST API.
const blocks = (await admin.open(`/wp-admin/post.php?post=${other}&action=edit`)).text;
check('block editor: panel, and no box', blocks.includes('openplug-seo/includes/sidebar.js') && !blocks.includes('openplug-seo/includes/editor.js') && !blocks.includes('openplug_seo_nonce'));
const key = blocks.match(/createNonceMiddleware\( "(\w+)" \)/)[1];
const rest = (browser, target, body, nonce) => browser.open(`/wp-json/wp/v2/${target}`, { ...(body ? { method: 'POST', body: JSON.stringify(body) } : {}), headers: { 'content-type': 'application/json', ...(nonce ? { 'x-wp-nonce': nonce } : {}) } });
let answer = JSON.parse((await rest(admin, `posts/${other}?context=edit`, null, key)).text);
check('REST: fields and text', answer.openplug_seo?.description === 'Old words' && answer.openplug_seo.text === 'x' && answer.openplug_seo.noindex === '1', JSON.stringify(answer.openplug_seo));
answer = JSON.parse((await rest(admin, `posts/${other}`, { openplug_seo: { title: ' <b>From</b> the\n panel \\ "x"', noindex: '', image: 'javascript:alert(1)', text: 'no' } }, key)).text);
p = await read(otherLink);
check('REST: saves, and leaves the rest', p.title === 'From the panel \\ "x"' && !/noindex/.test(p.robots) && p.meta('description') === 'Old words' && answer.openplug_seo.image === '', [p.title, p.robots, JSON.stringify(answer.openplug_seo)].join(' | '));
check('REST: nothing for visitors', !(await rest(guest, `posts/${other}`)).text.includes('Old words') && (await rest(guest, `posts/${other}`, { openplug_seo: { title: 'Hacked' } })).status === 401);
php(`$u=wp_insert_user(array('user_login'=>'writer','user_pass'=>'writer','role'=>'contributor'));return 1;`);
const writer = new Browser();
await writer.login('writer', 'writer');
const theirKey = (await writer.open('/wp-admin/post-new.php')).text.match(/createNonceMiddleware\( "(\w+)" \)/)[1];
check('REST: not the posts of others', (await rest(writer, `posts/${other}`, { openplug_seo: { title: 'Hacked' } }, theirKey)).status === 403 && !(await rest(writer, `posts?context=edit&include=${other}`, null, theirKey)).text.includes('Old words'));
check('contributors can\'t reach the lists', (await writer.open(`${PAGE}&tab=pages`)).status === 403 && (await writer.post('/wp-admin/admin-post.php', { action: 'openplug_seo_texts' })).status === 403 && (await writer.post('/wp-admin/admin-ajax.php', { action: 'openplug_seo_step' })).status === 403);

// The check: a list of every page, that follows the changes.
const step = async () => {
  const text = decode((await admin.open(PAGE)).text);
  const job = text.match(/data-openplug-job="(\{.*?\})"/)?.[1];
  for (let i = 0; job && i < 20; i++) if (JSON.parse((await admin.post('/wp-admin/admin-ajax.php', { action: 'openplug_seo_step', _ajax_nonce: JSON.parse(job).nonce })).text).data.done) break;
  return admin.open(PAGE);
};
const found = (html, label) => Number(html.match(new RegExp(`<strong>${label}</strong>[\\s\\S]*?</li>`))?.[0].match(/See (\d+) page/)?.[1] ?? 0);
const before = (await step()).text;
const listed = php(`global $wpdb;return array((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_seo_pages"),OpenPlug\\Seo\\count_pages(),get_option('openplug_seo_check')['step']);`);
check('check: every page is listed', listed[0] > 10 && listed[0] === listed[1] && listed[2] === 'done', JSON.stringify(listed));
const [one, oneLink] = make({ post_title: 'Twin', post_content: '<h2>A</h2><img src="a.jpg" alt=""><img src="b.jpg"><img src="c.jpg" alt="Hills"><h4>B</h4>' });
const [two2] = make({ post_title: 'TWIN', post_content: 'Something else' });
const [empty] = make({ post_title: 'Nothing here at all and a title so long that no search engine will ever show it whole', post_content: '' });
let now = (await admin.open(PAGE)).text;
const more = (label) => found(now, label) - found(before, label);
check('check: follows the changes', more('Same title as another page') === 2 && more('No description') === 1 && more('Title cut in the results') === 1 && more('Pictures without a text') === 1 && more('Headings that skip a level') === 1, ['Same title as another page', 'No description', 'Title cut in the results', 'Pictures without a text', 'Headings that skip a level'].map(more).join());
php(`update_post_meta(${two2},'_openplug_seo_noindex','1');wp_delete_post(${empty},true);return 1;`);
now = (await admin.open(PAGE)).text;
check('check: hidden and deleted pages', more('Same title as another page') === 0 && more('No description') === 0 && more('Hidden from search engines') === 1, ['Same title as another page', 'No description', 'Hidden from search engines'].map(more).join());
php(`delete_post_meta(${two2},'_openplug_seo_noindex');return 1;`);
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { title_type_post: 'All the same' });
check('check: a new pattern starts it again', (await admin.open(PAGE)).text.includes('Looking at your pages'));
now = (await step()).text;
check('check: and finds what the pattern does', more('Same title as another page') > 2, more('Same title as another page'));
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { title_type_post: '' });
await step();
const wide = php(`return array(OpenPlug\\Seo\\text_width('Hello, World',20),OpenPlug\\Seo\\text_width('perché – città',20),OpenPlug\\Seo\\text_width('東京',20));`);
check('width of a text', Math.abs(wide[0] - 108.9) < 1 && wide[1] > 100 && wide[2] === 40, wide.join());

// The table of texts.
const list = async (more = '') => (await admin.open(`${PAGE}&tab=pages${more}`)).text;
let grid = await list('&show=same_title&s=twin');
check('table: only what is asked for', grid.includes(`name="text[post-${one}][title]"`) && grid.includes(`name="text[post-${two2}][title]"`) && !grid.includes(`name="text[post-${other}][title]"`));
const fill = (html, changes) => form(html, 'openplug_seo_texts').map(([name, value]) => [name, changes[name] ?? value]);
const send = async (fields) => admin.follow(await admin.post('/wp-admin/admin-post.php', fields));
let reply = await send(fill(grid, { [`text[post-${one}][title]`]: 'First "twin" \\ {sep} {site}', [`text[post-${one}][description]`]: 'By hand' }));
p = await read(oneLink);
check('table: saves what changed', reply.text.includes('2 texts saved') && p.title === 'First "twin" \\ | Test site' && p.meta('description') === 'By hand', [reply.text.match(/[^>]*texts? (?:was|saved)[^<]*/)?.[0], p.title].join(' | '));
check('table: goes back to the same list', /name="s" value="twin"/.test(reply.text) && /name="show" value="same_title"/.test(reply.text));
reply = await send(fill(grid, { [`text[post-${one}][title]`]: 'Late' }));
check('table: does not write over somebody else', reply.text.includes('1 text was not saved') && (await read(oneLink)).title === p.title, (await read(oneLink)).title);
check('table: terms too', (await list('&type=term-category')).includes('name="text[term-1][title]"'));
check('table: wrong values do nothing', (await list("&type=x'&show=%27&orderby=x&s=%25%27")).includes('No page like this'));

// CSV, there and back.
const tools = await list('&s=twin');
const csv = await admin.post('/wp-admin/admin-post.php', form(tools, 'openplug_seo_export'));
check('CSV: download', csv.text.startsWith('\uFEFFid,address,name') && csv.text.trim().split('\n').length === 3 && csv.text.includes(`post-${one},`) && /attachment/.test(csv.headers.get('content-disposition')), csv.text);
php(`update_post_meta(${two2},'_openplug_seo_title','=1+1;-2');return 1;`);
check('CSV: no formulas', (await admin.post('/wp-admin/admin-post.php', form(tools, 'openplug_seo_export'))).text.includes("'=1+1;'-2"));
const upload = async (content, name = 'titles.csv') => {
  const data = new FormData();
  for (const [k, v] of form(await list(), 'openplug_seo_upload')) data.append(k, v);
  data.append('file', new Blob([content]), name);
  return admin.follow(await admin.post('/wp-admin/admin-post.php', data));
};
// As Italian Excel writes it: semicolons and Windows letters, from a copy of the site on another domain.
const sheet = Buffer.from(`id;address;title;description\r\npost-${one};https://copy.example${oneLink};Perch\u00e9 "s\u00ec";\r\npost-${two2};;'=1+1;<script>x</script>Bello\r\npost-${other};https://copy.example/another/;Wrong;\r\npost-999999;;Nobody;\r\n`, 'latin1');
reply = await upload(sheet);
check('CSV: shows the changes first', reply.text.includes('3 texts will change') && reply.text.includes('2 rows are left out') && (await read(oneLink)).title === p.title, reply.text.match(/<h2>[^<]*texts?[^<]*/)?.[0]);
const review = reply.text;
reply = await send(form(review, 'openplug_seo_apply'));
p = await read(oneLink);
check('CSV: saves them after a yes', reply.text.includes('3 texts saved') && p.title === 'Perché "sì"' && p.meta('description') === 'By hand', [p.title, p.meta('description')].join(' | '));
check('CSV: the formula comes back as it was', php(`return get_post_meta(${two2},'_openplug_seo_description',true);`) === 'Bello');
check('CSV: only once', (await send(form(review, 'openplug_seo_apply'))).text.includes('no longer here'));
check('CSV: wrong files', (await upload('a,b\n1,2')).text.includes('are not in the first line') && (await upload('')).text.includes('are not in the first line') && (await upload(`id,title\npost-${one},`)).text.includes('nothing to change') && (await upload('id,title\n' + 'post-1,x\n'.repeat(5001))).text.includes('more than 5,000 rows'));
wp('user', 'delete', 'writer', '--yes');

// What an independent review found.
wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-test.php',<<<'X'

add_action('init',function(){register_taxonomy('book_state','book',array('public'=>false));register_taxonomy('genre','book',array('public'=>true,'hierarchical'=>true,'rewrite'=>false));});
add_filter('render_block',function($h){if(get_option('test_poison')&&strpos($h,'POISON')!==false){ob_start();throw new Exception('poison');}return $h;});
add_filter('query',function($q){return strpos($q,'GET_LOCK')&&get_option('test_nolock')?'SELECT NULL':$q;});
add_action('template_redirect',function(){if(isset($_GET['pollute'])){$GLOBALS['post']=get_post(1);}},99);
X
,FILE_APPEND);`);
await new Promise((done) => setTimeout(done, 2100));
const set = (values) => php(`update_option('openplug_seo',array_merge((array)get_option('openplug_seo',array()),json_decode('${JSON.stringify(values)}',true)));return 1;`);
await admin.save(`${PAGE}&tab=settings`, 'openplug_seo', { robots: 'Disallow: /%C3%A9t%C3%A9/\nDisallow: /%E6%9D%B1' });
check('robots.txt: addresses with a % stay whole', (await guest.open('/robots.txt')).text.includes('Disallow: /%C3%A9t%C3%A9/\nDisallow: /%E6%9D%B1\n'), (await guest.open('/robots.txt')).text);
const [secret] = make({ post_title: 'Secret plan', post_type: 'page' });
const [child, childLink] = make({ post_title: 'Child', post_type: 'page', post_parent: secret });
php(`wp_update_post(array('ID'=>${secret},'post_status'=>'private'));return 1;`);
set({ noindex_types: ['post'] });
p = await read(`${childLink}?pollute=1`);
check('another global post changes nothing', p.canonical === url + childLink && p.meta('og:url') === url + childLink && !/noindex/.test(p.robots), [p.canonical, p.robots].join(' | '));
check('the name of a private parent stays private', p.status === 200 && !p.text.includes('Secret plan') && p.graph.some((g) => g['@type'] === 'BreadcrumbList'));
set({ noindex_types: ['page', 'book'], sitemap_users: 1 });
const books = php(`$g=wp_insert_term('Crime','genre')['term_id'];$s=wp_insert_term('instock','book_state')['term_id'];for($i=0;$i<12;$i++){$b=wp_insert_post(array('post_title'=>'Volume '.$i,'post_type'=>'book','post_status'=>'publish','post_excerpt'=>'A good [gallery ids="1"] book'));wp_set_object_terms($b,array($g),'genre');wp_set_object_terms($b,array($s),'book_state');}flush_rewrite_rules();$r=function($u){return str_replace(home_url(),'',$u);};return array($b,$r(get_permalink($b)),$r(get_term_link($g)),$r(get_post_type_archive_link('book')));`);
const [front] = make({ post_title: 'Front', post_type: 'page', post_content: 'One<!--nextpage-->Two' });
const [blog, blogLink] = make({ post_title: 'News', post_type: 'page' });
php(`update_option('page_on_front',${front});update_option('page_for_posts',${blog});update_option('show_on_front','page');return 1;`);
const hidden = [];
for (const target of ['/', childLink, blogLink, books[3], books[1]]) hidden.push(/noindex/.test((await read(target)).robots) ? 1 : 0);
check('hiding the pages does not hide the home page, and hides the archive of a type', hidden.join('') === '01111', hidden.join(''));
check('the list agrees', php(`global $wpdb;OpenPlug\\Seo\\start_check();OpenPlug\\Seo\\check_pages(20);return implode(',',$wpdb->get_col("SELECT hidden FROM {$wpdb->prefix}openplug_seo_pages WHERE kind='post' AND object IN (${front},${child},${blog}) ORDER BY FIELD(object,${front},${child},${blog})"));`) === '0,1,1');
check('hidden authors are not in the sitemap', !(await guest.open('/wp-sitemap.xml')).text.includes('users-1'));
p = await read('/page/2/');
check('second page of the front page', p.status === 200 && p.canonical === `${url}/page/2/`, [p.status, p.canonical].join(' '));
php(`update_option('show_on_front','posts');return 1;`);
set({ noindex_types: [], noindex_date: 0, separator: '-', title_type_book: '{title} {sep} {category}' });
p = await read(books[1]);
check('category of another content type, excerpt without codes', p.title === 'Volume 11 - Crime' && p.meta('description') === 'A good book', [p.title, p.meta('description')].join(' | '));
p = await read(`/page/2/${books[2].slice(1)}`);
check('second page of an address with a query', p.status === 200 && p.canonical === `${url}/page/2/${books[2].slice(1)}`, [p.status, p.canonical].join(' '));
const day = php(`return get_the_date('Ymd',${id});`);
const structure = php(`return get_option('permalink_structure');`);
php(`update_option('permalink_structure','');flush_rewrite_rules();return 1;`);
const dates = [];
for (const size of [4, 6, 8]) dates.push((await read(`/?m=${day.slice(0, size)}`)).canonical);
check('dates without permalinks', dates.join() === [4, 6, 8].map((size) => `${url}/?m=${day.slice(0, size)}`).join(), dates.join());
php(`$i=wp_insert_post(array('post_title'=>'Old one','post_status'=>'publish','post_date'=>'2024-03-05 10:00:00'));return 1;`);
check('dates without permalinks, in the past', (await read('/?m=202403')).canonical === `${url}/?m=202403`, (await read('/?m=202403')).canonical);
php(`update_option('permalink_structure','${structure}');flush_rewrite_rules();return 1;`);
const same = php(`$f='OpenPlug\\\\Seo\\\\same_address';$h=home_url();return array($f($h.'/%e6%9d%b1/',$h.'/東'),$f($h.'/a/','/a/'),$f($h.'/a/',$h.'/b/'),OpenPlug\\Seo\\clean_fields(array('canonical'=>'/a/'))['canonical']===$h.'/a/');`);
check('the same address, written in other ways', same.join() === 'true,true,false,true', same.join());
const cleaned = php(`return array_map('OpenPlug\\\\Seo\\\\clean_text',array('Wines < 10 euro','Save 50%deal','a <b>c</b> <d',"x <script>alert(1)</script>y\\n z"));`);
check('texts keep what is not a tag', cleaned.join('|') === 'Wines < 10 euro|Save 50%deal|a c <d|x y z', cleaned.join('|'));
const imported = php(`require_once WP_PLUGIN_DIR.'/openplug-seo/includes/import.php';$c='OpenPlug\\\\Seo\\\\convert_placeholders';return array($c('%%title%% %%cf_price2%% %%sep%% %%sitename%%'),$c('%%ct_product-line%% %title% from 5%-10%'),$c('#post_title #custom_field-my-x #author_first_name#separator_sa #site_title #wine',true));`);
check('import leaves no codes', imported.join('|') === '{title} {sep} {site}|{title} from 5%-10%|{title} {sep} {site} #wine', imported.join('|'));
const [quoted] = make({ post_title: 'Write &amp;quot; in HTML', post_content: 'x' });
const box = (await admin.open(`/wp-admin/post.php?post=${quoted}&action=edit&classic=1`)).text.match(/data-openplug-seo="([^"]*)"/)[1];
let readable = true;
try { JSON.parse(decode(box)); } catch { readable = false; }
check('codes in a title don\'t break the preview', readable, box.slice(0, 200));

// The check goes on whatever happens.
const [deadly] = make({ post_title: 'Deadly', post_content: 'x' });
make({ post_title: 'Poison', post_content: '<!-- wp:paragraph --><p>POISON words</p><!-- /wp:paragraph -->' });
make({ post_title: 'Last of all', post_content: 'x' });
const state = () => php(`$s=get_option('openplug_seo_check');global $wpdb;return array($s['step'],(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_seo_pages WHERE name IN ('Poison','Last of all') AND round=".(int)$s['round']));`);
php(`update_option('test_poison',1);update_option('test_nolock',1);OpenPlug\\Seo\\start_check();OpenPlug\\Seo\\check_pages(20);return 1;`);
check('check: a broken block and a database without locks', state().join() === 'done,2', state().join());
check('no page is lost for a broken block', php(`return OpenPlug\\Seo\\post_text(get_page_by_path('poison',OBJECT,'post'));`).includes('POISON words'));
php(`delete_option('test_poison');delete_option('test_nolock');return 1;`);
wp('eval', `file_put_contents(WPMU_PLUGIN_DIR.'/openplug-test.php',"\\nadd_filter('get_post_metadata',function(\\$v,\\$i){if(\\$i==get_option('test_die'))exit;return \\$v;},10,2);",FILE_APPEND);`);
await new Promise((done) => setTimeout(done, 2100));
php(`update_option('test_die',${deadly});OpenPlug\\Seo\\start_check();return 1;`);
for (let i = 0; i < 3; i++) wp('eval', 'OpenPlug\\Seo\\check_pages(20);echo 1;');
check('check: goes past a page that kills it', state().join() === 'done,2', state().join());
php(`delete_option('test_die');return 1;`);

// The list follows what happens while the plugin is off, and comes back if lost.
wp('plugin', 'deactivate', 'openplug-seo');
wp('plugin', 'activate', 'openplug-seo');
check('check: starts again with the plugin', php(`return get_option('openplug_seo_check')['step'];`) === 'post');
php(`global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}openplug_seo_pages");delete_transient('openplug_seo_counts');$s=get_option('openplug_seo_check');$s['step']='done';$s['finished']=time();update_option('openplug_seo_check',$s);return 1;`);
check('check: a lost table is made again', (await admin.open(PAGE)).text.includes('Looking at your pages') && php(`OpenPlug\\Seo\\check_pages(20);return OpenPlug\\Seo\\count_checks()['all'];`) > 10);

// Somebody writes between the upload and the yes.
const waiting = (await upload(`id,title\npost-${child},From the file\npost-${deadly},Also from the file`)).text;
php(`update_post_meta(${child},'_openplug_seo_title','By a colleague');return 1;`);
reply = await send(form(waiting, 'openplug_seo_apply'));
check('CSV: does not write over somebody else', reply.text.includes('1 text saved') && reply.text.includes('1 text was not saved') && php(`return get_post_meta(${child},'_openplug_seo_title',true);`) === 'By a colleague');

await firstRound(admin, guest, { read });
await cases(admin, guest, { read });
await deep(admin, guest, { read });
await browser(admin);

const left = uninstall('openplug-seo');
check('nothing left', left.length === 0, left);
finish('seo');
