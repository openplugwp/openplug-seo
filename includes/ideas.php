<?php
/**
 * Titles, descriptions and texts of pictures suggested by the AI connected to WordPress. See ai.php: it writes in a
 * field, and a person saves.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const IDEA         = 'openplug_seo_idea';
const PICTURE_IDEA = 'openplug_seo_picture_idea';

Ai::offer( IDEA, __NAMESPACE__ . '\\page_idea' );
Ai::offer( PICTURE_IDEA, __NAMESPACE__ . '\\picture_idea' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\idea_assets', 20 );

/**
 * Loads the buttons on our page. The block editor has its own, in sidebar.js.
 */
function idea_assets() {
	settings()->is_here() && Ai::assets();
}

/**
 * Language of a page, in a way an AI understands.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return string
 */
function idea_language( $kind, $object ) {
	$code = language( $kind, $object );
	return '' !== $code ? $code : get_locale();
}

/**
 * Suggests the title or the description of a page.
 *
 * @param string[] $sent page (post-12 or term-5), what (words, title, description, social_title or social_description) and, from the editor, content and name as they are now.
 * @return string|\WP_Error
 */
function page_idea( array $sent ) {
	$page = find_page( isset( $sent['page'] ) ? $sent['page'] : '' ); // It checks what the person may edit.
	$what = isset( $sent['what'] ) ? $sent['what'] : '';
	if ( ! $page || ! in_array( $what, array( 'words', 'title', 'description', 'social_title', 'social_description' ), true ) ) {
		return new \WP_Error( 'openplug_wrong_input', __( 'You are not allowed to do this.', 'openplug-seo' ) );
	}
	list( $kind, $object ) = $page;

	$name = 'post' === $kind ? $object->post_title : $object->name;
	$text = 'post' === $kind ? ( '' !== $object->post_password ? '' : $object->post_content ) : $object->description;
	if ( isset( $sent['content'] ) ) { // What is being written, not saved yet.
		$name = isset( $sent['name'] ) ? $sent['name'] : $name;
		$text = $sent['content'];
	}
	$text  = plain( strip_shortcodes( preg_replace( '/<!--.*?-->/s', ' ', $text ) ) );
	$texts = texts( $kind, $object );
	$ask   = array(
		'site'     => plain( get_bloginfo( 'name' ) ) . ': ' . plain( get_bloginfo( 'description' ) ),
		'language' => idea_language( $kind, $object ),
		'kind'     => 'post' === $kind ? $object->post_type : $object->taxonomy,
		'name'     => plain( $name ),
		'text'     => mb_substr( $text, 0, 6000 ),
	);
	if ( 'post' === $kind ) {
		$ask['categories'] = category_names( $object );
	}
	$ask['lists'] = '' === trim( $text ) ? listed_names( $kind, $object ) : array();
	$title = false !== strpos( $what, 'title' );
	if ( 'words' === $what ) {
		$ask['name'] = plain( $name );
		$answer      = Ai::ask(
			"Say what a person who does not know this website would type in a search engine to find what this page gives.\nFrom two to five words, in the language given, in lower case, as people type: no name of the site unless the page is about it, no punctuation. Only what the page really is about, with its place when the text says it and it matters. It must differ from the searches in \"taken\".",
			array_filter( $ask + array( 'taken' => taken_texts( 'words', $kind, 'post' === $kind ? $object->ID : $object->term_id ) ) ),
			array( 'text' => 'The search' )
		);
		return is_wp_error( $answer ) ? $answer : clean_text( trim( $answer['text'], " \"“”«».\n" ) );
	}
	if ( $title ) {
		$rules = array(
			'Write the title of a page of a website, as people read it among the results of a search engine.',
			'At most 50 characters, in the language given. A concrete title, with the words people would search for: what this page is about, and what makes it different from the pages listed in "taken".',
			'social_title' === $what ? 'It is for social networks: it can be warmer, but it must not promise what the page does not give.' : 'Do not write the name of the site: it is added after.',
			'No capital letters on every word, no emoji, no exclamation marks, no "|".',
		);
	} else {
		$rules = array(
			'Write the description of a page of a website, as people read it under its title among the results of a search engine.',
			'One or two sentences, from 100 to 150 characters, in the language given. Say what one finds on the page, with its real facts, in the tone of the page. It must differ from those listed in "taken".',
			'No emoji, no "Discover", no "Welcome", no title repeated.',
		);
	}
	$words = 'post' === $kind ? ( isset( $sent['words'] ) ? clean_text( $sent['words'] ) : (string) get_post_meta( $object->ID, META . 'words', true ) ) : '';
	if ( '' !== $words ) {
		$ask['search'] = $words;
		$rules[]       = 'People should find it by typing what is in "search": say those words, in a sentence that reads well.';
	}
	$ask['taken'] = taken_texts( $title ? 'title' : 'description', $kind, 'post' === $kind ? $object->ID : $object->term_id );
	$answer       = Ai::ask( implode( "\n", $rules ), array_filter( $ask ), array( 'text' => $title ? 'The title' : 'The description' ) );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	$idea = clean_text( trim( str_replace( array( '{', '}' ), '', $answer['text'] ), " \"“”«»\n" ) );
	if ( 'title' !== $what ) {
		return $idea;
	}
	// With the rest that titles of this kind have, such as the name of the site.
	$key     = 'post' === $kind ? post_key( $object ) : 'tax_' . $object->taxonomy;
	$pattern = pattern( $key, 'title', language( $kind, $object ) );
	$pattern = false !== strpos( $pattern, '{title}' ) ? $pattern : '{title} {sep} {site}';
	$whole   = str_replace( '{title}', $idea, $pattern );
	return text_width( fill_with( $whole, values_of( $kind, $object ) ), 20 ) > TITLE_ROOM ? $idea : $whole;
}

/**
 * What a page without a text of its own lists: the last posts of a category, of the blog or of the shop.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return string[]
 */
function listed_names( $kind, $object ) {
	$ask = array(
		'numberposts' => 10,
		'post_status' => 'publish',
		'post_type'   => 'any',
	);
	if ( 'term' === $kind ) {
		$ask['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => $object->taxonomy,
				'terms'    => $object->term_id,
			),
		);
	} elseif ( (int) get_option( 'page_for_posts' ) === $object->ID || shop_page() === $object->ID ) {
		$ask['post_type'] = shop_page() === $object->ID ? 'product' : 'post';
	} else {
		return array();
	}
	return array_map( __NAMESPACE__ . '\\plain', wp_list_pluck( get_posts( $ask ), 'post_title' ) );
}

/**
 * Some texts that other pages have, so that a new one differs: first those that are the same as this page.
 *
 * @param string $column words, title or description.
 * @param string $kind   post or term.
 * @param int    $id     Its ID.
 * @return string[]
 */
function taken_texts( $column, $kind, $id ) {
	global $wpdb;
	$loud = $wpdb->suppress_errors();
	$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT type, lang, words_hash, title_hash, description_hash FROM %i WHERE kind = %s AND object = %d', table(), $kind, $id ) ); // phpcs:ignore WordPress.DB
	$some = $row ? $wpdb->get_col( $wpdb->prepare( "SELECT $column FROM %i WHERE type = %s AND lang = %s AND NOT ( kind = %s AND object = %d ) AND $column <> '' ORDER BY {$column}_hash = %s DESC, changed DESC LIMIT 12", table(), $row->type, $row->lang, $kind, $id, $row->{$column . '_hash'} ) ) : array(); // phpcs:ignore WordPress.DB -- One of our two columns.
	$wpdb->suppress_errors( $loud );
	return array_values( array_unique( $some ) );
}

/**
 * Suggests what a picture shows, by looking at it.
 *
 * @param string[] $sent picture: its name in the list of the pictures without a text.
 * @return string|\WP_Error
 */
function picture_idea( array $sent ) {
	global $wpdb;
	$key = isset( $sent['picture'] ) ? $sent['picture'] : '';
	$row = current_user_can( 'edit_others_posts' ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT object, attachment FROM %i WHERE picture = %s LIMIT 1', pictures_table(), $key ) ) : null; // phpcs:ignore WordPress.DB
	if ( ! $row ) {
		return new \WP_Error( 'openplug_wrong_input', __( 'This picture is not in the list any more. Load the page again.', 'openplug-seo' ) );
	}
	$file = $row->attachment ? picture_file( (int) $row->attachment ) : '';
	if ( '' === $file ) {
		return new \WP_Error( 'openplug_wrong_input', __( 'This picture is not in the Media Library: your AI can’t look at it.', 'openplug-seo' ) );
	}
	$post   = get_post( $row->object );
	$answer = Ai::ask(
		"Look at the picture and say what it shows, to somebody who can't see it and is reading the page it is on.\nOne short sentence, at most 110 characters, in the language given. Begin with the thing itself, never with \"Picture of\". No full stop at the end. Say only what is really visible.",
		array(
			'language' => $post ? idea_language( 'post', $post ) : get_locale(),
			'page'     => $post ? plain( $post->post_title ) : '',
		),
		array( 'text' => 'What the picture shows' ),
		$file
	);
	return is_wp_error( $answer ) ? $answer : rtrim( clean_text( $answer['text'] ), '. ' );
}

/**
 * A copy of a picture big enough to understand it, and small enough to send.
 *
 * @param int $id ID in the Media Library.
 * @return string Path, or empty.
 */
function picture_file( $id ) {
	$file = (string) get_attached_file( $id );
	$size = image_get_intermediate_size( $id, 'large' );
	$size = $size ? $size : image_get_intermediate_size( $id, 'medium' );
	if ( $size && ! empty( $size['file'] ) ) {
		$small = path_join( dirname( $file ), wp_basename( $size['file'] ) );
		$file  = is_readable( $small ) ? $small : $file;
	}
	return is_readable( $file ) && filesize( $file ) < 4 * MB_IN_BYTES && preg_match( '/\.(jpe?g|png|webp|gif)$/i', $file ) ? $file : '';
}
