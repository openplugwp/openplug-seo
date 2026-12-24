<?php
/**
 * Links suggested between the pages: a page that names another one, and does not link to it. Only where the words
 * are really in the text: better few and right. Nothing is added until somebody presses the button.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// Where a link can go: the text itself, not titles, buttons and code.
const LINKABLE = array( '', 'paragraph', 'list', 'list-item', 'quote', 'freeform', 'classic', 'group', 'column', 'columns' );

// Where a name starts and ends: not inside another word, nor in an address written in the text, such as /olive-oil/ or olive_oil.pdf.
const NAME_START = '(?<![\p{L}\p{N}\/@=_-])(?<!\p{L}\.)';
const NAME_END   = '(?![\p{L}\p{N}\/@=_-]|\.\p{L})';

add_action( 'wp_ajax_openplug_seo_links', __NAMESPACE__ . '\\ajax_links' );
add_action( 'admin_post_openplug_seo_add_link', __NAMESPACE__ . '\\handle_add_link' );

/**
 * Goes through the pieces of text of a page where a link can go, until one is changed.
 *
 * @param string   $content Content of a post.
 * @param callable $look    Gets a piece, returns its new HTML or null to go on.
 * @return string Content, changed or not.
 */
function walk_text( $content, $look ) {
	$out  = '';
	$done = false;
	foreach ( split_blocks( $content ) as $piece ) {
		if ( $done || ! in_array( $piece[1], LINKABLE, true ) || 0 === strpos( $piece[0], '<!-- ' ) ) {
			$out .= $piece[0];
			continue;
		}
		$inside = 0;
		$parts  = preg_split( '/(<!--.*?-->|<[^>]+>|\[[^\]]*\])/s', $piece[0], -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( false === $parts ? array( $piece[0] ) : $parts as $place => $part ) {
			if ( $place % 2 ) {
				if ( preg_match( '#^<(/?)(?:a|h[1-6]|script|style|code|pre|button|textarea|select|svg|figcaption)\b#i', $part, $tag ) ) {
					$inside = max( 0, $inside + ( '' === $tag[1] ? 1 : -1 ) );
				}
			} elseif ( ! $done && ! $inside && '' !== trim( $part ) ) {
				$new = call_user_func( $look, $part );
				if ( is_string( $new ) ) {
					$part = $new;
					$done = true;
				}
			}
			$out .= $part;
		}
	}
	return $out;
}

/**
 * The words a page can be named with: its title, the parts of it, and the words of its address.
 *
 * @param string $name Title.
 * @param string $slug Last part of the address.
 * @return array[] Expression to look for and longest word, from the longest name to the shortest.
 */
function phrases_of( $name, $slug = '' ) {
	$texts   = preg_split( '/\s*[|:–—•·]\s*|\s+-\s+/u', $name );
	$texts   = array_merge( array( $name ), false === $texts ? array() : $texts, array( str_replace( '-', ' ', rawurldecode( $slug ) ) ) );
	$phrases = array();
	foreach ( $texts as $text ) {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		// One short word is in every text, and a whole sentence is in none.
		if ( ! $words || count( $words ) > 7 || ( 1 === count( $words ) && mb_strlen( $words[0] ) < 6 ) || ! preg_grep( '/\p{L}{3}/u', $words ) ) {
			continue;
		}
		$stems = array();
		$big   = '';
		foreach ( $words as $word ) {
			// The end of a word changes in the plural, in most languages.
			$stem    = mb_strlen( $word ) > 4 ? preg_replace( '/(?:es|s|[aeiouy])$/u', '', $word ) : $word;
			$big     = mb_strlen( $stem ) > mb_strlen( $big ) ? $stem : $big;
			$stems[] = preg_quote( $stem, '/' ) . ( mb_strlen( $word ) > 4 ? '\p{L}{0,2}' : '' );
		}
		$phrases[ implode( ' ', $words ) ] = array( '/' . NAME_START . implode( '[^\p{L}\p{N}<>&]{1,3}', $stems ) . NAME_END . '/iu', $big );
	}
	uksort(
		$phrases,
		static function ( $one, $other ) {
			return strlen( $other ) - strlen( $one );
		}
	);
	return array_values( $phrases );
}

/**
 * The first place of a text where a page is named.
 *
 * @param string[] $pieces  Pieces of text.
 * @param array[]  $phrases From phrases_of().
 * @return array{0:string,1:string}|null The words, and the text around them.
 */
function named_in( array $pieces, array $phrases ) {
	foreach ( $phrases as $phrase ) {
		foreach ( $pieces as $piece ) {
			if ( false === mb_stripos( $piece, $phrase[1] ) || ! preg_match( $phrase[0], $piece, $found, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$before = plain( substr( $piece, 0, $found[0][1] ) );
			$after  = plain( substr( $piece, $found[0][1] + strlen( $found[0][0] ) ) );
			$around = ( mb_strlen( $before ) > 60 ? '…' . mb_substr( $before, -60 ) : $before ) . $found[0][0] . ( mb_strlen( $after ) > 60 ? mb_substr( $after, 0, 60 ) . '…' : $after );
			return array( $found[0][0], trim( preg_replace( '/\s+/u', ' ', $around ) ) );
		}
	}
	return null;
}

/**
 * Pieces of text of a page where a link can go.
 *
 * @param string $content Content of a post.
 * @return string[]
 */
function pieces_of( $content ) {
	$pieces = array();
	walk_text(
		$content,
		static function ( $text ) use ( &$pieces ) {
			$pieces[] = $text;
			return null;
		}
	);
	return $pieces;
}

/**
 * Pages of the site a text names without linking to them.
 *
 * @param \WP_Post    $post    Post.
 * @param string|null $content Its content, if it is being written.
 * @param int         $limit   How many at most.
 * @return array[] id, name, address, words and around.
 */
function suggest_from( $post, $content = null, $limit = 8 ) {
	global $wpdb;
	$content = null === $content ? $post->post_content : $content;
	$pieces  = pieces_of( $content );
	$linked  = array_flip( links_in( $content ) );
	$found   = array();
	if ( ! $pieces ) {
		return $found;
	}
	// phpcs:ignore WordPress.DB
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object, name, address FROM %i WHERE kind = 'post' AND aside = 0 AND lang = %s AND object <> %d ORDER BY type = 'page' DESC, changed DESC LIMIT 3000", table(), language( 'post', $post ), $post->ID ) );
	$home = (int) get_option( 'page_on_front' );
	foreach ( $rows as $row ) {
		if ( isset( $linked[ $row->address ] ) || (int) $row->object === $home ) {
			continue;
		}
		$named = named_in( $pieces, phrases_of( $row->name ) );
		if ( ! $named ) {
			continue;
		}
		$key = mb_strtolower( $named[0] );
		if ( isset( $found[ $key ] ) ) {
			continue; // The same words can lead to one page only.
		}
		$found[ $key ] = array(
			'id'      => (int) $row->object,
			'name'    => $row->name,
			'address' => (string) get_permalink( (int) $row->object ),
			'words'   => $named[0],
			'around'  => $named[1],
		);
	}
	// The longest names are the surest.
	uasort(
		$found,
		static function ( $one, $other ) {
			return mb_strlen( $other['words'] ) - mb_strlen( $one['words'] );
		}
	);
	return array_slice( array_values( $found ), 0, $limit );
}

/**
 * Pages of the site that name a page without linking to it.
 *
 * @param \WP_Post $target Post.
 * @param int      $limit  How many at most.
 * @return array[] id, name, address, words and around.
 */
function suggest_to( $target, $limit = 10 ) {
	global $wpdb;
	$phrases = phrases_of( plain( $target->post_title ), $target->post_name );
	$key     = address_key( (string) get_permalink( $target ) );
	$found   = array();
	foreach ( array_unique( array_column( $phrases, 1 ) ) as $word ) {
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare( // phpcs:ignore WordPress.DB
				"SELECT p.ID, p.post_content FROM {$wpdb->posts} p JOIN %i o ON o.kind = 'post' AND o.object = p.ID AND o.aside = 0 AND o.lang = %s WHERE p.ID <> %d AND p.post_content LIKE %s AND NOT EXISTS (SELECT 1 FROM %i l WHERE l.source = p.ID AND l.address = %s) ORDER BY p.post_modified_gmt DESC LIMIT 100",
				table(),
				language( 'post', $target ),
				$target->ID,
				'%' . $wpdb->esc_like( $word ) . '%',
				links_table(),
				$key
			)
		);
		foreach ( $rows as $row ) {
			$named = isset( $found[ $row->ID ] ) || ! current_user_can( 'edit_post', $row->ID ) ? null : named_in( pieces_of( $row->post_content ), $phrases );
			if ( $named ) {
				$found[ $row->ID ] = array(
					'id'      => (int) $row->ID,
					'name'    => plain( get_the_title( (int) $row->ID ) ),
					'address' => (string) get_permalink( (int) $row->ID ),
					'words'   => $named[0],
					'around'  => $named[1],
				);
			}
			if ( count( $found ) >= $limit ) {
				break 2;
			}
		}
	}
	return array_values( $found );
}

/**
 * Content of a page with a link more, or with a link less.
 *
 * @param \WP_Post $post   Post to change.
 * @param \WP_Post $target Post the link leads to.
 * @param string   $words  Words of the link, as they are in the text.
 * @param bool     $away   Whether to take the link away.
 * @return string|null Null when the words, or the link, are not there.
 */
function with_link( $post, $target, $words, $away = false ) {
	$url = (string) get_permalink( $target );
	if ( $away ) {
		$key   = address_key( $url );
		$done  = false;
		$html  = preg_replace_callback(
			'/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
			static function ( $found ) use ( $key, $words, &$done ) {
				if ( $done || address_key( $found[2] ) !== $key || 0 !== strcasecmp( plain( $found[3] ), plain( $words ) ) ) {
					return $found[0];
				}
				$done = true;
				return $found[3];
			},
			$post->post_content
		);
		return $done && is_string( $html ) ? $html : null;
	}
	$search = '/' . NAME_START . preg_quote( $words, '/' ) . NAME_END . '/u';
	$html   = walk_text(
		$post->post_content,
		static function ( $text ) use ( $search, $url ) {
			$new = preg_replace_callback(
				$search,
				static function ( $found ) use ( $url ) {
					return '<a href="' . esc_url( $url ) . '">' . $found[0] . '</a>';
				},
				$text,
				1,
				$count
			);
			return $count ? $new : null;
		}
	);
	return $html === $post->post_content ? null : $html;
}

/**
 * Answers to the editor: what this text could link to, and how many pages lead here.
 */
function ajax_links() {
	check_ajax_referer( 'openplug_seo_links' );
	$id   = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
	$post = $id && current_user_can( 'edit_post', $id ) ? get_post( $id ) : null;
	if ( ! $post ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'openplug-seo' ) ), 403 );
	}
	prepare_check();
	$content = isset( $_POST['content'] ) && is_string( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only searched. What goes out is plain text.
	$links   = 'publish' === $post->post_status ? links_to( $post ) : null;
	wp_send_json_success(
		array(
			'found' => suggest_from( $post, $content ),
			/* translators: %s: number of pages. */
			'here'  => null === $links ? '' : ( $links ? sprintf( _n( '%s page links to this one.', '%s pages link to this one.', $links, 'openplug-seo' ), number_format_i18n( $links ) ) : __( 'No other page links to this one.', 'openplug-seo' ) ),
		)
	);
}

/**
 * Prints the pages that name a page and don't link to it, each with its button.
 *
 * @param int $id ID of the page.
 */
function render_linking( $id ) {
	$post = get_post( $id );
	if ( ! $post || ! isset( post_types()[ $post->post_type ] ) || ! current_user_can( 'edit_post', $id ) ) {
		settings()->nothing( __( 'This page is no longer here', 'openplug-seo' ), __( 'It may have been deleted.', 'openplug-seo' ), check_url( 'lonely' ), __( 'Back to the list', 'openplug-seo' ) );
		return;
	}
	$name  = plain( get_the_title( $post ) );
	$found = suggest_to( $post );
	/* translators: %s: name of a page. */
	settings()->open_panel( sprintf( __( 'Where a link to "%s" fits', 'openplug-seo' ), $name ), __( 'These pages name it, and don\'t link to it. The words you see become the link. Each page keeps its version of before among its revisions.', 'openplug-seo' ) );
	echo '<div class="openplug-body">';
	if ( ! $found ) {
		echo '<p>' . esc_html__( 'No page names it with the words of its title. Open one that talks about something close, and add a link by hand where it helps who reads.', 'openplug-seo' ) . '</p>';
	} else {
		echo '<ul class="openplug-seo-links">';
		foreach ( $found as $one ) {
			echo '<li><div><strong>' . esc_html( $one['name'] ) . '</strong><p>' . str_replace( esc_html( $one['words'] ), '<mark>' . esc_html( $one['words'] ) . '</mark>', esc_html( $one['around'] ) ) . '</p><a href="' . esc_url( (string) get_edit_post_link( $one['id'], 'raw' ) ) . '">' . esc_html__( 'Edit', 'openplug-seo' ) . '</a> | <a href="' . esc_url( $one['address'] ) . '">' . esc_html__( 'View', 'openplug-seo' ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped piece by piece.
			settings()->open_form( 'openplug_seo_add_link' );
			printf( '<input type="hidden" name="to" value="%d"><input type="hidden" name="from" value="%d"><input type="hidden" name="words" value="%s">', (int) $id, (int) $one['id'], esc_attr( $one['words'] ) );
			/* translators: %s: name of a page. */
			echo '<button type="submit" class="button" aria-label="' . esc_attr( sprintf( __( 'Add the link in %s', 'openplug-seo' ), $one['name'] ) ) . '">' . esc_html__( 'Add the link', 'openplug-seo' ) . '</button></form></li>';
		}
		echo '</ul>';
	}
	echo '<p><a href="' . esc_url( check_url( 'lonely' ) ) . '">' . esc_html__( 'Back to the list', 'openplug-seo' ) . '</a></p></div>';
	settings()->close_panel();
}

/**
 * Adds a link from the page.
 */
function handle_add_link() {
	settings()->verify( 'openplug_seo_add_link' );
	// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
	$from  = isset( $_POST['from'] ) ? get_post( absint( $_POST['from'] ) ) : null;
	$to    = isset( $_POST['to'] ) ? get_post( absint( $_POST['to'] ) ) : null;
	$words = isset( $_POST['words'] ) && is_string( $_POST['words'] ) ? wp_unslash( $_POST['words'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only looked for in the text.
	// phpcs:enable
	$answer = $from && $to && '' !== $words ? add_link( $from, $to, $words ) : 'missing';
	$said   = link_answers();
	if ( 'done' === $answer ) {
		$link = array(
			'page'   => 'post-' . $from->ID,
			'to'     => 'post-' . $to->ID,
			'words'  => $words,
			'remove' => true,
		);
		History::way( 'openplug-seo/add-links', array( 'links' => array( $link ) ), array(), array( 'post-' . $from->ID => $from->post_title ) );
	}
	settings()->finish( 'overview', $said[ $answer ], 'done' === $answer ? 'success' : 'warning', array( 'links' => $to ? $to->ID : 0 ) );
}

/**
 * What happened to a link, in words.
 *
 * @return string[]
 */
function link_answers() {
	return array(
		'done'    => __( 'The link is there.', 'openplug-seo' ),
		'missing' => __( 'Nothing was changed: those words are no longer in the text, or they are in a title, in a button or in another link.', 'openplug-seo' ),
		'busy'    => __( 'Nothing was changed: somebody is writing on that page now. Try again later.', 'openplug-seo' ),
		'refused' => __( 'Nothing was changed: you can\'t edit that page.', 'openplug-seo' ),
	);
}

/**
 * Adds or takes away a link, and saves the page.
 *
 * @param \WP_Post $post   Post to change.
 * @param \WP_Post $target Post the link leads to.
 * @param string   $words  Words of the link.
 * @param bool     $away   Whether to take it away.
 * @return string A key of link_answers().
 */
function add_link( $post, $target, $words, $away = false ) {
	if ( ! isset( post_types()[ $post->post_type ] ) || ! current_user_can( 'edit_post', $post->ID ) || 'publish' !== $target->post_status ) {
		return 'refused';
	}
	$html = with_link( $post, $target, $words, $away );
	if ( null === $html ) {
		return 'missing';
	}
	$saved = save_content( $post, $html );
	return '' === $saved ? 'refused' : $saved;
}
