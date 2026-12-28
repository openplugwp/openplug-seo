# OPSeo

**Titles, descriptions, sitemaps and structured data.**

Everything search engines and social networks read about a page, in one place.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![The overview: how many pages can be better, and what to do](.github/screenshot.png)

## What it does

- Title and description for every post, page, category, tag and custom content type, and patterns for the ones you don't fill in, built by clicking, with the real result beside. Lists of content, authors and the shop page included.
- Keeps single pages, content types and archives out of search engines. In a kind you hide, single pages can stay on view.
- Checks every page and lists what to fix: same titles or descriptions, missing or cut texts, pictures without a text, headings that skip a level.
- Titles and descriptions of all pages in one list, and as a CSV file.
- A column in the lists of posts and pages says how each one stands: "Good", "No description", "Hidden". A click corrects it there, with the preview of Google.
- The pictures without a text in one screen: a picture, a field, Tab, the next one. The text goes in the Media Library and on the pages, and each page keeps its version of before among its revisions.
- Shows in the editor, while you write, how the page will look in search results and on social networks.
- Social title, description and picture of their own (Open Graph and X).
- Structured data for the site, your organization or local business, breadcrumbs and articles.
- Looks at the real pages as visitors receive them, with what the theme and a page builder add: errors, two titles, no main heading, pictures that are gone, broken structured data, languages that don't match. Every week it opens a few by itself, and warns you if one leaves the results without your knowing.
- Opening hours, closed days and the exact kind of a business with a place to visit, written once: for search engines, and for visitors with the block "Hours and contacts".
- On a site with more languages, home page, patterns, name and default picture in each one. The list of pages by language.
- The main category of a post or product, and one path from the home page for search engines, for the Breadcrumbs block of WordPress and for WooCommerce. A shortcode for the other themes.
- Links between your own pages: the editor finds the pages your text names and adds the link with a click, and a list shows the pages no other page links to, with where a link fits.
- Events, recipes, videos and job offers: a short form says what is missing, and nothing incomplete is given to search engines.
- Uses the sitemap built into WordPress, and leaves out what you hide and what points to another address.
- Lines for robots.txt and verification codes for Google, Bing, Pinterest and Yandex.
- Copies texts and settings from the SEO plugin you used before, lists what it could not copy, and leads the old address of the sitemap to the new one.

## Install

Clone the repository into the plugins folder of your site, then activate OPSeo from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-seo.git wp-content/plugins/openplug-seo
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-seo` and copy it to `wp-content/plugins`.

## First steps

1. Activate it: it works at once, with sensible titles and descriptions.
2. Open **SEO** in the menu. If the site had another SEO plugin, the first step copies its texts and settings. Then it asks who runs the site, and shows how the home page looks in Google.
3. Look at the **Overview** for what to do, the most important first.
4. For a single page, click its state in the column **Search results** of the list of pages, or use the panel with the magnifying glass in the editor.
5. In **Pictures**, write what each picture shows.

## Your data

- One option for the settings, one for how far the check is, one for what was found on the real pages, one for what was copied from another SEO plugin, and, until they arrive, one for each group of texts of pictures on their way to the pages.
- The texts you write for single pages, categories and tags, the main category and what each page is about, and a mark on the pictures that are only decoration.
- Three tables: your pages with what was found in each, the pictures without a text, and which page links to which. A fourth with the numbers of Google, only if you connect it, and the key you gave, closed with the secrets of wp-config.php. They are made from what is in WordPress, in the background, and made again when they are older than a week.
- The texts of the pictures are written in the Media Library and in your pages, and the links you add in your pages: they stay when you delete the plugin.
- Nothing about your visitors is read or kept.
- For its work it contacts no other server, unless you connect Google. To see your pages as visitors do, it opens those of your own site.
- Deleting the plugin removes the rest, titles and descriptions included.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- The score says how well a page answers one search. It does not count how many times a word is repeated, does not judge your style, and does not promise a place in Google.
- Products: WooCommerce already adds structured data for them.
- Redirects are in OPForward.
- The links between languages (hreflang): the plugin that translates the site prints them.
- The list of pages and the one of the pictures read what is written in WordPress. What a theme, a synced pattern, a page builder or the gallery of a product adds is seen only by the look at the real pages, which reads at most 100 of them each time.
- One place for each business: more than one are not there yet.
- Hours and special days have the same names in every language of the site.
- It never writes by itself: without an AI connected, for a picture it proposes at most the caption or the name you gave. With one, you ask, you read, you save.
- A description taken from the text by itself uses what is written in the page. If only members can read a page, write its description by hand.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-seo/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_seo_title` and `openplug_seo_description` filter the texts.
- `openplug_seo_placeholders` adds placeholders to the templates.
- `openplug_seo_schema` filters the structured data.
- `openplug_seo_path` filters the path from the home page.
- `[openplug_breadcrumbs separator="/"]` shows the path, `[openplug_business hours="yes" days="yes" contacts="yes"]` hours and contacts.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

The checks in the browser need Chrome too: write its path in `CHROME`. Without it they are skipped.

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/language.php`, `includes/visitor.php`, `includes/visitor.js`, `includes/leave.php`, `includes/table.php`, `includes/progress.js` (where present) and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
