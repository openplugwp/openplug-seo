<?php
/**
 * Which pages link to which. Kept up to date by the check, from what is written in the pages, in the menus and in
 * the parts of the theme; the look at the real pages adds what only appears when they are shown.
 *
 * Addresses are kept as a short code: comparing them does not need to find the page of each.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// What links from every page: read again when it changes.
foreach ( array( 'wp_update_nav_menu', 'save_post_wp_navigation', 'save_post_wp_template', 'save_post_wp_template_part', 'save_post_wp_block', 'update_option_widget_block', 'update_option_widget_nav_menu', 'switch_theme' ) as $openplug_seo_action ) {
	add_action(
		$openplug_seo_action,
		function () {
			has_action( 'shutdown', __NAMESPACE__ . '\\note_site_links' ) || add_action( 'shutdown', __NAMESPACE__ . '\\note_site_links' );
		},
		10,
		0
	);
}
unset( $openplug_seo_action );

/**
 * Table name.
 *
 * @return string
 */
function links_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_seo_links';
}

/**
 * Short code of an address of this site, the same however it is written.
 *
 * @param string $url Address.
 * @return string Empty when it is of another site, or not a page.
 */
function address_key( $url ) {
	static $host = null;
	$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
	if ( '' === $url || preg_match( '/^(?:#|(?!https?:)[a-z][a-z0-9+.-]*:)/i', $url ) ) {
		return '';
	}
	$bare  = static function ( $name ) {
		return preg_replace( '/^www\./', '', strtolower( (string) $name ) );
	};
	$host  = null === $host ? $bare( wp_parse_url( home_url(), PHP_URL_HOST ) ) : $host;
	$parts = wp_parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : absolute( $url ) );
	if ( ! $parts || empty( $parts['host'] ) || $bare( $parts['host'] ) !== $host ) {
		return '';
	}
	$path  = strtolower( trim( rawurldecode( isset( $parts['path'] ) ? $parts['path'] : '' ), '/' ) );
	$query = array();
	wp_parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );
	if ( get_option( 'permalink_structure' ) ) {
		// The short address of a page, such as /?p=12, is the same page.
		foreach ( array( 'p', 'page_id' ) as $name ) {
			if ( ! empty( $query[ $name ] ) && is_scalar( $query[ $name ] ) ) {
				$whole = get_permalink( (int) $query[ $name ] );
				return $whole && false === strpos( $whole, '?' ) ? address_key( $whole ) : '';
			}
		}
		$query = array();
	}
	ksort( $query );
	return md5( $path . ( $query ? '?' . http_build_query( $query ) : '' ) );
}

/**
 * Addresses of this site a text links to.
 *
 * @param string $html HTML, with its blocks if there are.
 * @return string[] Short codes.
 */
function links_in( $html ) {
	$found = array();
	if ( preg_match_all( '/<a\s[^>]*?href\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $all, PREG_SET_ORDER ) ) {
		foreach ( $all as $one ) {
			$found[] = isset( $one[2] ) ? $one[2] : $one[1];
		}
	}
	// The items of a menu made with blocks have their address among their settings.
	if ( preg_match_all( '/<!--\s+wp:navigation-(?:link|submenu)\s[^>]*?"url":"((?:[^"\\\\]|\\\\.)*)"/', $html, $all ) ) {
		foreach ( $all[1] as $url ) {
			$found[] = (string) json_decode( '"' . $url . '"' );
		}
	}
	if ( false !== strpos( $html, '<!-- wp:page-list' ) ) {
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'numberposts' => 500,
				'lang'        => '',
			)
		);
		$found = array_merge( $found, array_map( 'get_permalink', $pages ) );
	}
	return array_values( array_unique( array_filter( array_map( __NAMESPACE__ . '\\address_key', $found ) ) ) );
}

/**
 * Saves the links of a page.
 *
 * @param int      $source ID of the page, or 0 for what is on every page.
 * @param string[] $keys   From links_in().
 * @param bool     $live   Whether they come from the page as visitors see it.
 */
function note_links( $source, array $keys, $live = false ) {
	global $wpdb;
	// phpcs:disable WordPress.DB
	$table = links_table();
	$known = $wpdb->get_col( $wpdb->prepare( 'SELECT address FROM %i WHERE source = %d AND live = %d', $table, $source, $live ? 1 : 0 ) );
	$gone  = array_diff( $known, $keys );
	if ( $gone ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source = %d AND live = %d AND address IN (' . implode( ',', array_fill( 0, count( $gone ), '%s' ) ) . ')', array_merge( array( $table, $source, $live ? 1 : 0 ), array_values( $gone ) ) ) );
	}
	foreach ( array_chunk( array_diff( $keys, $known ), 200 ) as $some ) {
		$values = array();
		foreach ( $some as $key ) {
			array_push( $values, $source, $key, $live ? 1 : 0 );
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (source, address, live) VALUES ' . implode( ', ', array_fill( 0, count( $some ), '(%d, %s, %d)' ) ), array_merge( array( $table ), $values ) ) );
	}
	// phpcs:enable
}

/**
 * Saves the links that are on every page: menus, widgets, parts of the theme.
 */
function note_site_links() {
	$state = get_option( CHECK );
	if ( ! is_array( $state ) || LIST_FORM !== $state['version'] ) {
		return;
	}
	$keys  = array();
	$menus = get_nav_menu_locations();
	foreach ( (array) get_option( 'widget_nav_menu', array() ) as $widget ) {
		$menus[] = is_array( $widget ) && isset( $widget['nav_menu'] ) ? $widget['nav_menu'] : 0;
	}
	foreach ( array_unique( array_filter( array_map( 'intval', $menus ) ) ) as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
			$keys[] = isset( $item->url ) ? address_key( $item->url ) : '';
		}
	}
	$texts = wp_list_pluck(
		get_posts(
			array(
				'post_type'        => array( 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_block' ),
				'post_status'      => 'publish',
				'numberposts'      => 200,
				'suppress_filters' => true,
			)
		),
		'post_content'
	);
	foreach ( array( 'widget_block', 'widget_text' ) as $option ) {
		foreach ( (array) get_option( $option, array() ) as $widget ) {
			$texts[] = is_array( $widget ) ? (string) ( isset( $widget['content'] ) ? $widget['content'] : ( isset( $widget['text'] ) ? $widget['text'] : '' ) ) : '';
		}
	}
	note_links( 0, array_values( array_unique( array_filter( array_merge( $keys, links_in( implode( "\n", $texts ) ) ) ) ) ) );
	delete_transient( COUNTS );
}

/**
 * The condition in the table for the pages no other page links to.
 *
 * @return string
 */
function lonely_where() {
	static $where = array();
	$table = table();
	if ( isset( $where[ $table ] ) ) {
		return $where[ $table ];
	}
	$links = links_table();
	$known = array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) );
	foreach ( $known as $id ) {
		$known = array_merge( $known, array_values( translations_of( $id ) ) );
	}
	$where[ $table ] = "kind = 'post' AND aside = 0 AND address <> ''" . ( $known ? ' AND object NOT IN (' . implode( ',', array_unique( array_map( 'intval', $known ) ) ) . ')' : '' ) . " AND NOT EXISTS (SELECT 1 FROM $links AS l WHERE l.address = $table.address AND l.source <> $table.object)";
	return $where[ $table ];
}

/**
 * How many pages link to a post, those that link from everywhere counted as one.
 *
 * @param \WP_Post $post Post.
 * @return int
 */
function links_to( $post ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT source) FROM %i WHERE address = %s AND source <> %d', links_table(), address_key( (string) get_permalink( $post ) ), $post->ID ) ); // phpcs:ignore WordPress.DB
}
