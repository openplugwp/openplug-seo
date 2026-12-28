<?php
/**
 * Plugin Name:       OPSeo
 * Description:       Titles, descriptions, social previews, sitemap rules and structured data for every kind of content.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-seo
 * Update URI:        https://openplugwp.com/plugins/openplug-seo/
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const META    = '_openplug_seo_';

// Between the title of a page and the name of the site.
const SEPARATORS = array( '-', '–', '—', '|', '·', '•', '»', '/', ':', '~', '*', '⋆', '«', '<', '>' );

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/ai.php';
require_once __DIR__ . '/includes/language.php';
require_once __DIR__ . '/includes/visitor.php';
require_once __DIR__ . '/includes/page.php';
require_once __DIR__ . '/includes/path.php';
require_once __DIR__ . '/includes/business.php';
require_once __DIR__ . '/includes/about.php';
require_once __DIR__ . '/includes/output.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/sitemap.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/checks.php';
require_once __DIR__ . '/includes/pictures.php';
require_once __DIR__ . '/includes/links.php';
require_once __DIR__ . '/includes/live.php';
require_once __DIR__ . '/includes/grade.php';
require_once __DIR__ . '/includes/google.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/fields.php';
	require_once __DIR__ . '/includes/import.php';
	require_once __DIR__ . '/includes/copy.php';
	require_once __DIR__ . '/includes/setup.php';
	require_once __DIR__ . '/includes/titles.php';
	require_once __DIR__ . '/includes/column.php';
	require_once __DIR__ . '/includes/gallery.php';
	require_once __DIR__ . '/includes/preview.php';
	require_once __DIR__ . '/includes/overview.php';
	require_once __DIR__ . '/includes/texts.php';
	require_once __DIR__ . '/includes/ideas.php';
	require_once __DIR__ . '/includes/linking.php';
	require_once __DIR__ . '/includes/csv.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings until somebody changes them.
 *
 * @return array
 */
function defaults() {
	return array(
		'separator'        => '-',
		'home_title'       => '{site} {sep} {tagline}',
		'home_description' => '{tagline}',
		'noindex_types'    => array(),
		'noindex_taxes'    => array( 'post_format' ),
		'noindex_author'   => 1,
		'noindex_date'     => 1,
		'social'           => 1,
		'image'            => '',
		'image_id'         => 0,
		'x_account'        => '',
		'schema'           => 1,
		'entity'           => 'Organization',
		'business'         => '',
		'hours'            => '',
		'special_days'     => array(),
		'price_range'      => '',
		'map'              => '',
		'position'         => '',
		'name'             => '',
		'logo'             => '',
		'phone'            => '',
		'email'            => '',
		'street'           => '',
		'city'             => '',
		'region'           => '',
		'postcode'         => '',
		'country'          => '',
		'profiles'         => array(),
		'watch'            => 1,
		'sitemap'          => 1,
		'sitemap_users'    => 0,
		'sitemap_old'      => 0,
		'robots'           => '',
		'google'           => '',
		'bing'             => '',
		'pinterest'        => '',
		'yandex'           => '',
	);
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings( 'openplug_seo', defaults(), __NAMESPACE__ . '\\settings_page' );
	}
	return $settings;
}
settings();

/**
 * Another SEO plugin already at work, if any. Two would print everything twice: then OPSeo prints nothing.
 *
 * @return bool
 */
function other_plugin() {
	foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION', 'SLIM_SEO_VER' ) as $constant ) {
		if ( defined( $constant ) ) {
			return true;
		}
	}
	// OPSeo used to go on next to these: a site that had both keeps its texts, and is told on the overview.
	return one_more() && null !== settings()->get( '_setup' );
}

/**
 * Whether there is an SEO plugin of those that have nothing to copy here.
 *
 * @return bool
 */
function one_more() {
	return defined( 'SITESEO_VERSION' ) || defined( 'SURERANK_VERSION' ) || defined( 'SMARTCRAWL_VERSION' );
}

/**
 * Content types with public pages.
 *
 * @return \WP_Post_Type[]
 */
function post_types() {
	$types = array_filter( get_post_types( array( 'public' => true ), 'objects' ), 'is_post_type_viewable' );
	unset( $types['attachment'] );
	return $types;
}

/**
 * Taxonomies with public pages.
 *
 * @return \WP_Taxonomy[]
 */
function taxonomies() {
	return array_filter( get_taxonomies( array( 'public' => true ), 'objects' ), 'is_taxonomy_viewable' );
}

// The copy from another plugin goes on also when nobody is looking.
add_action(
	'openplug_seo_copy',
	function () {
		require_once __DIR__ . '/includes/import.php';
		require_once __DIR__ . '/includes/copy.php';
		run_copy( 20 );
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( CHECK ) ) {
			settings()->begin(); // It was never here: the first steps.
		}
		start_check(); // What changed while it was off.
	}
);
register_deactivation_hook(
	__FILE__,
	function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			foreach ( array( CHECK, 'openplug_seo_copy', 'openplug_seo_pictures', VISIT, WATCH, GOOGLE ) as $openplug_seo_job ) {
				wp_clear_scheduled_hook( $openplug_seo_job );
			}
			$site && restore_current_blog();
		}
	}
);
