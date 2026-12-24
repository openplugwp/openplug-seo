<?php
/**
 * The score of a page: how well it answers the search it wants to be found with.
 *
 * It exists only where somebody has written those words: without them there is nothing to compare the page with,
 * and only what can be better is listed. Every point comes from something that can be seen on the page, and is
 * given back by putting that thing right. It says nothing about the place in the results: that depends on the
 * other sites too.
 *
 * The points of the page alone are saved in the list of the pages. Those that depend on the other pages, such as
 * a title used twice, are added when the list is read: see grade_sql().
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// What each thing is worth. Those that make no sense on a page are left out, and the rest is counted out of 100.
const POINTS = array(
	// The search.
	'words_title'       => 20,
	'words_start'       => 10,
	'words_headings'    => 10,
	'words_description' => 10,
	'words_address'     => 5,
	// The page.
	'long_title'        => 5,
	'description'       => 5,
	'little_text'       => 5,
	'pictures'          => 5,
	'headings'          => 5,
	'links'             => 5,
	// The page among the others.
	'same_words'        => 5,
	'same_title'        => 5,
	'same_description'  => 5,
	'lonely'            => 5,
);
const AMONG  = array( 'same_words', 'same_title', 'same_description', 'lonely' );

const GOOD_SCORE = 80;
const FAIR_SCORE = 50;

const GRADE = 'openplug_seo_grade';

add_action( 'wp_ajax_' . GRADE, __NAMESPACE__ . '\\ajax_grade' );

/**
 * The words of a text, each with the part that does not change: "rooms" and "room", "camere" and "camera" are the same search.
 *
 * @param string $text  Plain text.
 * @param int    $limit Words to read, 0 for all.
 * @return string[] Part that does not change => word as written.
 */
function roots( $text, $limit = 0 ) {
	preg_match_all( '/[\p{L}\p{M}\p{N}]+/u', function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ), $found );
	$roots = array();
	foreach ( $limit ? array_slice( $found[0], 0, $limit ) : $found[0] as $word ) {
		$root = remove_accents( $word );
		if ( preg_match( '/[\p{Cyrillic}\p{Greek}]/u', $root ) ) {
			// гостиница, гостиницы; ξενοδοχείο, ξενοδοχεία.
			$root = strtr( $root, array( 'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω' ) );
			$root = preg_replace( '/(?<=...)[аеёиоуыэюяйьъіїєαεηιουως]+$/u', '', $root );
		} elseif ( strlen( $root ) > 3 ) {
			$root = preg_replace( '/s$/', '', $root );
			while ( strlen( $root ) > 3 && preg_match( '/[aeiouy]$/', $root ) ) {
				$root = substr( $root, 0, -1 );
			}
		}
		$roots += array( $root => $word );
	}
	return $roots;
}

/**
 * The words of a search that count.
 *
 * @param string $words What people would type.
 * @return string[] As roots().
 */
function search_words( $words ) {
	static $small = array( 'the', 'and', 'for', 'with', 'from', 'del', 'della', 'dei', 'delle', 'dell', 'degli', 'nel', 'nella', 'con', 'per', 'tra', 'fra', 'gli', 'una', 'uno', 'les', 'des', 'une', 'pour', 'avec', 'dans', 'sur', 'aux', 'los', 'las', 'para', 'por', 'der', 'die', 'das', 'und', 'mit', 'von', 'für', 'den', 'dem', 'ein', 'eine' );
	$all  = roots( $words );
	$some = array_filter(
		$all,
		static function ( $word ) use ( $small ) {
			return ! in_array( $word, $small, true ) && ( strlen( $word ) > 2 || preg_match( '/\d/', $word ) );
		}
	);
	return $some ? $some : $all;
}

/**
 * Words of a search that are not in a text.
 *
 * @param string[] $wanted From search_words().
 * @param string   $text   Plain text.
 * @param int      $limit  Words of the text to read, 0 for all.
 * @return string[] As written in the search.
 */
function missing_words( array $wanted, $text, $limit = 0 ) {
	$there = roots( $text, $limit );
	$lost  = array();
	foreach ( $wanted as $root => $word ) {
		if ( isset( $there[ $root ] ) ) {
			continue;
		}
		// Languages that put no spaces between the words.
		if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $word ) && false !== mb_strpos( mb_strtolower( $limit ? mb_substr( $text, 0, $limit * 3 ) : $text ), $word ) ) {
			continue;
		}
		// Those that write small words together with the next or the one before: 서울에서, الفنادق.
		if ( preg_match( '/[\p{Hangul}\p{Arabic}\p{Hebrew}]{2}/u', $word ) && preg_grep( '/^(?:ال|وال|بال|لل|و|ב|ה|ל|מ|ו|ש)?' . preg_quote( $word, '/' ) . '/u', $there ) ) {
			continue;
		}
		$lost[] = $word;
	}
	return $lost;
}

/**
 * What a page says, as it is needed here.
 *
 * @param \WP_Post $post Post.
 * @param array    $now  What is being written and is not saved yet: words, title, description, written, content, name, address.
 * @return array
 */
function page_facts( $post, array $now = array() ) {
	if ( ! isset( $now['title'] ) ) {
		$texts = texts( 'post', $post );
		$now  += array(
			'title'       => $texts['shown']['title'],
			'description' => $texts['shown']['description'],
			'written'     => '' !== $texts['own']['description'],
		);
	}
	return $now + array(
		'words'   => (string) get_post_meta( $post->ID, META . 'words', true ),
		'content' => '' !== $post->post_password ? '' : $post->post_content . ( 'product' === $post->post_type ? "\n" . $post->post_excerpt : '' ),
		'name'    => $post->post_title,
		'address' => $post->post_name,
	);
}

/**
 * How a page stands on its own.
 *
 * @param \WP_Post   $post  Post.
 * @param array      $facts From page_facts().
 * @param array|null $found From look_inside(), when it is there already.
 * @return array[] By name in POINTS: from 0 to 1, and the words that are missing.
 */
function look_at_page( $post, array $facts, $found = null ) {
	$html  = preg_replace( '/<!--.*?-->/s', ' ', strip_shortcodes( $facts['content'] ) );
	$text  = trim( preg_replace( '/\s+/u', ' ', plain( str_replace( '<', ' <', $html ) ) ) );
	if ( null === $found ) {
		$found             = look_inside( $facts['content'] );
		$found['pictures'] = pictures_of( $post, $found['pictures'] );
	}
	$long  = count( (array) preg_split( '/\s+/u', $text, 100, PREG_SPLIT_NO_EMPTY ) );
	if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $text ) ) {
		$long = max( $long, mb_strlen( $text ) / 2 ); // No spaces between the words.
	}
	$page  = array(
		'long_title'  => array( text_width( $facts['title'], 20 ) <= TITLE_ROOM ? 1 : 0 ),
		'description' => array( '' === $facts['description'] ? 0 : ( ! empty( $facts['written'] ) && text_width( $facts['description'], 14 ) > DESCRIPTION_ROOM ? 0.5 : 1 ) ),
	);
	// A page made of what other blocks bring, such as the latest posts, has no text to read here.
	$readable = '' !== $text || '' === trim( $facts['content'] );
	if ( $readable ) {
		$page['little_text'] = array( $long >= 100 ? 1 : 0 );
		$page['links']       = array( links_in( $facts['content'] ) ? 1 : 0 );
	}
	if ( $found['pictures'] || preg_match( '/<img\b/i', $html ) ) {
		$without = 0;
		foreach ( $found['pictures'] as $picture ) {
			$without += DECORATION !== $picture[2] ? 1 : 0;
		}
		$page['pictures'] = array( $without ? 0 : 1, array(), $without );
	}
	preg_match_all( '/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is', $html, $headings );
	if ( $headings[0] ) {
		$page['headings'] = array( $found['headings'] ? 0 : 1 );
	}

	$wanted = search_words( $facts['words'] );
	if ( ! $wanted ) {
		return $page;
	}
	$share = static function ( array $lost ) use ( $wanted ) {
		return array( 1 - count( $lost ) / count( $wanted ), $lost );
	};
	$page['words_title'] = $share( missing_words( $wanted, $facts['title'] ) );
	if ( '' !== $facts['description'] ) {
		$page['words_description'] = $share( missing_words( $wanted, $facts['description'] ) );
	}
	if ( $readable ) {
		$page['words_start'] = $share( missing_words( $wanted, $text, 120 ) );
	}
	// A short page needs no headings.
	if ( $headings[0] || $long >= 100 ) {
		$best = array_values( $wanted );
		foreach ( $headings[1] as $heading ) {
			$lost = missing_words( $wanted, plain( $heading ) );
			$best = count( $lost ) < count( $best ) ? $lost : $best;
		}
		$page['words_headings'] = $share( $best );
	}
	// The address counts while it can be chosen: changing the one of a page already online does more harm than good.
	$front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
	$slug  = '' !== $facts['address'] ? $facts['address'] : sanitize_title( $facts['name'] );
	if ( ! $front && '' !== $slug ) {
		$lost = missing_words( $wanted, str_replace( '-', ' ', rawurldecode( $slug ) ) );
		if ( ! $lost || 'publish' !== $post->post_status ) {
			$page['words_address'] = $share( $lost );
		}
	}
	return $page;
}

/**
 * Adds up the points.
 *
 * @param array[] $page From look_at_page().
 * @return int[] Points given and points there are, both times ten.
 */
function add_points( array $page ) {
	$got = 0;
	$all = 0;
	foreach ( $page as $name => $one ) {
		$got += POINTS[ $name ] * $one[0] * 10;
		$all += POINTS[ $name ] * 10;
	}
	return array( (int) round( $got ), (int) $all );
}

/**
 * The score in the table of the pages, with what depends on the others. NULL where there is none.
 *
 * @return string
 */
function grade_sql() {
	$lost = array();
	foreach ( among_where() as $name => $where ) {
		$lost[] = '(CASE WHEN ' . $where . ' THEN ' . 10 * POINTS[ $name ] . ' ELSE 0 END)';
	}
	$more = 0;
	foreach ( AMONG as $name ) {
		$more += 10 * POINTS[ $name ];
	}
	return "(CASE WHEN aside = 1 OR words = '' THEN NULL ELSE ROUND(100 * (points + $more - " . implode( ' - ', $lost ) . ") / (points_of + $more)) END)";
}

/**
 * The conditions in the table for what depends on the other pages.
 *
 * @return string[] By name in AMONG.
 */
function among_where() {
	return array(
		'same_words'       => twice_where( 'words_hash' ),
		'same_title'       => twice_where( 'title_hash' ),
		'same_description' => twice_where( 'description_hash' ),
		'lonely'           => lonely_where(),
	);
}

/**
 * Scores of some rows of the table.
 *
 * @param int[] $ids IDs of the rows.
 * @return array Score by ID, null where there is none.
 */
function grades_of( array $ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', $ids ) );
	if ( ! $ids ) {
		return array();
	}
	$grades = array();
	foreach ( (array) $wpdb->get_results( 'SELECT id, ' . grade_sql() . ' AS grade FROM ' . table() . ' WHERE id IN (' . implode( ',', $ids ) . ')' ) as $row ) { // phpcs:ignore WordPress.DB -- Only numbers.
		$grades[ (int) $row->id ] = null === $row->grade ? null : (int) $row->grade;
	}
	return $grades;
}

/**
 * How good a score is.
 *
 * @param int|null $grade Score.
 * @return string good, fair, poor, or empty.
 */
function grade_state( $grade ) {
	return null === $grade ? '' : ( $grade >= GOOD_SCORE ? 'good' : ( $grade >= FAIR_SCORE ? 'fair' : 'poor' ) );
}

/**
 * A score, to print. Its color never says it alone.
 *
 * @param int|null $grade Score.
 * @return string HTML.
 */
function grade_mark( $grade ) {
	return null === $grade ? '' : '<span class="openplug-seo-grade is-' . grade_state( $grade ) . '"><span class="screen-reader-text">' . esc_html__( 'SEO score', 'openplug-seo' ) . ' </span>' . (int) $grade . '</span>';
}

/**
 * Another page with the same text.
 *
 * @param string $column words, title or description.
 * @param string $text   Text.
 * @param int    $id     ID of this post.
 * @param string $lang   Its language.
 * @return object|null kind, object and name.
 */
function other_with( $column, $text, $id, $lang ) {
	global $wpdb;
	return '' === $text ? null : $wpdb->get_row( $wpdb->prepare( "SELECT kind, object, name FROM %i WHERE aside = 0 AND lang = %s AND {$column}_hash = %s AND NOT ( kind = 'post' AND object = %d ) LIMIT 1", table(), $lang, 'words' === $column ? words_key( $text ) : same_text( $text ), $id ) ); // phpcs:ignore WordPress.DB -- One of our three columns.
}

/**
 * The same search, whatever the order and the form of its words.
 *
 * @param string $words Words.
 * @return string Empty for none.
 */
function words_key( $words ) {
	$roots = array_map( 'strval', array_keys( search_words( $words ) ) );
	sort( $roots );
	return $roots ? md5( implode( ' ', $roots ) ) : '';
}

/**
 * The score of a page and what can be better on it, the most useful first.
 *
 * @param \WP_Post $post Post.
 * @param array    $now  See page_facts().
 * @return array{grade:int|null,state:string,words:string,things:array[]} Each thing: name, text, gain (points it gives back, 0 without a score), url.
 */
function grade( $post, array $now = array() ) {
	global $wpdb;
	$facts  = page_facts( $post, $now );
	$page   = look_at_page( $post, $facts );
	$lang   = language( 'post', $post );
	$loud   = $wpdb->suppress_errors(); // The table can be missing: then the page is looked at alone.
	$others = array();
	foreach ( array( 'words', 'title', 'description' ) as $column ) {
		$other = other_with( $column, $facts[ $column ], $post->ID, $lang );
		if ( 'words' !== $column || '' !== $facts['words'] ) {
			$page[ 'same_' . $column ] = array( $other ? 0 : 1 );
			$others[ $column ]         = $other;
		}
	}
	if ( 'publish' === $post->post_status ) {
		$page['lonely'] = array( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . table() . " WHERE kind = 'post' AND object = %d AND ", $post->ID ) . lonely_where() ) ? 0 : 1 ); // phpcs:ignore WordPress.DB -- Written by us.
	}
	$wpdb->suppress_errors( $loud );

	list( $got, $all ) = add_points( $page );
	$choice            = get_post_meta( $post->ID, META . 'noindex', true );
	$hidden            = ! $now && ( '1' === $choice || ( SHOWN !== $choice && kind_hidden( 'post', $post ) ) ); // The editors know it by themselves.
	$graded            = '' !== $facts['words'] && $all && ! $hidden;
	$things            = array();
	foreach ( $page as $name => $one ) {
		if ( $one[0] >= 1 ) {
			continue;
		}
		$other    = 0 === strpos( $name, 'same_' ) ? $others[ substr( $name, 5 ) ] : null;
		$url      = $other ? ( 'post' === $other->kind ? get_edit_post_link( (int) $other->object, 'raw' ) : get_edit_term_link( (int) $other->object ) ) : '';
		$things[] = array(
			'name' => $name,
			'text' => grade_words( $name, $one, $facts, $other ? $other->name : '' ),
			'gain' => $graded ? max( 1, (int) round( 1000 * POINTS[ $name ] * ( 1 - $one[0] ) / $all ) ) : 0,
			'url'  => $url ? $url : '',
		);
	}
	usort(
		$things,
		static function ( $one, $other ) {
			return POINTS[ $other['name'] ] * 100 + $other['gain'] <=> POINTS[ $one['name'] ] * 100 + $one['gain'];
		}
	);
	$grade = $graded ? (int) round( 100 * $got / $all ) : null;
	return array(
		'grade'  => $grade,
		'state'  => grade_state( $grade ),
		'words'  => $facts['words'],
		'things' => $things,
	);
}

/**
 * What to do, in one sentence.
 *
 * @param string $name  Name in POINTS.
 * @param array  $one   From look_at_page().
 * @param array  $facts From page_facts().
 * @param string $other Name of the other page, when there is one.
 * @return string
 */
function grade_words( $name, array $one, array $facts, $other ) {
	$lost = isset( $one[1] ) ? implode( ', ', $one[1] ) : '';
	switch ( $name ) {
		case 'words_title':
			/* translators: %s: words. */
			return sprintf( __( 'Missing in the title: %s.', 'openplug-seo' ), $lost );
		case 'words_start':
			/* translators: %s: words. */
			return sprintf( __( 'Missing in the first lines of the text: %s.', 'openplug-seo' ), $lost );
		case 'words_headings':
			/* translators: %s: words people search for. */
			return sprintf( __( 'No heading in the text is about “%s”.', 'openplug-seo' ), $facts['words'] );
		case 'words_description':
			/* translators: %s: words. */
			return sprintf( __( 'Missing in the description: %s.', 'openplug-seo' ), $lost );
		case 'words_address':
			/* translators: %s: words. */
			return sprintf( __( 'Missing in the address: %s. Choose it now, before you publish.', 'openplug-seo' ), $lost );
		case 'long_title':
			return __( 'The title is too long: Google cuts the end.', 'openplug-seo' );
		case 'description':
			return $one[0] ? __( 'The description is too long: Google cuts the end.', 'openplug-seo' ) : __( 'There is no description: write one or two sentences.', 'openplug-seo' );
		case 'little_text':
			return __( 'There is little text: fewer than 100 words. Is what people look for all here?', 'openplug-seo' );
		case 'pictures':
			/* translators: %s: number of pictures. */
			return sprintf( _n( '%s picture has no text that says what it shows.', '%s pictures have no text that says what they show.', $one[2], 'openplug-seo' ), number_format_i18n( $one[2] ) );
		case 'headings':
			return __( 'A heading skips a level.', 'openplug-seo' );
		case 'links':
			return __( 'The text links to no other page of your site.', 'openplug-seo' );
		case 'lonely':
			return __( 'No other page of your site links to this one.', 'openplug-seo' );
		case 'same_words':
			/* translators: %s: name of a page. */
			return sprintf( __( 'Another page wants to be found with the same words: %s.', 'openplug-seo' ), $other );
		case 'same_title':
			/* translators: %s: name of a page. */
			return sprintf( __( 'Another page has the same title: %s.', 'openplug-seo' ), $other );
		case 'same_description':
			/* translators: %s: name of a page. */
			return sprintf( __( 'Another page has the same description: %s.', 'openplug-seo' ), $other );
	}
	return '';
}

/**
 * Words of the panel.
 *
 * @return string[]
 */
function score_words() {
	return array(
		'score'  => __( 'SEO score', 'openplug-seo' ),
		/* translators: %s: number from 0 to 100. */
		'of'     => __( '%s of 100', 'openplug-seo' ),
		'good'   => __( 'Good', 'openplug-seo' ),
		'fair'   => __( 'Can be better', 'openplug-seo' ),
		'poor'   => __( 'Far from this search', 'openplug-seo' ),
		'help'   => __( 'How well this page answers the search above. The place in Google depends on the other sites too.', 'openplug-seo' ),
		'none'   => __( 'Write the words above, and the page gets a score.', 'openplug-seo' ),
		/* translators: %s: words. */
		'use'    => __( 'Use “%s”', 'openplug-seo' ),
		/* translators: %s: number of points. */
		'gain'   => __( '+%s', 'openplug-seo' ),
		/* translators: %s: number of points. */
		'points' => __( '%s points', 'openplug-seo' ),
		'open'   => __( 'Open', 'openplug-seo' ),
		'show'   => __( 'Show', 'openplug-seo' ),
		'good_all' => __( 'All is well: nothing to put right here.', 'openplug-seo' ),
	);
}

/**
 * What the editors need to ask for the score.
 *
 * @param \WP_Post $post Post.
 * @return array
 */
function grade_data( $post ) {
	$url    = 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
	$typed  = words_of( $url, 3 );
	$google = google_of( array( $url ) );
	return array(
		// The words people have found it with already.
		'ideas'  => array_column( $typed, 'words' ),
		'google' => $google ? __( 'Google, last four weeks:', 'openplug-seo' ) . ' ' . google_words( reset( $google ) ) : '',
		'url'   => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( GRADE ),
		'post'  => $post->ID,
		'words' => score_words(),
		'now'   => 'auto-draft' === $post->post_status ? null : grade( $post ),
	);
}

/**
 * Answers the editors with the score of what is being written.
 */
function ajax_grade() {
	check_ajax_referer( GRADE );
	$post = isset( $_POST['post'] ) ? get_post( absint( $_POST['post'] ) ) : null;
	if ( ! $post || ! isset( post_types()[ $post->post_type ] ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		wp_send_json_error( null, 403 );
	}
	$now = array();
	foreach ( array( 'words', 'title', 'description', 'name', 'address' ) as $name ) {
		if ( isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) {
			$now[ $name ] = clean_text( wp_unslash( $_POST[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- clean_text() does it.
		}
	}
	if ( isset( $_POST['content'] ) && is_string( $_POST['content'] ) ) {
		$now['content'] = wp_unslash( $_POST['content'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only read, never saved nor printed.
	}
	if ( isset( $now['title'] ) ) {
		$now += array( 'description' => '' );
		$now['written'] = ! empty( $_POST['written'] );
	}
	wp_send_json_success( grade( $post, $now ) );
}
