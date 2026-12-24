<?php
/**
 * Applies the settings to the sitemap that WordPress already makes.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_filter( 'wp_sitemaps_enabled', __NAMESPACE__ . '\\sitemap_enabled' );
add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\\sitemap_provider', 10, 2 );
add_filter( 'wp_sitemaps_post_types', __NAMESPACE__ . '\\sitemap_types' );
add_filter( 'wp_sitemaps_taxonomies', __NAMESPACE__ . '\\sitemap_taxonomies' );
add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\sitemap_posts', 10, 2 );
add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\\sitemap_terms', 10, 2 );
add_action( 'template_redirect', __NAMESPACE__ . '\\old_sitemap', 20 );
add_action( 'admin_init', __NAMESPACE__ . '\\repair_addresses' );

/**
 * Puts back the addresses of the sitemap. Some SEO plugins take them away, and do not put them back when they are
 * turned off: the sitemap would not be found until somebody saves the permalinks again.
 */
function repair_addresses() {
	$rules = get_option( 'rewrite_rules' );
	if ( ! is_array( $rules ) || ! $rules || isset( $rules['^wp-sitemap\.xml$'] ) || other_plugin() || ! wp_sitemaps_get_server()->sitemaps_enabled() || get_transient( 'openplug_seo_repaired' ) ) {
		return;
	}
	set_transient( 'openplug_seo_repaired', 1, HOUR_IN_SECONDS ); // Not on every page, if something else takes them away again.
	flush_rewrite_rules( false );
}

/**
 * Leads the sitemap of the SEO plugin used before to the new one. Only where there is nothing else.
 */
function old_sitemap() {
	if ( ! is_404() || ! settings()->get( 'sitemap_old' ) || other_plugin() || ! wp_sitemaps_get_server()->sitemaps_enabled() ) {
		return;
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	// The list of the lists, and each of them, as the plugins people use most call them.
	if ( 0 === strpos( $path, $home ) && preg_match( '#^(?:sitemaps?|sitemap[_-]index|[\w-]+-sitemap\d*)\.xml$#', substr( $path, strlen( $home ) ) ) ) {
		wp_safe_redirect( get_sitemap_url( 'index' ), 301, 'OPSeo' );
		exit;
	}
}

/**
 * Turns the sitemap on or off.
 *
 * @param bool $enabled Whether it is on.
 * @return bool
 */
function sitemap_enabled( $enabled ) {
	return $enabled && ( other_plugin() || settings()->get( 'sitemap' ) );
}

/**
 * Leaves author pages out, unless asked, and always when they are hidden.
 *
 * @param object $provider Provider.
 * @param string $name     Provider name.
 * @return object|false
 */
function sitemap_provider( $provider, $name ) {
	return 'users' === $name && ( ! settings()->get( 'sitemap_users' ) || settings()->get( 'noindex_author' ) ) ? false : $provider;
}

/**
 * Leaves out the content types hidden from search engines, but for those with a post that is shown all the same.
 *
 * @param array $types Post types.
 * @return array
 */
function sitemap_types( $types ) {
	$hidden = (array) settings()->get( 'noindex_types' );
	return array_diff_key( $types, array_flip( $hidden ? array_diff( $hidden, with_shown( 'post' ) ) : array() ) );
}

/**
 * Leaves out the hidden taxonomies, in the same way.
 *
 * @param array $taxonomies Taxonomies.
 * @return array
 */
function sitemap_taxonomies( $taxonomies ) {
	$hidden = (array) settings()->get( 'noindex_taxes' );
	return array_diff_key( $taxonomies, array_flip( $hidden ? array_diff( $hidden, with_shown( 'term' ) ) : array() ) );
}

/**
 * Kinds with something marked as shown even if the rest is hidden.
 *
 * @param string $kind post or term.
 * @return string[] Post types or taxonomies.
 */
function with_shown( $kind ) {
	global $wpdb;
	static $found = array();
	if ( ! isset( $found[ $kind ] ) ) {
		// phpcs:disable WordPress.DB
		$found[ $kind ] = 'post' === $kind
			? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.post_type FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.meta_value = %s", META . 'noindex', SHOWN ) )
			: $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT t.taxonomy FROM {$wpdb->termmeta} m JOIN {$wpdb->term_taxonomy} t ON t.term_id = m.term_id AND t.count > 0 WHERE m.meta_key = %s AND m.meta_value = %s", META . 'noindex', SHOWN ) );
		// phpcs:enable
	}
	return $found[ $kind ];
}

/**
 * Leaves out single posts hidden by hand, and those that point to another address.
 *
 * @param array  $args Query.
 * @param string $type Post type.
 * @return array
 */
function sitemap_posts( $args, $type = '' ) {
	return sitemap_query( $args, 'post', $type, 'post__not_in' );
}

/**
 * The same for terms.
 *
 * @param array  $args     Query.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function sitemap_terms( $args, $taxonomy = '' ) {
	return sitemap_query( $args, 'term', $taxonomy, 'exclude' );
}

/**
 * Posts or terms whose canonical address is not their own.
 *
 * @param string $kind post or term.
 * @return int[]
 */
function elsewhere( $kind ) {
	global $wpdb;
	static $found = array();
	if ( isset( $found[ $kind ] ) ) {
		return $found[ $kind ];
	}
	// phpcs:disable WordPress.DB
	$rows = 'post' === $kind
		? $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_value AS url FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''", META . 'canonical' ) )
		: $wpdb->get_results( $wpdb->prepare( "SELECT term_id AS id, meta_value AS url FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> ''", META . 'canonical' ) );
	// phpcs:enable
	if ( 'post' === $kind ) {
		_prime_post_caches( array_map( 'intval', array_column( $rows, 'id' ) ), true, false );
	}
	$found[ $kind ] = array();
	foreach ( $rows as $row ) {
		$own = 'post' === $kind ? get_permalink( (int) $row->id ) : get_term_link( (int) $row->id );
		if ( is_string( $own ) && ! same_address( $own, $row->url ) ) {
			$found[ $kind ][] = (int) $row->id;
		}
	}
	return $found[ $kind ];
}

/**
 * Leaves out what was hidden by hand and what points elsewhere. Of a hidden kind, only what is shown all the same stays.
 *
 * @param array  $args Query.
 * @param string $kind post or term.
 * @param string $name Post type or taxonomy.
 * @param string $not  Name of the IDs to leave out, in the query.
 * @return array
 */
function sitemap_query( $args, $kind, $name, $not ) {
	global $wpdb;
	$out    = array_merge( isset( $args[ $not ] ) ? wp_parse_id_list( $args[ $not ] ) : array(), elsewhere( $kind ), 'post' === $kind ? array_filter(
		service_pages(),
		static function ( $id ) {
			return SHOWN !== get_post_meta( $id, META . 'noindex', true );
		}
	) : array() );
	$choice = array( 'key' => META . 'noindex' );
	if ( in_array( $name, (array) settings()->get( 'post' === $kind ? 'noindex_types' : 'noindex_taxes' ), true ) ) {
		$choice['value'] = SHOWN;
	} elseif ( in_array( $name, with_shown( $kind ), true ) ) {
		// The kind was hidden once. Asking for "none or shown" would read every field of every page: the hidden ones are few.
		$table  = 'post' === $kind ? $wpdb->postmeta : $wpdb->termmeta;
		$out    = array_merge( $out, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT {$kind}_id FROM $table WHERE meta_key = %s AND meta_value = '1'", META . 'noindex' ) ) ) ); // phpcs:ignore WordPress.DB
		$choice = null;
	} else {
		$choice['compare'] = 'NOT EXISTS';
	}
	if ( $choice ) {
		$args['meta_query']   = isset( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_query'][] = $choice;
	}
	$args[ $not ] = $out;
	return $args;
}

/**
 * Whether two addresses are the same page, with or without https and the last slash.
 *
 * @param string $one   Address.
 * @param string $other Address.
 * @return bool
 */
function same_address( $one, $other ) {
	$bare = function ( $url ) {
		$parts = explode( '/', preg_replace( '#^https?://#i', '', absolute( $url ) ), 2 );
		return untrailingslashit( strtolower( $parts[0] ) . '/' . ( isset( $parts[1] ) ? rawurldecode( $parts[1] ) : '' ) );
	};
	return $bare( $one ) === $bare( $other );
}
