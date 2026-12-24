<?php
/**
 * The pages as visitors and search engines receive them, page builders and theme included. What the check reads in
 * the database is not all: here each page is opened, one at a time, and looked at whole.
 *
 * Once a week it opens a few by itself, and warns when one has left the results without anybody choosing it.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const VISIT   = 'openplug_seo_visit';   // The work in progress. See Visitor.
const VISITED = 'openplug_seo_visited'; // What it found.
const WATCH   = 'openplug_seo_watch';   // Name of the weekly event.

add_action( 'init', __NAMESPACE__ . '\\visitor' );
add_action( 'admin_init', __NAMESPACE__ . '\\plan_watch' );
add_action( WATCH, __NAMESPACE__ . '\\watch' );
add_action( 'admin_notices', __NAMESPACE__ . '\\warn_gone' );
add_action( 'admin_post_openplug_seo_seen', __NAMESPACE__ . '\\handle_seen' );

/**
 * The look at the pages.
 *
 * @param int|null $limit How many pages at most, to change it for the next start.
 * @return Visitor
 */
function visitor( $limit = null ) {
	static $visitor = null;
	static $pages   = 100;
	$pages = is_int( $limit ) ? $limit : $pages; // WordPress gives an empty text to who listens to "init".
	if ( null === $visitor ) {
		$visitor = new Visitor(
			VISIT,
			array(
				'pages'  => static function () use ( &$pages ) {
					return Visitor::pages( $pages );
				},
				'read'   => __NAMESPACE__ . '\\read_live',
				'failed' => __NAMESPACE__ . '\\note_failed',
				'done'   => __NAMESPACE__ . '\\end_visit',
			)
		);
	}
	return $visitor;
}

/**
 * Plans the look of every week, or takes it away when it is turned off.
 */
function plan_watch() {
	$wanted  = settings()->get( 'watch' ) && ! other_plugin();
	$planned = wp_next_scheduled( WATCH );
	if ( $wanted && ! $planned ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', WATCH );
	} elseif ( ! $wanted && $planned ) {
		wp_clear_scheduled_hook( WATCH );
	}
}

/**
 * The look of every week: few pages, the home and those changed lately.
 */
function watch() {
	if ( ! settings()->get( 'watch' ) || other_plugin() || ! get_option( 'blog_public' ) || 'running' === visitor()->work()['state'] ) {
		return;
	}
	visitor( 30 )->start( 'week' );
}

/**
 * What the last look found.
 *
 * @return array time (0: never), read and all (pages), state, why, pages (address => id, name, found: code => detail),
 *               gone (address => id, name, why, since), known (address => whether it was in the results).
 */
function visited() {
	$saved = get_option( VISITED );
	return ( is_array( $saved ) ? $saved : array() ) + array(
		'time'  => 0,
		'read'  => 0,
		'all'   => 0,
		'state' => '',
		'why'   => '',
		'pages' => array(),
		'gone'  => array(),
		'known' => array(),
	);
}

/**
 * What can be wrong on a page, in words.
 *
 * @return array[] Label and what to do, by code. In the order in which they matter.
 */
function live_words() {
	return array(
		'error'       => array( __( 'The page answers with an error', 'openplug-seo' ), __( 'Open it. If you see the error too, look at what changed lately: a plugin, the theme, its address.', 'openplug-seo' ) ),
		'noindex'     => array( __( 'Out of the results, and not by your choice here', 'openplug-seo' ), __( 'The theme, another plugin or the server asks search engines to leave it out. If you did not want it, look there.', 'openplug-seo' ) ),
		'canonical'   => array( __( 'It says that the page that counts is another one', 'openplug-seo' ), __( 'Search engines show that one instead. Look at who writes the canonical address: a plugin or the theme.', 'openplug-seo' ) ),
		'canonicals'  => array( __( 'More than one canonical address', 'openplug-seo' ), __( 'Something else writes one besides OPSeo. Turn it off there.', 'openplug-seo' ) ),
		'no_title'    => array( __( 'No title for the results', 'openplug-seo' ), __( 'The theme does not print it: it must support "title-tag". Ask who made it.', 'openplug-seo' ) ),
		'titles'      => array( __( 'More than one title for the results', 'openplug-seo' ), __( 'The theme or another plugin writes one besides OPSeo. Turn it off there.', 'openplug-seo' ) ),
		'descriptions' => array( __( 'More than one description', 'openplug-seo' ), __( 'The theme or another plugin writes one besides OPSeo. Turn it off there.', 'openplug-seo' ) ),
		'no_heading'  => array( __( 'No main heading', 'openplug-seo' ), __( 'The page has no heading 1. Make its title one, in the page or in the template of the theme.', 'openplug-seo' ) ),
		'headings'    => array( __( 'More than one main heading', 'openplug-seo' ), __( 'It is allowed, but who uses a screen reader does not know what the page is about. Leave one heading 1, and make the others heading 2.', 'openplug-seo' ) ),
		'broken'      => array( __( 'Pictures that are no longer there', 'openplug-seo' ), __( 'Their file is not in the folder of the uploads. Choose them again in the page.', 'openplug-seo' ) ),
		'textless'    => array( __( 'Pictures without a text', 'openplug-seo' ), __( 'If they are not in the tab Pictures, they come from the theme or from a page builder: write their text there.', 'openplug-seo' ) ),
		'data'        => array( __( 'Structured data that can\'t be read', 'openplug-seo' ), __( 'Search engines skip it. It comes from the theme, from another plugin or from code added by hand.', 'openplug-seo' ) ),
		'languages'   => array( __( 'Links between languages that don\'t match', 'openplug-seo' ), __( 'Each version of a page must name all the others and itself, and these pages do not. Look at the plugin that translates the site.', 'openplug-seo' ) ),
	);
}

/**
 * The ID of the page of an address.
 *
 * @param string $url Address.
 * @return int 0 when it is not a post.
 */
function id_of( $url ) {
	return same_address( $url, home_url( '/' ) ) ? ( 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0 ) : url_to_postid( $url );
}

/**
 * Looks at the HTML of a page.
 *
 * @param array $page See Visitor::open().
 * @return array found (code => detail), hidden (whether search engines leave it out), languages (language => address)
 *               and links (short codes).
 */
function look_at( array $page ) {
	$found     = array();
	$canonical = array();
	$languages = array();
	$titles    = 0;
	$texts     = 0;
	$heads     = 0;
	$textless  = 0;
	$broken    = array();
	$drawing   = 0; // Drawings have titles of their own.
	$header    = isset( $page['headers']['x-robots-tag'] ) ? implode( ',', (array) $page['headers']['x-robots-tag'] ) : '';
	$hidden    = false !== stripos( $header, 'noindex' );
	$uploads   = wp_get_upload_dir();
	// What is inside these is not on the page.
	$html = (string) preg_replace( '#<(template|noscript)\b.*?</\1>#is', '', $page['html'] );
	$tags = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$tag = $tags->get_tag();
		if ( 'SVG' === $tag ) {
			$drawing = max( 0, $drawing + ( $tags->is_tag_closer() ? -1 : 1 ) );
			continue;
		}
		if ( $drawing || $tags->is_tag_closer() ) {
			continue;
		}
		if ( 'TITLE' === $tag ) {
			++$titles;
		} elseif ( 'H1' === $tag ) {
			++$heads;
		} elseif ( 'META' === $tag ) {
			$name = strtolower( (string) $tags->get_attribute( 'name' ) );
			if ( 'description' === $name ) {
				++$texts;
			} elseif ( in_array( $name, array( 'robots', 'googlebot' ), true ) && preg_match( '/noindex|none/i', (string) $tags->get_attribute( 'content' ) ) ) {
				$hidden = true;
			}
		} elseif ( 'LINK' === $tag ) {
			$rel = preg_split( '/\s+/', strtolower( (string) $tags->get_attribute( 'rel' ) ) );
			if ( in_array( 'canonical', $rel, true ) ) {
				$canonical[] = (string) $tags->get_attribute( 'href' );
			} elseif ( in_array( 'alternate', $rel, true ) && $tags->get_attribute( 'hreflang' ) ) {
				$languages[ strtolower( (string) $tags->get_attribute( 'hreflang' ) ) ] = (string) $tags->get_attribute( 'href' );
			}
		} elseif ( 'IMG' === $tag ) {
			if ( null === $tags->get_attribute( 'alt' ) && 'true' !== $tags->get_attribute( 'aria-hidden' ) && ! in_array( $tags->get_attribute( 'role' ), array( 'presentation', 'none' ), true ) ) {
				++$textless;
			}
			$source = strtok( (string) $tags->get_attribute( 'src' ), '?#' );
			$base   = preg_replace( '#^https?:#i', '', $uploads['baseurl'] ) . '/';
			$bare   = $source ? preg_replace( '#^https?:#i', '', absolute( $source ) ) : '';
			if ( $bare && 0 === strpos( $bare, $base ) ) {
				$file = rawurldecode( substr( $bare, strlen( $base ) ) );
				// Some plugins keep the files elsewhere: only where there is their folder.
				if ( false === strpos( $file, '..' ) && is_dir( dirname( $uploads['basedir'] . '/' . $file ) ) && ! file_exists( $uploads['basedir'] . '/' . $file ) ) {
					$broken[] = wp_basename( $file );
				}
			}
		}
	}
	if ( $hidden ) {
		$found['noindex'] = false !== stripos( $header, 'noindex' ) ? 'X-Robots-Tag' : '';
	}
	if ( count( array_unique( $canonical ) ) > 1 || count( $canonical ) > 1 ) {
		$found['canonicals'] = implode( ', ', array_slice( array_unique( $canonical ), 0, 3 ) );
	} elseif ( $canonical && ! same_address( $canonical[0], $page['url'] ) ) {
		$found['canonical'] = $canonical[0];
	}
	if ( 1 !== $titles ) {
		$found[ $titles ? 'titles' : 'no_title' ] = $titles ? (string) $titles : '';
	}
	if ( $texts > 1 ) {
		$found['descriptions'] = (string) $texts;
	}
	if ( 1 !== $heads ) {
		$found[ $heads ? 'headings' : 'no_heading' ] = $heads ? (string) $heads : '';
	}
	if ( $broken ) {
		$found['broken'] = implode( ', ', array_slice( array_unique( $broken ), 0, 5 ) );
	}
	if ( $textless ) {
		$found['textless'] = (string) $textless;
	}
	if ( preg_match_all( '#<script\b[^>]*type\s*=\s*["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is', $page['html'], $all ) ) {
		foreach ( $all[1] as $json ) {
			if ( null === json_decode( trim( $json ), true ) ) {
				$found['data'] = mb_substr( trim( preg_replace( '/\s+/u', ' ', $json ) ), 0, 80 );
			}
		}
	}
	// What leads out of the page: from its own content, when the theme says where it is. Menus are read elsewhere.
	$body = preg_match( '#<main\b.*?</main>#is', $html, $main ) ? $main[0] : (string) preg_replace( '#<(header|footer|nav)\b.*?</\1>#is', '', $html );
	return array(
		'found'     => $found,
		'hidden'    => $hidden,
		'languages' => $languages,
		'links'     => links_in( $body ),
	);
}

/**
 * Whether a page is out of the results by a choice made here.
 *
 * @param int    $id   ID of the page, or 0.
 * @param string $what noindex or canonical.
 * @return bool
 */
function chosen_out( $id, $what ) {
	$post = $id ? get_post( $id ) : null;
	if ( ! get_option( 'blog_public' ) && 'noindex' === $what ) {
		return true; // The whole site: the overview says it already.
	}
	if ( ! $post ) {
		return false;
	}
	if ( 'canonical' === $what ) {
		return '' !== (string) get_post_meta( $id, META . 'canonical', true );
	}
	$choice = get_post_meta( $id, META . 'noindex', true );
	return '1' === $choice || ( SHOWN !== $choice && type_hidden( $post ) );
}

/**
 * Reads a page.
 *
 * @param array $page   See Visitor::open().
 * @param array $memory What was found so far.
 * @return array
 */
function read_live( array $page, array $memory ) {
	$asked = isset( $page['asked'] ) ? $page['asked'] : $page['url'];
	$id    = id_of( $asked );
	$seen  = look_at( $page );
	$moved = ! same_address( $asked, $page['url'] );
	foreach ( array( 'noindex', 'canonical' ) as $what ) {
		if ( isset( $seen['found'][ $what ] ) && chosen_out( $id, $what ) ) {
			unset( $seen['found'][ $what ] );
		}
	}
	if ( other_plugin() ) {
		unset( $seen['found']['noindex'], $seen['found']['canonical'] ); // Whoever does the job has its own choices.
	}
	if ( $id && ! $moved ) {
		note_links( $id, $seen['links'], true );
	}
	$memory['pages'][ $asked ] = array(
		'id'    => $id,
		'found' => $moved ? array() : $seen['found'], // It leads to another page, by somebody's choice.
		'in'    => $moved || ( ! isset( $seen['found']['noindex'] ) && ! isset( $seen['found']['canonical'] ) ),
	);
	if ( $seen['languages'] ) {
		$memory['languages'][ $page['url'] ] = array( $asked, $seen['languages'] );
	}
	return $memory;
}

/**
 * Remembers a page that did not answer with a page.
 *
 * @param array $page   See Visitor::open().
 * @param array $memory What was found so far.
 * @return array
 */
function note_failed( array $page, array $memory ) {
	if ( in_array( $page['problem'], array( 'broken', 'other' ), true ) && $page['status'] >= 400 ) {
		$asked                     = isset( $page['asked'] ) ? $page['asked'] : $page['url'];
		$memory['pages'][ $asked ] = array(
			'id'    => id_of( $asked ),
			'found' => array( 'error' => (string) $page['status'] ),
			'in'    => false,
		);
	}
	return $memory;
}

/**
 * Finds the pages whose links to the other languages don't match.
 *
 * @param array $languages Address where it ended => address asked, and language => address.
 * @return string[] Address asked => detail.
 */
function unmatched( array $languages ) {
	$wrong = array();
	$by    = array();
	foreach ( $languages as $url => $one ) {
		$by[ address_key( $url ) ] = array_map( __NAMESPACE__ . '\\address_key', $one[1] );
	}
	foreach ( $languages as $url => $one ) {
		$own = address_key( $url );
		if ( ! in_array( $own, $by[ $own ], true ) ) {
			$wrong[ $one[0] ] = '';
			continue;
		}
		foreach ( $by[ $own ] as $language => $key ) {
			// Only those that were read too, on this same site.
			if ( 'x-default' !== $language && '' !== $key && isset( $by[ $key ] ) && ! in_array( $own, $by[ $key ], true ) ) {
				$wrong[ $one[0] ] = $language;
			}
		}
	}
	return $wrong;
}

/**
 * Saves what was found, and notices who has left the results since the time before.
 *
 * @param array $memory What was found.
 * @param array $work   See Visitor::work().
 */
function end_visit( array $memory, array $work ) {
	$before = visited();
	$now    = array(
		'time'  => time(),
		'read'  => (int) $work['read'],
		'all'   => (int) $work['all'],
		'state' => $work['state'],
		'why'   => $work['why'],
	);
	if ( 'blocked' === $work['state'] || empty( $memory['pages'] ) ) {
		update_option( VISITED, $now + $before, false ); // Nothing new is known about the pages.
		return;
	}
	$pages = $memory['pages'];
	foreach ( unmatched( isset( $memory['languages'] ) ? $memory['languages'] : array() ) as $url => $language ) {
		if ( isset( $pages[ $url ] ) ) {
			$pages[ $url ]['found']['languages'] = $language;
		}
	}
	// A look at a few pages does not forget what is known of the others.
	$known = $before['known'];
	$gone  = $before['gone'];
	$list  = 'week' === $work['by'] || 'stopped' === $work['state'] ? array_diff_key( $before['pages'], $pages ) : array();
	foreach ( $pages as $url => $page ) {
		$name = $page['id'] ? plain( get_the_title( $page['id'] ) ) : __( 'Home page', 'openplug-seo' );
		if ( $page['in'] ) {
			unset( $gone[ $url ] );
		} elseif ( ! isset( $gone[ $url ] ) && ! empty( $known[ $url ] ) ) {
			$reasons      = array_intersect( array( 'error', 'noindex', 'canonical' ), array_keys( $page['found'] ) );
			$gone[ $url ] = array(
				'id'    => $page['id'],
				'name'  => $name,
				'why'   => (string) reset( $reasons ),
				'since' => time(),
			);
		}
		$known[ $url ] = $page['in'] ? 1 : 0;
		if ( $page['found'] ) {
			$list[ $url ] = array(
				'id'    => $page['id'],
				'name'  => $name,
				'found' => $page['found'],
			);
		}
	}
	update_option(
		VISITED,
		$now + array(
			'pages' => array_slice( array_filter( $list, __NAMESPACE__ . '\\still_there' ), 0, 300, true ),
			'gone'  => array_slice( array_filter( $gone, __NAMESPACE__ . '\\still_there' ), 0, 100, true ),
			'known' => array_slice( $known, -2000, null, true ),
		),
		false
	);
	delete_transient( COUNTS ); // The links have changed.
}

/**
 * Whether a page of the list is still published. One that was taken away on purpose is not a problem.
 *
 * @param array $page With its id.
 * @return bool
 */
function still_there( $page ) {
	return ! $page['id'] || 'publish' === get_post_status( $page['id'] );
}

/**
 * Pages that have left the results without a choice made here, and that nobody has looked at yet.
 *
 * @return array[] Address => id, name, why, since.
 */
function gone() {
	return other_plugin() ? array() : array_filter(
		visited()['gone'],
		static function ( $page ) {
			return still_there( $page ) && ( 'error' === $page['why'] || ! chosen_out( $page['id'], $page['why'] ) );
		}
	);
}

/**
 * Tells on the Dashboard which pages have left the results. It goes away when they are back, or when somebody says that it is right so.
 */
function warn_gone() {
	$screen = get_current_screen();
	if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$gone = gone();
	if ( $gone ) {
		echo '<div class="notice notice-error"><p><strong>' . esc_html( gone_title( $gone ) ) . '</strong> ' . esc_html( gone_names( $gone ) ) . '</p><p><a class="button" href="' . esc_url( settings()->url( 'overview' ) . '#openplug-seo-live' ) . '">' . esc_html__( 'See why', 'openplug-seo' ) . '</a></p></div>';
	}
}

/**
 * How many pages have left, in words.
 *
 * @param array[] $gone From gone().
 * @return string
 */
function gone_title( array $gone ) {
	/* translators: %s: number of pages. */
	return sprintf( _n( '%s page is disappearing from Google.', '%s pages are disappearing from Google.', count( $gone ), 'openplug-seo' ), number_format_i18n( count( $gone ) ) );
}

/**
 * Their names, a few.
 *
 * @param array[] $gone From gone().
 * @return string
 */
function gone_names( array $gone ) {
	return implode( ', ', array_slice( array_column( $gone, 'name' ), 0, 5 ) ) . ( count( $gone ) > 5 ? '…' : '' );
}

/**
 * Forgets the warnings: somebody has looked, and it is right so.
 */
function handle_seen() {
	settings()->verify( 'openplug_seo_seen' );
	forget_gone();
	settings()->finish( 'overview', __( 'Noted. You will be told only if another page leaves.', 'openplug-seo' ), 'success' );
}

/**
 * Forgets the warnings.
 */
function forget_gone() {
	update_option( VISITED, array( 'gone' => array() ) + visited(), false );
}

/**
 * Prints what was found on the real pages.
 */
function render_live() {
	$last  = visited();
	$gone  = gone();
	$words = live_words();
	$pages = array_filter( $last['pages'], __NAMESPACE__ . '\\still_there' );
	settings()->open_panel( __( 'Your pages as visitors see them', 'openplug-seo' ), __( 'Each page is opened and read whole, with what the theme, a page builder and other plugins add. One at a time, not to weigh on the site.', 'openplug-seo' ), false, 'openplug-seo-live' );
	echo '<div class="openplug-body">';
	visitor()->render( $last['time'] ? __( 'Look again', 'openplug-seo' ) : __( 'Check the real pages', 'openplug-seo' ) );
	if ( 'blocked' === $last['state'] ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $last['why'] ) . '</p></div>';
	}
	if ( $last['time'] ) {
		/* translators: 1: date and time, 2: number of pages read, 3: number of pages of the site. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Last look: %1$s. Pages read: %2$s of %3$s.', 'openplug-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['time'] ), number_format_i18n( $last['read'] ), number_format_i18n( $last['all'] ) ) ) . '</p>';
	}
	if ( $gone ) {
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html( gone_title( $gone ) ) . '</strong></p><ul class="openplug-seo-points">';
		foreach ( $gone as $url => $page ) {
			$why = isset( $words[ $page['why'] ] ) ? $words[ $page['why'] ] : $words['noindex'];
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $page['name'] ) . '</a>: ' . esc_html( $why[0] . '. ' . $why[1] ) . '</li>';
		}
		echo '</ul>';
		settings()->open_form( 'openplug_seo_seen' );
		submit_button( __( 'It is right so', 'openplug-seo' ), 'secondary', 'submit', false );
		echo '</form><br></div>';
	}
	if ( $last['time'] && ! $pages && 'blocked' !== $last['state'] ) {
		echo '<p><strong>' . esc_html__( 'Nothing wrong was found on the pages that were read.', 'openplug-seo' ) . '</strong></p>';
	}
	foreach ( $words as $code => $word ) {
		$with = array_filter(
			$pages,
			static function ( $page ) use ( $code ) {
				return isset( $page['found'][ $code ] );
			}
		);
		if ( ! $with ) {
			continue;
		}
		/* translators: 1: what is wrong, 2: number of pages. */
		echo '<details class="openplug-seo-live"><summary><strong>' . esc_html( $word[0] ) . '</strong> ' . esc_html( sprintf( _n( '(%s page)', '(%s pages)', count( $with ), 'openplug-seo' ), number_format_i18n( count( $with ) ) ) ) . '</summary><p>' . esc_html( $word[1] ) . '</p><ul class="openplug-seo-points">';
		foreach ( array_slice( $with, 0, 50, true ) as $url => $page ) {
			$edit = $page['id'] ? get_edit_post_link( $page['id'], 'raw' ) : '';
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( '' !== $page['name'] ? $page['name'] : $url ) . '</a>' . ( '' !== $page['found'][ $code ] ? ': <code>' . esc_html( $page['found'][ $code ] ) . '</code>' : '' ) . ( $edit ? ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'openplug-seo' ) . '</a>' : '' ) . '</li>';
		}
		if ( count( $with ) > 50 ) {
			/* translators: %s: number of pages. */
			echo '<li>' . esc_html( sprintf( __( 'and %s more', 'openplug-seo' ), number_format_i18n( count( $with ) - 50 ) ) ) . '</li>';
		}
		echo '</ul></details>';
	}
	echo '</div>';
	settings()->close_panel();
}
