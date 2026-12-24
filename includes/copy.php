<?php
/**
 * Comes from another SEO plugin without losing anything: what to copy, how far it is, what is left out,
 * and the last step, turning the other plugin off.
 *
 * It copies a piece at a time, and goes on in the background: a big site has hundreds of thousands of fields.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const COPY       = 'openplug_seo_copy'; // Option with how far the copy is, and name of its event.
const LEFT_SHOWN = 20; // Pages listed by name, for each thing that stays behind.

add_action( 'admin_post_openplug_seo_copy', __NAMESPACE__ . '\\handle_copy' );
add_action( 'admin_post_openplug_seo_leave', __NAMESPACE__ . '\\handle_leave' );
add_action( 'admin_post_openplug_seo_sitemap', __NAMESPACE__ . '\\handle_sitemap' );
add_action( 'wp_ajax_openplug_seo_copy_step', __NAMESPACE__ . '\\ajax_copy' );

/**
 * The other SEO plugins that left something here. The one at work comes first.
 *
 * @return string[] ID => name.
 */
function others_here() {
	static $found = null;
	if ( null !== $found ) {
		return $found;
	}
	global $wpdb;
	$found  = array();
	$active = array();
	foreach ( others() as $id => $plugin ) {
		$keys = array_merge( array_values( $plugin['fields'] ), array_keys( bundles( $id ) ) );
		$here = false !== get_option( $plugin['option'] );
		if ( ! $here && $keys ) {
			$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$here = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key IN ($in) LIMIT 1", $keys ) ); // phpcs:ignore WordPress.DB
		}
		$here = $here || ( 'aioseo' === $id && has_table( 'aioseo_posts' ) );
		if ( defined( $plugin['constant'] ) ) {
			$active[ $id ] = $plugin['name'];
		} elseif ( $here ) {
			$found[ $id ] = $plugin['name'];
		}
	}
	$found = $active + $found;
	return $found;
}

/**
 * Whether a table is there.
 *
 * @param string $name Name without prefix.
 * @return bool
 */
function has_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $name ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * Name of the other SEO plugin at work, with the ID it has in others().
 *
 * @return array{0:string,1:string}|null
 */
function active_other() {
	foreach ( others() as $id => $plugin ) {
		if ( defined( $plugin['constant'] ) ) {
			return array( $id, $plugin['name'] );
		}
	}
	return null;
}

/**
 * How far the copy is, as saved now.
 *
 * @return array|null Null when nothing was ever copied.
 */
function copy_state() {
	wp_cache_delete( COPY, 'options' );
	$state = get_option( COPY );
	return is_array( $state ) ? $state : null;
}

/**
 * Starts to copy: the settings at once, then the texts.
 *
 * @param string $plugin  ID, as in others().
 * @param bool   $sitemap Whether the old address of the sitemap leads to the new one.
 */
function start_copy( $plugin, $sitemap ) {
	$lost     = array();
	$settings = import_settings( $plugin, $lost );
	if ( $sitemap ) {
		settings()->update( array( 'sitemap_old' => 1 ) );
	}
	if ( leads_pictures_away( $plugin ) && get_option( 'wp_attachment_pages_enabled' ) ) {
		update_option( 'wp_attachment_pages_enabled', 0 );
	}
	update_option(
		COPY,
		array(
			'plugin'     => $plugin,
			'task'       => 0,
			'last'       => 0,
			'texts'      => 0,
			'settings'   => $settings,
			'lost'       => $lost,
			'lost_total' => count( $lost ),
			'left'       => array(),
			'finished'   => 0,
		),
		false
	);
}

/**
 * Whether the other plugin leads the page that WordPress can make for each picture somewhere else. WordPress can do it
 * too: otherwise, once the plugin is off, search engines find hundreds of pages with a picture and nothing more.
 *
 * @param string $plugin ID, as in others().
 * @return bool
 */
function leads_pictures_away( $plugin ) {
	switch ( $plugin ) {
		case 'yoast':
			return (bool) reach( get_option( 'wpseo_titles' ), 'disable-attachment' );
		case 'rankmath':
			return 'on' === reach( get_option( 'rank-math-options-general' ), 'attachment_redirect_urls' );
		case 'aioseo':
			$to = reach( json_decode( (string) get_option( 'aioseo_options_dynamic' ), true ), 'searchAppearance.postTypes.attachment.redirectAttachmentUrls' );
			return $to && 'disabled' !== $to;
		case 'seopress':
			$all = get_option( 'seopress_advanced_option_name' );
			return reach( $all, 'seopress_advanced_advanced_attachments' ) || reach( $all, 'seopress_advanced_advanced_attachments_file' );
	}
	return false;
}

/**
 * Where the texts of a plugin are, one place after the other.
 *
 * @param string $plugin ID, as in others().
 * @return array[] Each with the way to read it, post or term, the key, and our field or fields.
 */
function copy_tasks( $plugin ) {
	$tasks = array();
	foreach ( others()[ $plugin ]['fields'] as $field => $key ) {
		$tasks[] = array( 'field', 'post', $key, $field );
		$tasks[] = array( 'field', 'term', $key, $field );
	}
	$main = array(
		'yoast'     => '_yoast_wpseo_primary_',
		'rankmath'  => 'rank_math_primary_',
		'seopress'  => '_seopress_robots_primary_term_',
		'framework' => '_primary_term_',
	);
	if ( isset( $main[ $plugin ] ) ) { // Each kind of category has its own.
		foreach ( array_diff( array_unique( array_map( __NAMESPACE__ . '\\main_taxonomy', array_keys( post_types() ) ) ), 'framework' === $plugin ? array( '' ) : array( '', 'category' ) ) as $taxonomy ) {
			$tasks[] = array( 'field', 'post', $main[ $plugin ] . $taxonomy, 'main_category' );
		}
	}
	foreach ( bundles( $plugin ) as $key => $fields ) {
		$tasks[] = array( 'bundle', 'post', $key, $fields );
		$tasks[] = array( 'bundle', 'term', $key, $fields );
	}
	if ( 'yoast' === $plugin ) {
		$tasks[] = array( 'terms', 'term', '', '' );
	} elseif ( 'aioseo' === $plugin && has_table( 'aioseo_posts' ) ) {
		$tasks[] = array( 'table', 'post', '', '' );
	}
	$tasks[] = array( 'blog', 'post', '', '' ); // Last: what that page says of its own comes first.
	return $tasks;
}

/**
 * Copies for a few seconds.
 *
 * @param int $seconds How long.
 * @return array|null How far it is.
 */
function run_copy( $seconds ) {
	if ( ! lock( COPY ) ) {
		return copy_state(); // Somebody else is at it.
	}
	$state = copy_state();
	$end   = time() + $seconds;
	$tasks = $state && ! $state['finished'] ? copy_tasks( $state['plugin'] ) : array();
	while ( isset( $tasks[ $state['task'] ] ) && time() < $end ) {
		$lost = array();
		$last = copy_piece( $tasks[ $state['task'] ], (int) $state['last'], $state['texts'], $lost, $state['plugin'] );
		if ( $last ) {
			$state['last'] = $last;
		} else {
			++$state['task'];
			$state['last'] = 0;
		}
		$state['lost_total'] += count( $lost );
		$state['lost']        = array_slice( array_merge( $state['lost'], $lost ), 0, 200 );
		update_option( COPY, $state, false );
		if ( function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}
	if ( $state && ! $state['finished'] ) {
		if ( isset( $tasks[ $state['task'] ] ) ) {
			wp_next_scheduled( COPY ) || wp_schedule_single_event( time() + 15, COPY );
		} else {
			$state['left']     = left_behind( $state['plugin'] );
			$state['finished'] = time();
			update_option( COPY, $state, false );
			wp_clear_scheduled_hook( COPY );
			start_check(); // Many pages at once have new texts.
		}
	}
	unlock( COPY );
	return $state;
}

/**
 * Copies the next 200 rows of a place.
 *
 * @param array  $task   One of copy_tasks().
 * @param int    $last   Where it had arrived.
 * @param int    $texts  Fields copied are added to it.
 * @param array  $lost   See keep().
 * @param string $plugin ID, as in others().
 * @return int Where it has arrived, or 0 when there is nothing more.
 */
function copy_piece( array $task, $last, &$texts, array &$lost, $plugin = '' ) {
	global $wpdb;
	list( $way, $kind, $name, $fields ) = $task;
	if ( 'blog' === $way ) {
		$blog = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		if ( $blog && get_post( $blog ) ) {
			$texts += keep( 'post', $blog, their_blog( $plugin ), false, $lost, $plugin );
		}
		return 0;
	}
	if ( 'terms' === $way ) {
		$all = array();
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			$all += is_array( $terms ) ? $terms : array();
		}
		ksort( $all );
		$fields = array(
			'title'              => 'wpseo_title',
			'description'        => 'wpseo_desc',
			'social_title'       => 'wpseo_opengraph-title',
			'social_description' => 'wpseo_opengraph-description',
			'image'              => 'wpseo_opengraph-image',
			'canonical'          => 'wpseo_canonical',
			'noindex'            => 'wpseo_noindex',
		);
		$done   = 0;
		foreach ( $all as $id => $theirs ) {
			if ( ! is_int( $id ) || $id <= $last ) {
				continue;
			}
			if ( is_array( $theirs ) && term_exists( $id ) ) {
				$texts += keep( 'term', $id, pick( $theirs, $fields ), false, $lost, $plugin );
			}
			$last = $id;
			if ( 200 === ++$done ) {
				return $last;
			}
		}
		return 0;
	}

	if ( 'table' === $way ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id LIMIT 200', $wpdb->prefix . 'aioseo_posts', $last ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $theirs ) {
			$last   = (int) $theirs['id'];
			$fields = array(
				'title'              => 'title',
				'description'        => 'description',
				'social_title'       => 'og_title',
				'social_description' => 'og_description',
				'image'              => 'og_image_custom_url',
				'canonical'          => 'canonical_url',
			);
			$phrases = json_decode( isset( $theirs['keyphrases'] ) ? (string) $theirs['keyphrases'] : '', true );
			if ( ! empty( $phrases['focus']['keyphrase'] ) ) {
				$fields['words']      = 'main_phrase';
				$theirs['main_phrase'] = $phrases['focus']['keyphrase'];
			}
			// Its choice about search engines counts only when it is not the default one.
			if ( empty( $theirs['robots_default'] ) ) {
				$fields                  += array( 'noindex' => 'robots_noindex' );
				$theirs['robots_noindex'] = empty( $theirs['robots_noindex'] ) ? 'index' : '1';
			}
			if ( get_post( (int) $theirs['post_id'] ) ) {
				$main     = isset( $theirs['primary_term'] ) ? json_decode( (string) $theirs['primary_term'], true ) : null;
				$taxonomy = main_taxonomy( (string) get_post_type( (int) $theirs['post_id'] ) );
				if ( isset( $main[ $taxonomy ] ) && is_array( $main ) ) {
					$fields['main_category'] = 'main';
					$theirs['main']          = $main[ $taxonomy ];
				}
				$texts += keep( 'post', (int) $theirs['post_id'], pick( $theirs, $fields ), true, $lost, $plugin );
			}
		}
		return count( $rows ) < 200 ? 0 : $last;
	}

	$table = 'post' === $kind ? $wpdb->postmeta : $wpdb->termmeta;
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, {$kind}_id AS id, meta_value AS value FROM {$table} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id LIMIT 200", $name, $last ) ); // phpcs:ignore WordPress.DB
	$ids   = array_map( 'intval', array_column( $rows, 'id' ) );
	'post' === $kind ? _prime_post_caches( $ids, false ) : update_termmeta_cache( $ids );
	foreach ( $rows as $row ) {
		$last  = (int) $row->meta_id;
		$value = maybe_unserialize( $row->value );
		if ( ( 'post' === $kind ? ! get_post( $row->id ) || wp_is_post_revision( $row->id ) : false ) || '' === $value ) {
			continue;
		}
		if ( 'bundle' === $way ) {
			if ( ! is_array( $value ) ) {
				continue;
			}
			if ( ! empty( $value['doctitle'] ) && empty( $value['title_no_blog_name'] ) ) {
				$value['doctitle'] = framework_title( $value['doctitle'] );
			}
			$values = pick( $value, $fields );
		} else {
			if ( '_genesis_title' === $name && 'post' === $kind && ! get_post_meta( $row->id, '_tsf_title_no_blogname', true ) ) {
				$value = framework_title( $value ); // Added by the other plugin when it shows the title.
			}
			$values = array( $fields => $value );
		}
		$texts += keep( $kind, (int) $row->id, $values, false, $lost, $plugin );
	}
	return count( $rows ) < 200 ? 0 : $last;
}

/**
 * What the other plugin did and OPSeo does not, so nobody finds out later.
 *
 * @param string $plugin ID, as in others().
 * @return array[] How many, and the IDs of the first pages, by name in left_words().
 */
function left_behind( $plugin ) {
	global $wpdb;
	$count = function ( $where, ...$values ) use ( $wpdb ) {
		$from = "FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type <> 'revision' WHERE $where";
		// phpcs:disable WordPress.DB -- The conditions are below.
		return array(
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.post_id) $from", $values ) ),
			array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id $from ORDER BY m.post_id DESC LIMIT %d", array_merge( $values, array( LEFT_SHOWN ) ) ) ) ),
		);
		// phpcs:enable
	};
	$like  = function ( $start ) use ( $wpdb ) {
		return $wpdb->esc_like( $start ) . '%';
	};
	$rows  = function ( $table, $where = '1=1' ) use ( $wpdb ) {
		if ( ! has_table( $table ) ) {
			return array( 0, array() );
		}
		$loud = $wpdb->suppress_errors(); // An old version of theirs may lack a column.
		// phpcs:disable WordPress.DB -- The conditions are below.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $wpdb->prefix . $table ) );
		$ids   = $total && 'aioseo_posts' === $table ? $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE $where ORDER BY post_id DESC LIMIT %d", $wpdb->prefix . $table, LEFT_SHOWN ) ) : array();
		// phpcs:enable
		$wpdb->suppress_errors( $loud );
		return array( $total, array_map( 'intval', $ids ) );
	};
	$is    = 'm.meta_key = %s AND m.meta_value = %s';
	$any   = "m.meta_key = %s AND m.meta_value <> ''";
	$found = array();
	switch ( $plugin ) {
		case 'yoast':
			$found['nofollow']  = $count( $is, '_yoast_wpseo_meta-robots-nofollow', '1' );
			$found['schema']    = $count( "m.meta_key IN (%s, %s) AND m.meta_value <> ''", '_yoast_wpseo_schema_page_type', '_yoast_wpseo_schema_article_type' );
			$found['x']         = $count( "m.meta_key IN (%s, %s) AND m.meta_value <> ''", '_yoast_wpseo_twitter-title', '_yoast_wpseo_twitter-description' );
			$redirects          = get_option( 'wpseo-premium-redirects-base' );
			$found['redirects'] = array( is_array( $redirects ) ? count( $redirects ) : 0, array() );
			break;
		case 'rankmath':
			$found['nofollow']  = $count( 'm.meta_key = %s AND m.meta_value LIKE %s', 'rank_math_robots', '%nofollow%' );
			$found['schema']    = $count( 'm.meta_key LIKE %s', $like( 'rank_math_schema_' ) );
			$found['x']         = $count( $is, 'rank_math_twitter_use_facebook', 'off' );
			$found['redirects'] = $rows( 'rank_math_redirections', "status = 'active'" );
			break;
		case 'aioseo':
			$found['nofollow']  = $rows( 'aioseo_posts', 'robots_default = 0 AND robots_nofollow = 1' );
			$found['x']         = $rows( 'aioseo_posts', "twitter_use_og = 0 AND (twitter_title <> '' OR twitter_description <> '')" );
			$found['redirects'] = $rows( 'aioseo_redirects' );
			$found['terms']     = $rows( 'aioseo_terms', "title <> '' OR description <> ''" );
			break;
		case 'seopress':
			$found['nofollow']  = $count( $is, '_seopress_robots_follow', 'yes' );
			$found['schema']    = $count( 'm.meta_key LIKE %s', $like( '_seopress_pro_rich_snippets' ) );
			$found['x']         = $count( "m.meta_key IN (%s, %s) AND m.meta_value <> ''", '_seopress_social_twitter_title', '_seopress_social_twitter_desc' );
			$found['redirects'] = $count( $is, '_seopress_redirections_enabled', 'yes' );
			break;
		case 'framework':
			$found['nofollow']  = $count( $is, '_genesis_nofollow', '1' );
			$found['x']         = $count( "m.meta_key IN (%s, %s) AND m.meta_value <> ''", '_twitter_title', '_twitter_description' );
			$found['redirects'] = $count( $any, 'redirect' );
			break;
		case 'slim':
			$redirects          = get_option( 'ss_redirects' );
			$found['redirects'] = array( is_array( $redirects ) ? count( $redirects ) : 0, array() );
			break;
	}
	return array_filter(
		$found,
		function ( $item ) {
			return $item[0] > 0;
		}
	);
}

/**
 * What left_behind() found, in words.
 *
 * @return string[]
 */
function left_words() {
	return array(
		'redirects' => __( 'Redirects from one address to another. They stop when you turn off the other plugin: write them again first in one for redirects, such as OPForward.', 'openplug-seo' ),
		'terms'     => __( 'Titles and descriptions of categories written with its paid version. Copy them by hand from there.', 'openplug-seo' ),
		'schema'    => __( 'Pages with structured data chosen by hand, such as recipes or questions. OPSeo writes the common ones: who runs the site, what the page is, products.', 'openplug-seo' ),
		'x'         => __( 'Pages with a text only for X. OPSeo gives every social network the same one.', 'openplug-seo' ),
		'nofollow'  => __( 'Pages that asked search engines not to follow their links. OPSeo has nothing like that: few sites need it.', 'openplug-seo' ),
	);
}

/**
 * How far the copy is, from 0 to 100.
 *
 * @param array $state From copy_state().
 * @return int
 */
function copy_progress( array $state ) {
	return $state['finished'] ? 100 : min( 99, (int) round( 100 * $state['task'] / max( 1, count( copy_tasks( $state['plugin'] ) ) ) ) );
}

/**
 * What was copied, in one sentence.
 *
 * @param array $state From copy_state().
 * @return string
 */
function copy_words( array $state ) {
	return sprintf(
		/* translators: 1: such as "5 texts of single pages", 2: such as "3 settings". */
		__( '%1$s and %2$s copied.', 'openplug-seo' ),
		/* translators: %s: number of texts. */
		sprintf( _n( '%s text of single pages', '%s texts of single pages', $state['texts'], 'openplug-seo' ), number_format_i18n( $state['texts'] ) ),
		/* translators: %s: number of settings. */
		sprintf( _n( '%s setting', '%s settings', $state['settings'], 'openplug-seo' ), number_format_i18n( $state['settings'] ) )
	);
}

/**
 * Prints the choice of what to copy: the plugin, when there are more, and the sitemap.
 *
 * @param string[] $found From others_here().
 * @param bool     $named Whether to say the name, when there is only one.
 */
function render_choice( array $found, $named = false ) {
	if ( count( $found ) > 1 ) {
		echo '<fieldset class="openplug-seo-choice"><legend><strong>' . esc_html__( 'Which one wrote what Google reads today?', 'openplug-seo' ) . '</strong></legend>';
		foreach ( $found as $id => $name ) {
			printf( '<label><input type="radio" name="from" value="%s"%s> %s</label><br>', esc_attr( $id ), checked( array_key_first( $found ), $id, false ), esc_html( defined( others()[ $id ]['constant'] ) ? /* translators: %s: name of a plugin. */ sprintf( __( '%s, active now', 'openplug-seo' ), $name ) : $name ) );
		}
		echo '</fieldset>';
	} else {
		echo '<input type="hidden" name="from" value="' . esc_attr( (string) array_key_first( $found ) ) . '">';
		if ( $named ) {
			/* translators: %s: name of a plugin. */
			echo '<p><strong>' . esc_html( sprintf( __( 'From %s:', 'openplug-seo' ), (string) reset( $found ) ) ) . '</strong></p>';
		}
	}
	echo '<ul class="openplug-seo-points"><li>' . esc_html__( 'Titles, descriptions, social texts and pictures, canonical addresses, and which pages are hidden.', 'openplug-seo' ) . '</li><li>' . esc_html__( 'The patterns of the titles, who runs the site, the codes that prove it is yours.', 'openplug-seo' ) . '</li><li>' . esc_html__( 'What you already wrote in OPSeo stays as it is. Nothing changes in the other plugin.', 'openplug-seo' ) . '</li><li>' . esc_html__( 'If the other plugin turns off the pages WordPress makes for single pictures, they are turned off in WordPress too.', 'openplug-seo' ) . '</li></ul>';
	echo '<p><label><input type="checkbox" name="sitemap" value="1" checked> ' . esc_html__( 'Lead the old address of the sitemap to the new one', 'openplug-seo' ) . '</label></p><p class="description">' . esc_html__( 'Google knows the old address: this way it finds the new one by itself.', 'openplug-seo' ) . '</p>';
}

/**
 * Starts the copy chosen in a form, and goes on for a few seconds.
 *
 * @return array|null How far it is, or null when there is nothing to copy.
 */
function copy_from_form() {
	// phpcs:disable WordPress.Security.NonceVerification -- Checked by who calls it.
	$found = others_here();
	$from  = isset( $_POST['from'] ) ? sanitize_key( $_POST['from'] ) : '';
	if ( ! isset( $found[ $from ] ) ) {
		return null;
	}
	start_copy( $from, ! empty( $_POST['sitemap'] ) );
	// phpcs:enable
	return run_copy( 8 );
}

/**
 * Prints the screen of the copy, inside the first tab.
 */
function render_copy() {
	$state = copy_state();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$again = isset( $_GET['again'] );
	$found = others_here();
	echo '<p><a href="' . esc_url( settings()->url( 'overview' ) ) . '">&larr; ' . esc_html__( 'Overview', 'openplug-seo' ) . '</a></p>';
	if ( ! $state || $again ) {
		if ( ! $found ) {
			settings()->nothing( __( 'Nothing to copy', 'openplug-seo' ), __( 'No other SEO plugin has left texts or settings on this site.', 'openplug-seo' ), settings()->url( 'pages' ), __( 'See titles and descriptions', 'openplug-seo' ) );
			return;
		}
		/* translators: %s: name of a plugin. */
		settings()->open_panel( count( $found ) > 1 ? __( 'Copy from another SEO plugin', 'openplug-seo' ) : sprintf( __( 'Copy from %s', 'openplug-seo' ), reset( $found ) ), __( 'So that Google goes on reading what it reads today.', 'openplug-seo' ) );
		echo '<div class="openplug-body">';
		settings()->open_form( 'openplug_seo_copy' );
		render_choice( $found );
		submit_button( __( 'Copy texts and settings', 'openplug-seo' ), 'primary', 'submit', false );
		echo '</form></div>';
		settings()->close_panel();
		return;
	}

	$active = active_other();
	if ( ! $state['finished'] ) {
		settings()->status( 'off', __( 'Copying your texts', 'openplug-seo' ), esc_html__( 'You can close this page: it goes on by itself.', 'openplug-seo' ) );
		render_job( 'openplug_seo_copy_step', copy_progress( $state ), copy_words( $state ), settings()->url( 'overview', array( 'copy' => 1 ) ), __( 'The server stopped answering. The copy goes on in the background.', 'openplug-seo' ), __( 'Texts copied', 'openplug-seo' ) );
	} elseif ( $active ) {
		render_leave( $active, copy_words( $state ) );
	} else {
		$nothing = ! $state['texts'] && ! $state['settings'];
		settings()->status( 'good', $nothing ? __( 'Everything was already here', 'openplug-seo' ) : __( 'Your texts are here', 'openplug-seo' ), esc_html( $nothing ? __( 'There was nothing to copy that OPSeo did not have.', 'openplug-seo' ) : copy_words( $state ) ) );
	}
	if ( $state['finished'] ) {
		if ( empty( $state['seen'] ) ) {
			update_option( COPY, array( 'seen' => 1 ) + $state, false );
		}
		render_lost( $state );
		if ( $found ) {
			echo '<p><a href="' . esc_url( settings()->url( 'overview', array( 'copy' => 1, 'again' => 1 ) ) ) . '">' . esc_html__( 'Copy again, or from another plugin', 'openplug-seo' ) . '</a></p>';
		}
	}
}

/**
 * Says that the other plugin can be turned off, with the button that does it.
 *
 * @param string[] $active From active_other().
 * @param string   $words  What was copied.
 */
function render_leave( array $active, $words ) {
	$can = current_user_can( 'deactivate_plugins' );
	settings()->status(
		'warning',
		/* translators: %s: name of a plugin. */
		sprintf( __( 'One step left: turn off %s', 'openplug-seo' ), $active[1] ),
		/* translators: %s: name of a plugin. */
		esc_html( $words . ' ' . sprintf( __( 'As long as %s is active OPSeo prints nothing, so your pages never have two titles.', 'openplug-seo' ), $active[1] ) . ( $can ? '' : ' ' . __( 'Ask who looks after the plugins of the site to do it.', 'openplug-seo' ) ) ),
		array(),
		$can ? function () use ( $active ) {
			settings()->open_form( 'openplug_seo_leave' );
			/* translators: %s: name of a plugin. */
			$question = sprintf( __( 'Turn off %s? OPSeo takes its place at once. Its data stay in the database: you can turn it on again.', 'openplug-seo' ), $active[1] );
			/* translators: %s: name of a plugin. */
			printf( '<button type="submit" class="button button-primary" data-openplug-confirm="%s" data-openplug-yes="%s">%s</button></form>', esc_attr( $question ), esc_attr__( 'Yes, turn it off', 'openplug-seo' ), esc_html( sprintf( __( 'Turn off %s', 'openplug-seo' ), $active[1] ) ) );
		} : null
	);
}

/**
 * Prints the pages where something stays behind, closed.
 *
 * @param int[] $ids   The first of them.
 * @param int   $total How many they are.
 */
function render_left( array $ids, $total ) {
	_prime_post_caches( $ids, false );
	$posts = array_filter( array_map( 'get_post', $ids ) );
	if ( ! $posts ) {
		return;
	}
	echo '<details><summary>' . esc_html( _n( 'See which page', 'See which pages', count( $posts ), 'openplug-seo' ) ) . '</summary><ul>';
	foreach ( $posts as $post ) {
		$name = '' !== $post->post_title ? plain( $post->post_title ) : __( '(no title)', 'openplug-seo' );
		$link = get_edit_post_link( $post, 'raw' );
		echo '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</li>';
	}
	echo '</ul>';
	if ( $total > count( $ids ) ) {
		/* translators: %s: number of pages. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Only the first %s are listed.', 'openplug-seo' ), number_format_i18n( count( $ids ) ) ) ) . '</p>';
	}
	echo '</details>';
}

/**
 * A text with codes as a person reads it: the result on its page, or the names of the pieces.
 *
 * @param string                    $text   Text with codes such as {title}.
 * @param string                    $kind   post, term or setting.
 * @param \WP_Post|\WP_Term|null    $object Its page.
 * @return string HTML.
 */
function readable( $text, $kind, $object ) {
	if ( '' === $text ) {
		return '<em>' . esc_html__( 'the usual one', 'openplug-seo' ) . '</em>';
	}
	if ( $object ) {
		return esc_html( fill_with( $text, texts_values( $kind, $object ) ) );
	}
	$words = piece_words();
	return preg_replace_callback(
		'/\{[a-z_]+\}/',
		function ( $found ) use ( $words ) {
			return isset( $words[ $found[0] ] ) ? '<span class="openplug-tag">' . esc_html( $words[ $found[0] ] ) . '</span>' : $found[0];
		},
		esc_html( $text )
	);
}

/**
 * Prints what was not copied, or not whole.
 *
 * @param array $state From copy_state().
 */
function render_lost( array $state ) {
	if ( $state['left'] ) {
		settings()->open_panel( __( 'What stays behind', 'openplug-seo' ), __( 'The other plugin did this, and OPSeo does not.', 'openplug-seo' ) );
		echo '<div class="openplug-body"><ul class="openplug-seo-points">';
		foreach ( array_intersect_key( left_words(), $state['left'] ) as $name => $text ) {
			list( $total, $ids ) = $state['left'][ $name ];
			echo '<li><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong> &middot; ' . esc_html( $text );
			render_left( $ids, $total );
			echo '</li>';
		}
		echo '</ul></div>';
		settings()->close_panel();
	}
	if ( ! $state['lost'] ) {
		return;
	}
	/* translators: %s: number of texts. */
	settings()->open_panel( sprintf( _n( '%s text to look at', '%s texts to look at', $state['lost_total'], 'openplug-seo' ), number_format_i18n( $state['lost_total'] ) ), __( 'They had a piece that OPSeo does not know. The rest was copied without it.', 'openplug-seo' ) );
	echo '<div class="openplug-body openplug-seo-scroll"><table class="widefat striped openplug-seo-lost"><thead><tr><th scope="col">' . esc_html__( 'Where', 'openplug-seo' ) . '</th><th scope="col">' . esc_html__( 'It was', 'openplug-seo' ) . '</th><th scope="col">' . esc_html__( 'It is now', 'openplug-seo' ) . '</th></tr></thead><tbody>';
	$ids = array( 'post' => array(), 'term' => array(), 'setting' => array() );
	foreach ( $state['lost'] as $item ) {
		$ids[ $item[0] ][] = $item[1];
	}
	_prime_post_caches( $ids['post'], false );
	_prime_term_caches( $ids['term'] );
	$fields = field_groups();
	$fields = array_merge( $fields['search']['fields'], $fields['social']['fields'] );
	foreach ( $state['lost'] as $item ) {
		list( $kind, $id, $key, $theirs, $ours ) = $item;
		$object = null;
		if ( 'setting' === $kind ) {
			$name  = 'separator' === $key ? __( 'Separator', 'openplug-seo' ) : __( 'Pattern in the settings', 'openplug-seo' );
			$link  = settings()->url( 'settings' ) . '#openplug-' . str_replace( '_', '-', $key );
			$field = 'separator' === $key ? '' : ( false === strpos( $key, 'title' ) ? __( 'Description', 'openplug-seo' ) : __( 'Title', 'openplug-seo' ) );
		} else {
			$object = 'post' === $kind ? get_post( $id ) : get_term( $id );
			if ( ! $object || is_wp_error( $object ) ) {
				continue;
			}
			$name  = plain( 'post' === $kind ? $object->post_title : $object->name );
			$link  = 'post' === $kind ? get_edit_post_link( $id, 'raw' ) : get_edit_term_link( $id );
			$field = isset( $fields[ $key ] ) ? $fields[ $key ][0] : $key;
		}
		$name = '' !== $name ? $name : __( '(no title)', 'openplug-seo' );
		printf( '<tr><td data-label="%s"><a href="%s">%s</a><br>%s</td><td data-label="%s">%s</td><td data-label="%s">%s</td></tr>', esc_attr__( 'Where', 'openplug-seo' ), esc_url( (string) $link ), esc_html( $name ), esc_html( $field ), esc_attr__( 'It was', 'openplug-seo' ), esc_html( $theirs ), esc_attr__( 'It is now', 'openplug-seo' ), readable( $ours, $kind, $object ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	}
	echo '</tbody></table>';
	if ( $state['lost_total'] > count( $state['lost'] ) ) {
		/* translators: %s: number of texts. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Only the first %s are listed.', 'openplug-seo' ), number_format_i18n( count( $state['lost'] ) ) ) ) . '</p>';
	}
	echo '</div>';
	settings()->close_panel();
}

/**
 * Prints the progress of a job that goes on by itself.
 *
 * @param string $action  Name of the Ajax action.
 * @param int    $done    From 0 to 100.
 * @param string $text    How far it is, in words.
 * @param string $back    Where to go when it is done.
 * @param string $stopped What to say if the server does not answer.
 * @param string $label   What is counted, for screen readers.
 */
function render_job( $action, $done, $text, $back, $stopped, $label ) {
	wp_enqueue_script( 'openplug-seo-progress', plugins_url( 'progress.js', __FILE__ ), array(), VERSION, true );
	$job = array(
		'url'     => admin_url( 'admin-ajax.php' ),
		'action'  => $action,
		'nonce'   => wp_create_nonce( $action ),
		'back'    => $back,
		'stopped' => $stopped,
	);
	echo '<div class="card openplug-panel" data-openplug-job="' . esc_attr( wp_json_encode( $job ) ) . '"><div class="openplug-body"><p><progress max="100" value="' . (int) $done . '" aria-label="' . esc_attr( $label ) . '"></progress></p><p role="status">' . esc_html( $text ) . '</p></div></div>';
}

/**
 * Starts the copy from its screen.
 */
function handle_copy() {
	settings()->verify( 'openplug_seo_copy' );
	if ( ! copy_from_form() ) {
		settings()->finish( 'overview', __( 'Nothing to copy: no data of another plugin was found.', 'openplug-seo' ), 'info' );
	}
	settings()->finish( 'overview', '', 'success', array( 'copy' => 1 ) );
}

/**
 * Goes on with the copy while the page is open.
 */
function ajax_copy() {
	check_ajax_referer( 'openplug_seo_copy_step' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'done' => false, 'progress' => 0, 'message' => __( 'You are not allowed to do this.', 'openplug-seo' ) ), 403 );
	}
	$state = run_copy( 2 );
	wp_send_json_success(
		array(
			'done'     => ! $state || $state['finished'],
			'progress' => $state ? copy_progress( $state ) : 100,
			'message'  => $state ? copy_words( $state ) : '',
		)
	);
}

/**
 * Turns the other plugin off.
 */
function handle_leave() {
	settings()->verify( 'openplug_seo_leave' );
	$active = active_other();
	if ( ! $active || ! current_user_can( 'deactivate_plugins' ) ) {
		settings()->finish( 'overview', $active ? __( 'You are not allowed to do this.', 'openplug-seo' ) : '', 'error' );
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$files   = array_values( array_filter( array_reverse( others()[ $active[0] ]['files'] ), 'is_plugin_active' ) ); // The paid part first: it needs the other.
	$network = array_filter( $files, 'is_plugin_active_for_network' );
	if ( ! $files || ( $network && ! current_user_can( 'manage_network_plugins' ) ) ) {
		/* translators: %s: name of a plugin. */
		settings()->finish( 'overview', sprintf( __( '%s could not be turned off from here. Do it from the Plugins page: nothing has changed.', 'openplug-seo' ), $active[1] ), 'error' );
	}
	deactivate_plugins( $files );
	delete_transient( 'openplug_seo_repaired' ); // See repair_addresses().
	if ( array_filter( $files, 'is_plugin_active' ) ) {
		/* translators: %s: name of a plugin. */
		settings()->finish( 'overview', sprintf( __( '%s could not be turned off from here. Do it from the Plugins page: nothing has changed.', 'openplug-seo' ), $active[1] ), 'error' );
	}
	start_check();
	/* translators: %s: name of a plugin. */
	settings()->finish( 'overview', sprintf( __( '%s is off. From now on OPSeo writes what search engines read. If you have a page cache, empty it.', 'openplug-seo' ), $active[1] ) );
}

/**
 * Leads the old address of the sitemap to the new one.
 */
function handle_sitemap() {
	settings()->verify( 'openplug_seo_sitemap' );
	settings()->update( array( 'sitemap_old' => 1 ) );
	settings()->finish( 'overview', __( 'Done: the old addresses of the sitemap lead to the new one.', 'openplug-seo' ) );
}
