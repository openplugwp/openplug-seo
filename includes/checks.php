<?php
/**
 * Keeps a list of every page with what search engines read about it, and finds what to fix.
 *
 * The list is made in the background, a piece at a time, and follows every change after that.
 * It is made from what is saved in WordPress: no page is opened, and no other server is asked.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// Room in search results on a computer, in pixels. The same numbers are in preview.js.
const TITLE_ROOM       = 580;
const DESCRIPTION_ROOM = 960;

const CHECK  = 'openplug_seo_check'; // Option with how far the check is, and name of its event.
const LIST_FORM = VERSION . '-4'; // Changes when the tables do.
const COUNTS = 'openplug_seo_counts'; // How many pages each check found, until the list changes.

add_action( 'admin_init', __NAMESPACE__ . '\\prepare_check' );
add_action( CHECK, __NAMESPACE__ . '\\run_check' );
add_action( 'shutdown', __NAMESPACE__ . '\\update_touched' );
add_filter( 'wpmu_drop_tables', __NAMESPACE__ . '\\drop_with_site', 10, 2 );
add_filter( 'openplug_weekly', __NAMESPACE__ . '\\weekly' );

// What changes every page at once.
foreach ( array( 'openplug_seo', 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'permalink_structure' ) as $openplug_seo_option ) {
	add_action( 'update_option_' . $openplug_seo_option, __NAMESPACE__ . '\\start_check', 10, 0 );
}
add_action( 'add_option_openplug_seo', __NAMESPACE__ . '\\start_check', 10, 0 );

// What changes one.
add_action(
	'save_post',
	function ( $id ) {
		touched( 'post', $id );
	}
);
add_action(
	'deleted_post',
	function ( $id ) {
		touched( 'post', $id );
	}
);
foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $openplug_seo_action ) {
	add_action(
		$openplug_seo_action,
		function ( $id ) {
			touched( 'term', $id );
		}
	);
}
// The number of posts of a term: an empty one has no page worth listing.
add_action(
	'edited_term_taxonomy',
	function ( $id, $taxonomy ) {
		$term = get_term_by( 'term_taxonomy_id', $id, is_string( $taxonomy ) ? $taxonomy : '' );
		if ( $term instanceof \WP_Term ) {
			touched( 'term', $term->term_id );
		}
	},
	10,
	2
);
foreach ( array( 'post', 'term' ) as $openplug_seo_kind ) {
	foreach ( array( 'added', 'updated', 'deleted' ) as $openplug_seo_action ) {
		add_action(
			$openplug_seo_action . '_' . $openplug_seo_kind . '_meta',
			function ( $meta, $id, $key ) use ( $openplug_seo_kind ) {
				if ( 0 === strpos( $key, META ) ) {
					touched( $openplug_seo_kind, $id );
				}
			},
			10,
			3
		);
	}
}
unset( $openplug_seo_option, $openplug_seo_action, $openplug_seo_kind );

/**
 * Table name.
 *
 * @return string
 */
function table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_seo_pages';
}

/**
 * Deletes the tables together with their site, in a network.
 *
 * @param string[] $tables Tables to delete.
 * @param int      $site   ID of the site.
 * @return string[]
 */
function drop_with_site( $tables, $site ) {
	global $wpdb;
	$tables[] = $wpdb->get_blog_prefix( $site ) . 'openplug_seo_pages';
	$tables[] = $wpdb->get_blog_prefix( $site ) . 'openplug_seo_pictures';
	$tables[] = $wpdb->get_blog_prefix( $site ) . 'openplug_seo_links';
	$tables[] = $wpdb->get_blog_prefix( $site ) . 'openplug_seo_searches';
	return $tables;
}

/**
 * Creates the tables, and starts the first check or the one that is due.
 */
function prepare_check() {
	global $wpdb;
	$state = get_option( CHECK );
	if ( ! is_array( $state ) || LIST_FORM !== $state['version'] ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(4) NOT NULL,
				object bigint(20) unsigned NOT NULL,
				type varchar(32) NOT NULL,
				lang varchar(20) NOT NULL,
				name text NOT NULL,
				title text NOT NULL,
				title_hash char(32) NOT NULL,
				description text NOT NULL,
				description_hash char(32) NOT NULL,
				written tinyint(1) NOT NULL,
				hidden tinyint(1) NOT NULL,
				aside tinyint(1) NOT NULL,
				long_title tinyint(1) NOT NULL,
				long_description tinyint(1) NOT NULL,
				pictures smallint(5) unsigned NOT NULL,
				headings tinyint(1) NOT NULL,
				unfinished tinyint(1) NOT NULL,
				address char(32) NOT NULL,
				words varchar(191) NOT NULL,
				words_hash char(32) NOT NULL,
				points smallint(5) unsigned NOT NULL,
				points_of smallint(5) unsigned NOT NULL,
				changed datetime NOT NULL,
				round int(10) unsigned NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY page (kind,object),
				KEY title_hash (title_hash),
				KEY description_hash (description_hash),
				KEY words_hash (words_hash),
				KEY address (address)
			) {$wpdb->get_charset_collate()};"
		);
		$table = pictures_table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				object bigint(20) unsigned NOT NULL,
				picture char(33) NOT NULL,
				attachment bigint(20) unsigned NOT NULL,
				src text NOT NULL,
				state tinyint(1) NOT NULL,
				PRIMARY KEY  (id),
				KEY object (object),
				KEY state_picture (state,picture,object)
			) {$wpdb->get_charset_collate()};"
		);
		$table = links_table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source bigint(20) unsigned NOT NULL,
				address char(32) NOT NULL,
				live tinyint(1) NOT NULL,
				PRIMARY KEY  (id),
				KEY source (source,live),
				KEY address (address,source)
			) {$wpdb->get_charset_collate()};"
		);
		update_option(
			CHECK,
			array(
				'version'  => LIST_FORM,
				'round'    => is_array( $state ) ? (int) $state['round'] : 0,
				'step'     => 'done',
				'finished' => 0,
			),
			false
		);
		start_check();
	} elseif ( 'done' === $state['step'] && $state['finished'] < time() - WEEK_IN_SECONDS ) {
		start_check(); // Something may have changed behind the back of WordPress.
	} elseif ( 'done' !== $state['step'] && ! wp_next_scheduled( CHECK ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, CHECK );
	}
}

/**
 * One process at a time. The database frees the lock by itself if the process dies. Some
 * databases, as in a cluster, have no locks and give no answer: then it goes on without.
 *
 * @param string $job Name of the job, when it is not the check.
 * @return bool
 */
function lock( $job = '' ) {
	global $wpdb;
	return '0' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', 'openplug_seo_' . md5( DB_NAME . $wpdb->prefix . $job ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * Lets the next process in.
 *
 * @param string $job The same given to lock().
 */
function unlock( $job = '' ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'openplug_seo_' . md5( DB_NAME . $wpdb->prefix . $job ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * How far the check is, as saved now.
 *
 * @return array|null Null before the first one.
 */
function check_state() {
	wp_cache_delete( CHECK, 'options' ); // Another process may have gone on.
	$state = get_option( CHECK );
	return is_array( $state ) ? $state : null;
}

/**
 * Starts a check of every page from the beginning.
 */
function start_check() {
	$state = check_state();
	if ( $state ) {
		update_option(
			CHECK,
			array(
				'round' => $state['round'] + 1,
				'step'  => 'post',
				'last'  => 0,
				'done'  => 0,
				'busy'  => 0,
				'total' => count_pages(),
			) + $state,
			false
		);
		if ( ! wp_next_scheduled( CHECK ) ) {
			wp_schedule_single_event( time() + 10, CHECK );
		}
	}
}

/**
 * Pages to check.
 *
 * @return int
 */
function count_pages() {
	$total = 0;
	foreach ( array_keys( post_types() ) as $type ) {
		$total += (int) wp_count_posts( $type )->publish;
	}
	$terms = wp_count_terms(
		array(
			'taxonomy'   => array_keys( taxonomies() ),
			'hide_empty' => true,
		)
	);
	return $total + ( is_numeric( $terms ) ? (int) $terms : 0 );
}

/**
 * Goes on with the check in the background.
 */
function run_check() {
	prepare_check(); // The plugin may have been updated by itself.
	$state = check_pages( 20 );
	if ( $state && 'done' !== $state['step'] && ! wp_next_scheduled( CHECK ) ) {
		wp_schedule_single_event( time() + 10, CHECK );
	}
}

/**
 * Checks pages for a few seconds.
 *
 * @param int $seconds How long.
 * @return array|null How far it is.
 */
function check_pages( $seconds ) {
	global $wpdb;
	if ( ! lock() ) {
		return check_state(); // Somebody else is at it.
	}
	$state = check_state();
	$end   = time() + $seconds;
	/*
	 * A page can kill the process, for example when it is too big for the memory. The state says
	 * how many pages are being checked: if they are still there at the start, somebody died on
	 * them. Then they go one at a time, each marked as done before looking at it.
	 */
	while ( $state && 'done' !== $state['step'] && time() < $end ) {
		$kind  = $state['step'];
		$busy  = isset( $state['busy'] ) ? (int) $state['busy'] : 0;
		$size  = $busy ? 1 : 50;
		$names = array_keys( 'post' === $kind ? post_types() : taxonomies() );
		$ids   = array();
		if ( $names ) {
			$in = implode( ',', array_fill( 0, count( $names ), '%s' ) );
			// phpcs:disable WordPress.DB
			$ids = 'post' === $kind
				? $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID LIMIT %d", array_merge( $names, array( $state['last'], $size ) ) ) )
				: $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->term_taxonomy} WHERE count > 0 AND taxonomy IN ($in) AND term_id > %d ORDER BY term_id LIMIT %d", array_merge( $names, array( $state['last'], $size ) ) ) );
			// phpcs:enable
		}
		$ids = array_map( 'intval', $ids );
		if ( $ids ) {
			'post' === $kind ? _prime_post_caches( $ids ) : _prime_term_caches( $ids );
			if ( $busy ) {
				$state['last'] = $ids[0];
				++$state['done'];
				$state['busy'] = $busy - 1;
			} else {
				$state['busy'] = count( $ids );
			}
			update_option( CHECK, $state, false );
			foreach ( $ids as $id ) {
				check_page( $kind, $id, $state['round'] );
			}
			if ( ! $busy ) {
				$state['last']  = end( $ids );
				$state['done'] += count( $ids );
				$state['busy']  = 0;
			}
			// A long job must not fill the memory with what it has already read.
			if ( function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} else {
			$state['last'] = 0;
			$state['busy'] = 0;
			$state['step'] = 'post' === $kind ? 'term' : 'done';
		}
		$now = check_state();
		if ( ! $now || $now['round'] !== $state['round'] ) {
			$state = $now; // Something changed for every page: from the beginning.
			continue;
		}
		if ( 'done' === $state['step'] ) {
			// What was not met this time is no longer there.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE round < %d', table(), $state['round'] ) ); // phpcs:ignore WordPress.DB
			$wpdb->query( $wpdb->prepare( "DELETE p FROM %i p LEFT JOIN %i o ON o.kind = 'post' AND o.object = p.object WHERE o.id IS NULL", pictures_table(), table() ) ); // phpcs:ignore WordPress.DB
			$wpdb->query( $wpdb->prepare( "DELETE l FROM %i l LEFT JOIN %i o ON o.kind = 'post' AND o.object = l.source WHERE l.source > 0 AND o.id IS NULL", links_table(), table() ) ); // phpcs:ignore WordPress.DB
			note_site_links();
			$state['finished'] = time();
		}
		update_option( CHECK, $state, false );
	}
	delete_transient( COUNTS );
	unlock();
	return $state;
}

/**
 * Remembers that a page has changed, or gives back those that have.
 *
 * @param string|null $kind post or term.
 * @param int         $id   Its ID.
 * @return array Kind, ID and site of each.
 */
function touched( $kind = null, $id = 0 ) {
	static $pages = array();
	if ( null === $kind ) {
		$all   = $pages;
		$pages = array();
		return $all;
	}
	$site = get_current_blog_id(); // In a network, the page can be of another site.

	$pages[ $site . $kind . $id ] = array( $kind, (int) $id, $site );
	return array();
}

/**
 * Brings the list up to date with what changed in this request.
 */
function update_touched() {
	$sites = array();
	foreach ( touched() as $page ) {
		$sites[ $page[2] ][] = $page;
	}
	foreach ( $sites as $site => $pages ) {
		$other = get_current_blog_id() !== $site;
		$other && switch_to_blog( $site );
		update_pages( $pages );
		$other && restore_current_blog();
	}
}

/**
 * Checks some pages of the current site.
 *
 * @param array[] $pages From touched().
 */
function update_pages( array $pages ) {
	$state = get_option( CHECK );
	if ( ! is_array( $state ) || LIST_FORM !== $state['version'] ) {
		return;
	}
	if ( count( $pages ) > 200 ) {
		start_check(); // An import, for example: better in the background.
		return;
	}
	foreach ( $pages as $page ) {
		check_page( $page[0], $page[1], $state['round'] );
	}
	delete_transient( COUNTS );
}

/**
 * Checks one page and saves what it finds.
 *
 * @param string $kind  post or term.
 * @param int    $id    Its ID.
 * @param int    $round Number of the check.
 */
function check_page( $kind, $id, $round ) {
	global $wpdb;
	$object = 'post' === $kind ? get_post( $id ) : get_term( $id );
	$listed = 'post' === $kind
		? $object instanceof \WP_Post && 'publish' === $object->post_status && isset( post_types()[ $object->post_type ] )
		: $object instanceof \WP_Term && $object->count > 0 && isset( taxonomies()[ $object->taxonomy ] );
	if ( ! $listed ) {
		// phpcs:ignore WordPress.DB
		$wpdb->delete(
			table(),
			array(
				'kind'   => $kind,
				'object' => $id,
			)
		);
		if ( 'post' === $kind ) {
			$wpdb->delete( pictures_table(), array( 'object' => $id ) ); // phpcs:ignore WordPress.DB
			$wpdb->delete( links_table(), array( 'source' => $id ) ); // phpcs:ignore WordPress.DB
		}
		return;
	}
	$type      = 'post' === $kind ? $object->post_type : $object->taxonomy;
	$texts     = texts( $kind, $object );
	$shown     = $texts['shown'];
	$canonical = (string) get_metadata( $kind, $id, META . 'canonical', true );
	$link      = '' === $canonical ? '' : ( 'post' === $kind ? get_permalink( $object ) : get_term_link( $object ) );
	$choice    = get_metadata( $kind, $id, META . 'noindex', true );
	$hidden    = '1' === $choice || ( SHOWN !== $choice && kind_hidden( $kind, $object ) );
	// Search engines don't list it: what it says does not matter to them.
	$aside = $hidden || ( '' !== $canonical && is_string( $link ) && ! same_address( $link, $canonical ) );
	$found  = array(
		'pictures' => array(),
		'headings' => 0,
	);
	$words  = '';
	$points = array( 0, 0 );
	if ( 'post' === $kind ) {
		$found             = look_inside( $object->post_content );
		$found['pictures'] = pictures_of( $object, $found['pictures'] );
		note_pictures( $id, $aside ? array() : $found['pictures'] );
		note_links( $id, links_in( $object->post_content ) );
		$words = (string) get_post_meta( $id, META . 'words', true );
		if ( '' !== $words && ! $aside ) {
			$points = add_points( look_at_page( $object, page_facts( $object ), $found ) );
		}
	}
	$own = 'post' === $kind ? get_permalink( $object ) : get_term_link( $object );
	$row       = array(
		'kind'             => $kind,
		'object'           => $id,
		'type'             => $type,
		'lang'             => language( $kind, $object ),
		'name'             => plain( 'post' === $kind ? $object->post_title : $object->name ),
		'title'            => $shown['title'],
		'title_hash'       => same_text( $shown['title'] ),
		'description'      => $shown['description'],
		'description_hash' => same_text( $shown['description'] ),
		'written'          => '' !== $texts['own']['description'] ? 1 : 0,
		'hidden'           => $hidden ? 1 : 0,
		'aside'            => $aside ? 1 : 0,
		'long_title'       => text_width( $shown['title'], 20 ) > TITLE_ROOM ? 1 : 0,
		// The one worked out by itself is already cut at the right place.
		'long_description' => '' !== $texts['own']['description'] && text_width( $shown['description'], 14 ) > DESCRIPTION_ROOM ? 1 : 0,
		'pictures'         => min( 65535, count( array_diff( array_column( $found['pictures'], 2 ), array( DECORATION ) ) ) ),
		'headings'         => $found['headings'],
		'unfinished'       => 'post' === $kind && about_missing( $object, about_of( $id ) ) ? 1 : 0,
		'address'          => is_string( $own ) ? address_key( $own ) : '',
		'words'            => mb_substr( $words, 0, 191 ),
		'words_hash'       => words_key( $words ),
		'points'           => $points[0],
		'points_of'        => $points[1],
		'changed'          => 'post' === $kind ? $object->post_modified_gmt : '1970-01-01 00:00:00',
		'round'            => $round,
	);
	$columns   = implode( ', ', array_keys( $row ) );
	$places    = implode( ', ', array_map( function ( $value ) {
		return is_int( $value ) ? '%d' : '%s';
	}, $row ) );
	$updates   = implode( ', ', array_map( function ( $column ) {
		return "$column = VALUES($column)";
	}, array_keys( $row ) ) );
	$table     = table();
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} ($columns) VALUES ($places) ON DUPLICATE KEY UPDATE $updates", array_values( $row ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * Fingerprint of a text: two that differ only in capital letters are the same to who reads.
 *
 * @param string $text Text.
 * @return string Empty for no text.
 */
function same_text( $text ) {
	return '' === $text ? '' : md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) );
}

/**
 * Pictures without a text, and jumps in the headings, such as from 2 to 4.
 *
 * @param string $html Content of a post.
 * @return array{pictures:array[],headings:int} Pictures by name in the list: ID in the Media Library, address, what to do.
 */
function look_inside( $html ) {
	$pictures = array();
	$jumps    = 0;
	$level    = 1; // The title of the page.
	foreach ( split_blocks( $html ) as $piece ) {
		if ( ! preg_match( '/<(?:img|h[1-6])\b/i', $piece[0] ) ) {
			continue;
		}
		$tags = new \WP_HTML_Tag_Processor( $piece[0] );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( 'IMG' === $tag ) {
				$picture = picture_without_text( $tags );
				$hand    = can_write_in( $piece[1] ) ? TO_WRITE : BY_HAND;
				if ( $picture && ! ( isset( $pictures[ $picture[0] ] ) && $hand ) ) {
					$pictures[ $picture[0] ] = array( $picture[1], $picture[2], $hand );
				}
			} elseif ( preg_match( '/^H([1-6])$/', $tag, $found ) ) {
				$jumps = (int) $found[1] > $level + 1 ? 1 : $jumps;
				$level = (int) $found[1];
			}
		}
	}
	return array(
		'pictures' => $pictures,
		'headings' => $jumps,
	);
}

/**
 * Language of a page, on a site with more than one. The same title in two languages is not a copy.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return string
 */
function language( $kind, $object ) {
	return substr( 'post' === $kind ? language_of( $object->ID, 'post', $object->post_type ) : language_of( $object->term_id, 'term', $object->taxonomy ), 0, 20 );
}

/**
 * Width of a text in the font of search results, which cut by width and not by number of letters.
 *
 * @param string $text Text.
 * @param int    $size Size of the letters, in pixels.
 * @return float Pixels.
 */
function text_width( $text, $size ) {
	static $widths = array();
	if ( ! $widths ) {
		// Thousandths of the size of the letters.
		$groups = array(
			191  => "'",
			222  => 'ijl',
			260  => '|',
			278  => ' !,./:;I[\\]ft',
			333  => '()-`r',
			334  => '{}',
			355  => '"',
			389  => '*',
			469  => '^',
			500  => 'Jckvsxyz',
			556  => '#$0123456789?L_abdeghnopqu',
			584  => '+<=>~',
			611  => 'FTZ',
			667  => '&ABEKPSVXY',
			722  => 'CDHNRUw',
			778  => 'GOQ',
			833  => 'Mm',
			889  => '%',
			944  => 'W',
			1015 => '@',
		);
		foreach ( $groups as $width => $letters ) {
			$widths += array_fill_keys( str_split( $letters ), $width );
		}
		$widths += array(
			'–' => 556,
			'—' => 1000,
			'…' => 1000,
			'’' => 222,
			'‘' => 222,
			'“' => 333,
			'”' => 333,
			'·' => 333,
			'•' => 350,
			'»' => 556,
			'«' => 556,
		);
	}
	$total = 0;
	foreach ( (array) preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
		if ( ! isset( $widths[ $letter ] ) ) {
			$plain             = remove_accents( $letter );
			$widths[ $letter ] = isset( $widths[ $plain ] ) ? $widths[ $plain ] : ( strlen( $letter ) > 2 ? 1000 : 600 );
		}
		$total += $widths[ $letter ];
	}
	return $total * $size / 1000;
}

/**
 * The condition in the table for the pages that have something in common with another one of the same language.
 *
 * @param string $column title_hash, description_hash or words_hash.
 * @return string
 */
function twice_where( $column ) {
	$table = table();
	return "aside = 0 AND $column <> '' AND (lang, $column) IN (SELECT lang, $column FROM (SELECT lang, $column FROM $table WHERE aside = 0 AND $column <> '' GROUP BY lang, $column HAVING COUNT(*) > 1) AS twice)";
}

/**
 * What is looked for on every page.
 *
 * @return array[] Label, help, the condition in the table, and whether it is worth fixing first.
 */
function checks() {
	return array(
		'same_title'       => array(
			'label' => __( 'Same title as another page', 'openplug-seo' ),
			'help'  => __( 'In the results they can\'t be told apart, and search engines may show the wrong one.', 'openplug-seo' ),
			'where' => twice_where( 'title_hash' ),
			'fix'   => true,
			'order' => 'title',
		),
		'same_description' => array(
			'label' => __( 'Same description as another page', 'openplug-seo' ),
			'help'  => __( 'Say what is only on that page.', 'openplug-seo' ),
			'where' => twice_where( 'description_hash' ),
			'fix'   => true,
			'order' => 'description',
		),
		'same_words'       => array(
			'label' => __( 'Same search as another page', 'openplug-seo' ),
			'help'  => __( 'Two of your pages want to be found with the same words, and search engines have to choose. Give each its own, or make them one page.', 'openplug-seo' ),
			'where' => twice_where( 'words_hash' ),
			'fix'   => true,
			'order' => 'words',
		),
		'no_description'   => array(
			'label' => __( 'No description', 'openplug-seo' ),
			'help'  => __( 'There is no text to take it from: search engines choose a piece of the page by themselves.', 'openplug-seo' ),
			'where' => "aside = 0 AND description = ''",
			'fix'   => true,
		),
		'long_title'       => array(
			'label' => __( 'Title cut in the results', 'openplug-seo' ),
			'help'  => __( 'It is wider than the space it has. Put first the words that matter.', 'openplug-seo' ),
			'where' => 'aside = 0 AND long_title = 1',
			'fix'   => true,
		),
		'long_description' => array(
			'label' => __( 'Description cut in the results', 'openplug-seo' ),
			'help'  => __( 'Only those written by hand.', 'openplug-seo' ),
			'where' => 'aside = 0 AND long_description = 1',
			'fix'   => true,
		),
		'pictures'         => array(
			'label' => __( 'Pictures without a text', 'openplug-seo' ),
			'help'  => __( 'Who can\'t see them, and who searches for pictures, does not know what they show.', 'openplug-seo' ),
			'where' => 'aside = 0 AND pictures > 0',
			'fix'   => true,
		),
		'headings'         => array(
			'label' => __( 'Headings that skip a level', 'openplug-seo' ),
			'help'  => __( 'Such as a heading 4 right after a heading 2. Screen readers use them to move around the page.', 'openplug-seo' ),
			'where' => 'aside = 0 AND headings = 1',
			'fix'   => true,
		),
		'unfinished'       => array(
			'label' => __( 'Event, recipe, video or job with something missing', 'openplug-seo' ),
			'help'  => __( 'You said what the page is about, and search engines are not told until the form is complete. The editor says what is missing.', 'openplug-seo' ),
			'where' => 'aside = 0 AND unfinished = 1',
			'fix'   => true,
		),
		'lonely'           => array(
			'label' => __( 'No other page links to it', 'openplug-seo' ),
			'help'  => __( 'People and search engines reach it only from lists, or not at all. Under its name, "Where to link it" finds the pages that talk about it. Links added by a page builder are seen only after a look at the real pages, in the Overview.', 'openplug-seo' ),
			'where' => lonely_where(),
			'fix'   => false,
		),
		'low_score'        => array(
			'label' => __( 'Low score', 'openplug-seo' ),
			'help'  => __( 'Under 50: the page says little of what it wants to be found for. Open it: the panel SEO says what to change, the most useful first.', 'openplug-seo' ),
			'where' => '(' . grade_sql() . ') < ' . FAIR_SCORE,
			'fix'   => false,
		),
		'no_words'         => array(
			'label' => __( 'Without a score', 'openplug-seo' ),
			'help'  => __( 'Write what people would type to find the page, and it gets a score. Start from the pages that matter: a page of contacts or of privacy needs none.', 'openplug-seo' ),
			'where' => "kind = 'post' AND aside = 0 AND words = ''",
			'fix'   => false,
		),
		'automatic'        => array(
			'label' => __( 'Description taken from the text', 'openplug-seo' ),
			'help'  => __( 'It works. For the pages that matter most, one written by hand says it better.', 'openplug-seo' ),
			'where' => "aside = 0 AND written = 0 AND description <> ''",
			'fix'   => false,
		),
		'hidden'           => array(
			'label' => __( 'Hidden from search engines', 'openplug-seo' ),
			'help'  => __( 'By your choice, here or in the editor. Look at the list now and then.', 'openplug-seo' ),
			'where' => 'hidden = 1',
			'fix'   => false,
		),
	);
}

/**
 * Pages found by each check.
 *
 * @return int[] The names of the checks, and "all" and "problems": pages with at least one thing to fix.
 */
function count_checks() {
	global $wpdb;
	$known = get_transient( COUNTS );
	if ( is_array( $known ) && LIST_FORM === $known[0] ) {
		return $known[1];
	}
	$sums = array( 'COUNT(*) AS `all`' );
	$any  = array();
	foreach ( checks() as $name => $check ) {
		$sums[] = "COALESCE(SUM({$check['where']}), 0) AS $name";
		if ( $check['fix'] ) {
			$any[] = "({$check['where']})";
		}
	}
	$sums[] = 'COALESCE(SUM(' . implode( ' OR ', $any ) . '), 0) AS problems';
	$sums[] = 'COALESCE(ROUND(AVG(' . grade_sql() . ')), 0) AS score';
	$sums[] = 'COUNT(' . grade_sql() . ') AS scored';
	$query  = 'SELECT ' . implode( ', ', $sums ) . ' FROM ' . table();
	$loud   = $wpdb->suppress_errors();
	$counts = $wpdb->get_row( $query, ARRAY_A ); // phpcs:ignore WordPress.DB
	if ( ! $counts ) {
		// The table was left behind, as when only the tables of WordPress are moved.
		delete_option( CHECK );
		prepare_check();
		$counts = $wpdb->get_row( $query, ARRAY_A ); // phpcs:ignore WordPress.DB
	}
	$wpdb->suppress_errors( $loud );
	if ( ! $counts ) {
		return array_fill_keys( array_merge( array( 'all', 'problems', 'score', 'scored' ), array_keys( checks() ) ), 0 ) + array( 'lost' => 1 );
	}
	$counts = array_map( 'intval', $counts );
	set_transient( COUNTS, array( LIST_FORM, $counts ), HOUR_IN_SECONDS );
	return $counts;
}

/**
 * Where to fix what a check found.
 *
 * @param string $name Name of the check.
 * @return string
 */
function check_url( $name ) {
	return 'pictures' === $name ? settings()->url( 'pictures' ) : settings()->url( 'pages', array( 'show' => $name ) );
}

/**
 * What the summary of the week says: only when there is something to do.
 *
 * @param array[] $parts Parts of the summary.
 * @return array[]
 */
function weekly( $parts ) {
	if ( other_plugin() ) {
		return $parts;
	}
	$lines = array();
	if ( ! get_option( 'blog_public' ) ) {
		$lines[] = __( 'Search engines are asked to stay away from the whole site.', 'openplug-seo' );
	}
	$gone = gone();
	if ( $gone ) {
		$lines[] = gone_title( $gone ) . ' ' . gone_names( $gone );
	}
	$counts = count_checks();
	if ( $counts['problems'] ) {
		/* translators: 1: number of pages, 2: all the pages. */
		$lines[] = sprintf( _n( '%1$s page of %2$s can be better.', '%1$s pages of %2$s can be better.', $counts['problems'], 'openplug-seo' ), number_format_i18n( $counts['problems'] ), number_format_i18n( $counts['all'] ) );
		foreach ( wp_list_filter( checks(), array( 'fix' => true ) ) as $name => $check ) {
			if ( $counts[ $name ] ) {
				$lines[] = $check['label'] . ': ' . number_format_i18n( $counts[ $name ] );
			}
		}
	}
	$parts['openplug-seo'] = array(
		'name'       => __( 'SEO', 'openplug-seo' ),
		'url'        => admin_url( 'admin.php?page=openplug-seo' ),
		'capability' => 'manage_options',
		'lines'      => $lines,
	);
	return $parts;
}
