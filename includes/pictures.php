<?php
/**
 * The pictures without a text on every page, and how a text gets on the pages where the picture is.
 *
 * The check of the pages fills in the list. A text goes in the Media Library and in the pages, only where
 * there was none, and each page keeps its version of before among its revisions.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// Name of the event that goes on with the texts still to write, and beginning of the options that hold them: one for
// each save. Who saves never touches the one that somebody else is working on.
const PICTURES = 'openplug_seo_pictures';

// What there is to do for a picture.
const TO_WRITE   = 0;
const DECORATION = 1;
const BY_HAND    = 2; // It is in a block or a shortcode of another plugin, which keeps the text in its own way.

add_action( PICTURES, __NAMESPACE__ . '\\write_waiting' );
foreach ( array( 'added', 'updated', 'deleted' ) as $openplug_seo_action ) {
	add_action(
		$openplug_seo_action . '_post_meta',
		function ( $meta, $id, $key ) {
			if ( '_thumbnail_id' === $key ) {
				touched( 'post', $id );
			} elseif ( '_wp_attachment_image_alt' === $key ) {
				touch_pages_with( picture_key( $id, '' ) );
			}
		},
		10,
		3
	);
}
unset( $openplug_seo_action );

/**
 * Table with the pictures that lack a text, one row for each page they are on.
 *
 * @return string
 */
function pictures_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_seo_pictures';
}

/**
 * Name of a picture in the list. Those of the Media Library come first when sorted, the newest before.
 *
 * @param int    $attachment ID in the Media Library, or 0.
 * @param string $src        Its address.
 * @return string
 */
function picture_key( $attachment, $src ) {
	return $attachment ? sprintf( 'b%020d', $attachment ) : 'a' . md5( $src );
}

/**
 * Checks again the pages where a picture is.
 *
 * @param string $key From picture_key().
 */
function touch_pages_with( $key ) {
	global $wpdb;
	$state = get_option( CHECK );
	if ( ! is_array( $state ) || LIST_FORM !== $state['version'] ) {
		return;
	}
	// More than 200 start the whole check, in the background.
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT object FROM %i WHERE state IN (0, 1, 2) AND picture = %s LIMIT 201', pictures_table(), $key ) ) as $id ) { // phpcs:ignore WordPress.DB
		touched( 'post', $id );
	}
}

/**
 * Divides a text so that the shortcodes with a picture among their settings, as in [box image="<img ...>"], are alone:
 * a quote written in there would close the setting.
 *
 * @param string $text Text.
 * @return string[] One text, and one shortcode, in turns.
 */
function split_shortcodes( $text ) {
	if ( false === strpos( $text, '[' ) || false === stripos( $text, '<img' ) ) {
		return array( $text );
	}
	$found  = array( '' );
	$pieces = preg_split( '/(\[[a-z][\w-]*\s(?:[^\[\]"\']++|"[^"]*+"|\'[^\']*+\')*+\])/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( false === $pieces ? array( $text ) : $pieces as $place => $piece ) {
		$before = stristr( $piece, '<img', true );
		if ( $place % 2 && false !== $before && false !== strpos( $before, '=' ) ) {
			array_push( $found, $piece, '' );
		} else {
			$found[ count( $found ) - 1 ] .= $piece;
		}
	}
	return $found;
}

/**
 * Splits a text at the comments that say where blocks begin and end.
 *
 * @param string $html Content of a post.
 * @return array[] Each with the text, the name of the block it is in, and where that block begins among the pieces.
 */
function split_blocks( $html ) {
	$pieces = false === strpos( $html, '<!-- wp:' ) ? false : preg_split( '/(<!--\s+\/?wp:[a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?\s+(?:\{.*?\}\s+)?\/?-->)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$found  = array();
	$open   = array();
	foreach ( false === $pieces ? array( $html ) : $pieces as $place => $text ) {
		$mark = $place % 2 && preg_match( '/^<!--\s+(\/?)wp:(\S+)/', $text, $name );
		if ( $mark && '' !== $name[1] ) {
			array_pop( $open );
		}
		$in = end( $open );
		foreach ( $place % 2 ? array( $text ) : split_shortcodes( $text ) as $turn => $part ) {
			$found[] = array( $part, $turn % 2 ? 'shortcode' : ( $in ? $in[0] : '' ), $in ? $in[1] : -1 );
		}
		if ( $mark && '' === $name[1] && ! preg_match( '/\/-->$/', $text ) ) {
			$open[] = array( $name[2], count( $found ) - 1 );
		}
	}
	return $found;
}

/**
 * Which picture a tag shows.
 *
 * @param \WP_HTML_Tag_Processor $tags Stopped on an IMG.
 * @return array{0:string,1:int,2:string}|null Name in the list, ID in the Media Library and address. Null when it has a text, needs none, or nobody can say which one it is.
 */
function picture_without_text( $tags ) {
	$alt = $tags->get_attribute( 'alt' );
	if ( ( is_string( $alt ) && '' !== trim( $alt ) ) || 'true' === $tags->get_attribute( 'aria-hidden' ) || in_array( $tags->get_attribute( 'role' ), array( 'presentation', 'none' ), true ) ) {
		return null;
	}
	$src = $tags->get_attribute( 'src' );
	$src = is_string( $src ) ? $src : '';
	if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
		// Loaded late: the real address waits elsewhere, and here there is an empty picture, the same for all.
		$late = array_filter( array( $tags->get_attribute( 'data-src' ), $tags->get_attribute( 'data-lazy-src' ), $tags->get_attribute( 'data-original' ) ), 'is_string' );
		$src  = $late ? (string) reset( $late ) : '';
		if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
			return null;
		}
	}
	$id = preg_match( '/(?:^|\s)wp-image-(\d{1,18})(?:\s|$)/', (string) $tags->get_attribute( 'class' ), $found ) ? (int) $found[1] : 0;
	if ( $id ) {
		// The number is written in the page. In a page copied from another site, it is another picture here.
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		$stem = preg_replace( '/(?:-e\d{10,})?(?:-scaled|-rotated)?\.\w+$/', '', wp_basename( $file ) );
		$id   = '' !== $stem && 0 === strpos( rawurldecode( wp_basename( (string) strtok( $src, '?' ) ) ), $stem ) ? $id : 0;
	}
	return array( picture_key( $id, $src ), $id, $src );
}

/**
 * Whether the text of a picture can be written in the page without breaking the block it is in.
 *
 * @param string $block Name of the block, or empty outside of blocks.
 * @return bool
 */
function can_write_in( $block ) {
	return in_array( $block, array( '', 'image', 'cover', 'gallery', 'media-text', 'html', 'freeform', 'paragraph', 'heading', 'list', 'list-item', 'quote', 'table' ), true );
}

/**
 * Pictures of a post without a text: those in its content and its featured image.
 *
 * @param \WP_Post $post  Post.
 * @param array[]  $found Pictures in the content, from look_inside().
 * @return array[] By name in the list: ID in the Media Library, address, what to do.
 */
function pictures_of( $post, array $found ) {
	$featured = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
	if ( $featured && 'attachment' === get_post_type( $featured ) && '' === trim( (string) get_post_meta( $featured, '_wp_attachment_image_alt', true ) ) ) {
		$found += array( picture_key( $featured, '' ) => array( $featured, '', TO_WRITE ) );
	}
	if ( ! $found ) {
		return array();
	}
	$here = get_post_meta( $post->ID, META . 'decoration' ); // Those that are not in the Media Library.
	foreach ( $found as $key => $picture ) {
		if ( $picture[0] ? get_post_meta( $picture[0], META . 'decoration', true ) : in_array( $key, $here, true ) ) {
			$found[ $key ][2] = DECORATION;
		}
	}
	return $found;
}

/**
 * Remembers the pictures of a page.
 *
 * @param int     $id       Post ID.
 * @param array[] $pictures From pictures_of().
 */
function note_pictures( $id, array $pictures ) {
	global $wpdb;
	$table = pictures_table();
	$wpdb->delete( $table, array( 'object' => $id ) ); // phpcs:ignore WordPress.DB
	foreach ( array_chunk( $pictures, 100, true ) as $some ) {
		$rows = array();
		foreach ( $some as $key => $picture ) {
			$rows[] = $wpdb->prepare( '(%d, %s, %d, %s, %d)', $id, $key, $picture[0], strlen( $picture[1] ) > 2000 ? '' : $picture[1], $picture[2] );
		}
		$wpdb->query( "INSERT INTO $table (object, picture, attachment, src, state) VALUES " . implode( ', ', $rows ) ); // phpcs:ignore WordPress.DB -- Prepared above.
	}
}

/**
 * Writes the texts in the content of a page. Everything else stays as it is, to the letter.
 *
 * @param string   $html  Content.
 * @param string[] $texts Text by name of the picture; empty for what only decorates.
 * @return string
 */
function write_texts( $html, array $texts ) {
	$pieces = split_blocks( $html );
	foreach ( $pieces as $place => $piece ) {
		if ( false === stripos( $piece[0], '<img' ) || ! can_write_in( $piece[1] ) ) {
			continue;
		}
		$tags = new \WP_HTML_Tag_Processor( $piece[0] );
		while ( $tags->next_tag( 'IMG' ) ) {
			$picture = picture_without_text( $tags );
			if ( ! $picture || ! isset( $texts[ $picture[0] ] ) ) {
				continue;
			}
			$text = $texts[ $picture[0] ];
			if ( 'cover' === $piece[1] && '' !== $text ) {
				// This block keeps the text also in its own settings: the two must say the same.
				$start = $pieces[ $piece[2] ][0];
				if ( ! preg_match( '/^<!--\s+wp:cover\s+\{(?=.)/s', $start, $head ) || false !== strpos( $start, '"alt":' ) ) {
					continue;
				}
				$pieces[ $piece[2] ][0] = $head[0] . substr( serialize_block_attributes( array( 'alt' => $text ) ), 1, -1 ) . ',' . substr( $start, strlen( $head[0] ) );
			}
			if ( '' !== $text || ! is_string( $tags->get_attribute( 'alt' ) ) ) {
				$tags->set_attribute( 'alt', $text );
			}
		}
		$pieces[ $place ][0] = $tags->get_updated_html();
	}
	return implode( '', array_column( $pieces, 0 ) );
}

/**
 * Saves the texts of some pictures: first in the Media Library, then on the pages.
 *
 * @param string[] $texts Text by name in the list; empty for what only decorates.
 * @return array{pages:int,busy:int,left:bool} Pages changed, pages open in the editor of somebody, whether it goes on in the background.
 */
function save_texts_of( array $texts ) {
	global $wpdb;
	foreach ( $texts as $key => $text ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object, attachment FROM %i WHERE state IN (0, 1, 2) AND picture = %s', pictures_table(), $key ) ); // phpcs:ignore WordPress.DB
		$file = $rows ? (int) $rows[0]->attachment : 0;
		$at   = $file ? array( $file ) : array_map( 'intval', array_column( $rows, 'object' ) );
		foreach ( $at as $id ) {
			$file ? delete_post_meta( $id, META . 'decoration' ) : delete_post_meta( $id, META . 'decoration', $key );
			if ( '' === $text ) {
				add_post_meta( $id, META . 'decoration', $file ? '1' : $key );
			}
		}
		if ( $file && '' !== $text && '' === trim( (string) get_post_meta( $file, '_wp_attachment_image_alt', true ) ) ) {
			update_post_meta( $file, '_wp_attachment_image_alt', wp_slash( $text ) );
		}
	}
	add_option(
		PICTURES . '_' . wp_generate_password( 12, false ),
		array(
			'texts' => $texts,
			'last'  => 0,
			'user'  => get_current_user_id(),
		),
		'',
		false
	);
	return write_waiting( 10 );
}

/**
 * The texts still to put on the pages: those saved last come first, so that they win over older ones for the same picture.
 *
 * @return array{0:string,1:array}|null Name of the option and its value, as saved now.
 */
function waiting_job() {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 1", $wpdb->esc_like( PICTURES . '_' ) . '%' ) ); // phpcs:ignore WordPress.DB -- Another process may have just written it.
	return $row ? array( $row->option_name, (array) maybe_unserialize( $row->option_value ) ) : null;
}

/**
 * Makes sure that the texts go on by themselves.
 *
 * @param int $wait Seconds from now, if nothing is planned yet.
 */
function go_on_later( $wait = 10 ) {
	wp_next_scheduled( PICTURES ) || wp_schedule_single_event( time() + $wait, PICTURES );
}

/**
 * Writes the texts that wait on the pages where they belong, for a few seconds. Then it goes on by itself.
 *
 * @param int $seconds How long.
 * @return array{pages:int,busy:int,left:bool} See save_texts_of().
 */
function write_waiting( $seconds = 20 ) {
	global $wpdb;
	$answer = array(
		'pages' => 0,
		'busy'  => 0,
		'left'  => false,
	);
	if ( ! lock( PICTURES ) ) {
		$answer['left'] = true;
		go_on_later(); // Who is at work may be about to stop.
		return $answer;
	}
	require_once ABSPATH . 'wp-admin/includes/post.php'; // For who is writing on a page now.
	// Planned before starting: if the server stops this one, or WordPress writes over the plans of another, it goes on.
	go_on_later( MINUTE_IN_SECONDS );
	$end   = time() + ( $seconds ? $seconds : 20 );
	$round = check_state();
	$round = $round ? (int) $round['round'] : 0;
	// Read again at each turn: more texts may have come.
	for ( $waiting = waiting_job(); $waiting; $waiting = waiting_job() ) {
		list( $option, $job ) = $waiting;
		if ( empty( $job['texts'] ) ) {
			delete_option( $option );
			continue;
		}
		$names = array_map( 'strval', array_keys( $job['texts'] ) );
		$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		// phpcs:ignore WordPress.DB
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(object) FROM %i WHERE state IN (0, 1, 2) AND picture IN ($in) AND object > %d", array_merge( array( pictures_table() ), $names, array( $job['last'] ) ) ) );
		if ( ! $id ) {
			delete_option( $option );
			continue;
		}
		if ( time() >= $end ) {
			$answer['left'] = true;
			break;
		}
		$job['last'] = $id; // Before the page: if it kills the process, the next one goes past it.
		update_option( $option, $job, false );
		$done = write_on_page( $id, $job['texts'], (int) $job['user'] );
		check_page( 'post', $id, $round );
		$answer['pages'] += 'done' === $done ? 1 : 0;
		$answer['busy']  += 'busy' === $done ? 1 : 0;
	}
	delete_transient( COUNTS );
	wp_clear_scheduled_hook( PICTURES );
	unlock( PICTURES );
	if ( waiting_job() ) { // Those that are left, or that came while this one was closing.
		go_on_later();
	}
	return $answer;
}

/**
 * Writes the texts on one page.
 *
 * @param int      $id    Post ID.
 * @param string[] $texts Text by name of the picture.
 * @param int      $user  Who wrote them.
 * @return string done, busy when somebody is writing on it, or empty.
 */
function write_on_page( $id, array $texts, $user ) {
	$post = get_post( $id );
	if ( ! $post || ! user_can( $user, 'edit_post', $id ) ) {
		return '';
	}
	$html = write_texts( $post->post_content, $texts );
	return $html === $post->post_content ? '' : save_content( $post, $html );
}

/**
 * Saves a page of which only a small and safe piece has changed: the text of a picture, a link. The page as it was
 * stays among its revisions.
 *
 * @param \WP_Post $post Post. Who asks has already been checked.
 * @param string   $html New content.
 * @return string done, busy when somebody is writing on it, or empty when it was not saved.
 */
function save_content( $post, $html ) {
	$id = $post->ID;
	if ( wp_check_post_lock( $id ) ) {
		return 'busy';
	}
	wp_save_post_revision( $id ); // The page as it was. Nothing happens if it is already there.
	// Who can't write every kind of HTML would lose the code others have put in the page. Here it stays as it was.
	$strict = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	$strict && kses_remove_filters();
	$saved = wp_update_post(
		wp_slash(
			array(
				'ID'           => $id,
				'post_content' => $html,
			)
		)
	);
	$strict && kses_init_filters();
	return $saved ? 'done' : '';
}

/**
 * How many pictures there are to write, that only decorate, and to change by hand.
 *
 * @return int[] By TO_WRITE, DECORATION and BY_HAND.
 */
function count_pictures() {
	global $wpdb;
	$counts = array( 0, 0, 0 );
	$loud   = $wpdb->suppress_errors();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT state, COUNT(DISTINCT picture) AS total FROM %i GROUP BY state', pictures_table() ) ) as $row ) { // phpcs:ignore WordPress.DB
		$counts[ (int) $row->state ] = (int) $row->total;
	}
	$wpdb->suppress_errors( $loud );
	return $counts;
}

/**
 * Takes back "Only decoration" from a picture: it asks for a text again.
 *
 * @param string $key Name in the list.
 */
function undecorate( $key ) {
	global $wpdb;
	if ( 'b' === $key[0] ) {
		delete_post_meta( (int) substr( $key, 1 ), META . 'decoration' );
	} else {
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT object FROM %i WHERE state = 1 AND picture = %s', pictures_table(), $key ) ) as $id ) { // phpcs:ignore WordPress.DB
			delete_post_meta( (int) $id, META . 'decoration', $key );
		}
	}
	touch_pages_with( $key );
}
