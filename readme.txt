=== OPSeo ===
Contributors: openplugwp
Tags: seo, sitemap, schema
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Titles, descriptions, social previews, sitemap rules and structured data for every kind of content.

== Description ==

Everything search engines and social networks read about a page, in one place.

= Features =

* Title and description for every post, page, category, tag and custom content type, and patterns for the ones you don't fill in, built by clicking, with the real result beside. Lists of content, authors and the shop page included.
* Keeps single pages, content types and archives out of search engines. In a kind you hide, single pages can stay on view.
* Checks every page and lists what to fix: same titles or descriptions, missing or cut texts, pictures without a text, headings that skip a level.
* An SEO score for each page: write what people would type to find it, and the editor says how well the page answers, what to change, and how many points each thing gives back. Average of the site, and the pages with a low score.
* From your Google Search Console, if you connect it: clicks, place and searches beside each page, and the searches where you are almost at the top. No server in between.
* Titles and descriptions of all pages in one list, and as a CSV file.
* A column in the lists of posts and pages says how each one stands: "Good", "No description", "Hidden". A click corrects it there, with the preview of Google.
* The pictures without a text in one screen: a picture, a field, Tab, the next one. The text goes in the Media Library and on the pages, and each page keeps its version of before among its revisions.
* With an AI connected to WordPress (7.0 and later, Settings, Connectors), “Suggest” beside each title, description and picture, or all the empty ones of a list. It fills the field: nothing is saved before you read it.
* Shows in the editor, while you write, how the page will look in search results and on social networks.
* Social title, description and picture of their own (Open Graph and X).
* Structured data for the site, your organization or local business, breadcrumbs and articles.
* Looks at the real pages as visitors receive them, with what the theme and a page builder add: errors, two titles, no main heading, pictures that are gone, broken structured data, languages that don't match. Every week it opens a few by itself, and warns you if one leaves the results without your knowing.
* Opening hours, closed days and the exact kind of a business with a place to visit, written once: for search engines, and for visitors with the block "Hours and contacts".
* On a site with more languages, home page, patterns, name and default picture in each one. The list of pages by language.
* The main category of a post or product, and one path from the home page for search engines, for the Breadcrumbs block of WordPress and for WooCommerce. A shortcode for the other themes.
* Links between your own pages: the editor finds the pages your text names and adds the link with a click, and a list shows the pages no other page links to, with where a link fits.
* Events, recipes, videos and job offers: a short form says what is missing, and nothing incomplete is given to search engines.
* Uses the sitemap built into WordPress, and leaves out what you hide and what points to another address.
* Lines for robots.txt and verification codes for Google, Bing, Pinterest and Yandex.
* Copies texts and settings from the SEO plugin you used before, lists what it could not copy, and leads the old address of the sitemap to the new one.

= What it leaves out =

* The score says how well a page answers one search. It does not count how many times a word is repeated, does not judge your style, and does not promise a place in Google.
* Products: WooCommerce already adds structured data for them.
* Redirects are in OPForward.
* The links between languages (hreflang): the plugin that translates the site prints them.
* The list of pages and the one of the pictures read what is written in WordPress. What a theme, a synced pattern, a page builder or the gallery of a product adds is seen only by the look at the real pages, which reads at most 100 of them each time.
* One place for each business: more than one are not there yet.
* Hours and special days have the same names in every language of the site.
* It never writes by itself: without an AI connected, for a picture it proposes at most the caption or the name you gave. With one, you ask, you read, you save.
* A description taken from the text by itself uses what is written in the page. If only members can read a page, write its description by hand.

= For developers =

* `openplug_seo_title` and `openplug_seo_description` filter the texts.
* `openplug_seo_placeholders` adds placeholders to the templates.
* `openplug_seo_schema` filters the structured data.
* `openplug_seo_path` filters the path from the home page.
* `[openplug_breadcrumbs separator="/"]` shows the path, `[openplug_business hours="yes" days="yes" contacts="yes"]` hours and contacts.

== Frequently Asked Questions ==

= What if another SEO plugin is active? =

OPSeo prints nothing until you turn the other one off, so your pages never have two titles. You can prepare the settings and import the data in the meantime.

It knows the most common ones. For the others, the overview looks at your home page and tells you if something else writes the same things.

= Does importing change the data of the other plugin? =

No. It copies them, and does not overwrite what you already wrote in OPSeo. What could not be copied is listed, with a link to each page.

= What does it change on my pages when I write the text of a picture? =

Only the text of that picture, where there was none. The page as it was stays among its revisions. Pictures in blocks and shortcodes of other plugins are not touched: they are listed, to change by hand.

= Does it work with more than one language? =

Yes. Each page has its own title and description, and the same title in two languages is not reported as a copy. The links between languages (hreflang) are printed by the plugin that translates the site.

= Does the look at the real pages slow down my site? =

It opens one page at a time and waits between one and the next, as a visitor would. You can stop it. Some hostings do not let a site open its own pages: then it says so, and what to ask them.

= What does choosing the main category change? =

The path that visitors and search engines see. If the addresses of your site contain the category, also the address of that page: WordPress leads the old one to the new one.

= Will Google show my event, or my recipe, in a special way? =

It may. The form gives it everything it asks for, and Google decides. What you write must be on the page too.

= Is the list of pages always up to date? =

It follows your changes. What is changed directly in the database is seen at the next full check, which is made every week, or when you press Check again.

== External services ==

None, until you choose one of these.

Google Search Console, if you connect it in SEO, Google. Once a day the site signs in with the key you made and asks for the numbers of your own site: clicks, times shown, place and words, by page. It sends the key signed for one hour, the name of the site and the dates, and nothing about your visitors. [Terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy).

Your AI, if you connect one to WordPress in Settings, Connectors, and press “Suggest” or the button that writes the empty ones. Then its provider receives, for a title or a description, the name and the tagline of the site, the name, the text and the categories of the page, and some titles or descriptions of other pages, not to repeat them. For a picture, the picture and the name of its page. Its terms are those you accepted when you connected it.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.
