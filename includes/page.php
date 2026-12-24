<?php
/**
 * Works out title, description, image and address of the page being shown.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Post whose fields count for the page being shown: the post itself, or the page chosen to
 * hold a list, such as the blog and the shop.
 *
 * @return int 0 when there is none.
 */
function current_post() {
	if ( is_singular() || ( is_home() && ! is_front_page() ) ) {
		return get_queried_object_id();
	}
	return is_post_type_archive( 'product' ) && ! is_search() ? shop_page() : 0;
}

/**
 * Page of the shop. WooCommerce shows it as the archive of the products.
 *
 * @return int 0 when there is none.
 */
function shop_page() {
	return function_exists( 'wc_get_page_id' ) ? max( 0, (int) wc_get_page_id( 'shop' ) ) : 0;
}

/**
 * Content type of the post being shown. The global post is not a safe source: a list in the
 * header can leave another one there.
 *
 * @return string
 */
function shown_type() {
	$post = get_queried_object();
	return $post instanceof \WP_Post ? $post->post_type : '';
}

/**
 * A value written by hand for the current post or term.
 *
 * @param string $key Name of the field, such as title.
 * @return string
 */
function own( $key ) {
	$post = current_post();
	if ( $post ) {
		return (string) get_post_meta( $post, META . $key, true );
	}
	if ( is_category() || is_tag() || is_tax() ) {
		return (string) get_term_meta( get_queried_object_id(), META . $key, true );
	}
	return '';
}

/**
 * Template from the settings for the current kind of page.
 *
 * @param string $what title or description.
 * @return string
 */
function template( $what ) {
	$key = '';
	if ( is_front_page() ) {
		$key = 'home';
	} elseif ( is_singular() ) {
		$key = 'type_' . shown_type();
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$key = 'tax_' . get_queried_object()->taxonomy;
	} elseif ( is_author() ) {
		$key = 'author';
	} elseif ( is_post_type_archive() && ! is_search() ) {
		$key = 'archive_' . archive_type();
	}
	return pattern( $key, $what );
}

/**
 * Content type of the archive being shown.
 *
 * @return string
 */
function archive_type() {
	$type = get_query_var( 'post_type' );
	return (string) ( is_array( $type ) ? reset( $type ) : $type );
}

/**
 * Template for a kind of page.
 *
 * @param string $key  home, author, or a type, tax or archive with its name. Empty for the others.
 * @param string $what     title or description.
 * @param string $language Its language, when it is not the one of the page being shown.
 * @return string
 */
function pattern( $key, $what, $language = '' ) {
	if ( 'home' === $key ) {
		return settings()->text( 'home_' . $what, $language );
	}
	$template = '' !== $key ? settings()->text( $what . '_' . $key, $language ) : '';
	if ( '' !== $template ) {
		return $template;
	}
	return 'title' === $what ? '{title} {sep} {site}' : '';
}

/**
 * Replaces {title}, {site} and the other placeholders.
 *
 * @param string $template Text with placeholders.
 * @return string
 */
function fill( $template ) {
	if ( false === strpos( $template, '{' ) ) {
		return fill_with( $template, array() );
	}
	$post   = is_singular() ? get_queried_object() : null;
	$author = $post ? $post->post_author : ( is_author() ? get_queried_object_id() : 0 );
	$values = array(
		'{title}'    => plain_title(),
		'{site}'     => get_bloginfo( 'name', 'display' ),
		'{tagline}'  => get_bloginfo( 'description', 'display' ),
		'{sep}'      => settings()->get( 'separator' ),
		'{author}'   => $author ? get_the_author_meta( 'display_name', $author ) : '',
		'{date}'     => $post ? get_the_date( '', $post ) : '',
		'{year}'     => wp_date( 'Y' ),
		'{excerpt}'  => false !== strpos( $template, '{excerpt}' ) ? summary() : '',
	);
	$values  += array_fill_keys( array( '{category}', '{categories}' ), '' );
	if ( $post && false !== strpos( $template, '{categor' ) ) {
		$names                  = category_names( $post );
		$values['{category}']   = (string) reset( $names );
		$values['{categories}'] = implode( ', ', $names );
	}

	/**
	 * Filters the placeholders, to add new ones.
	 *
	 * @param array $values Placeholder => text.
	 */
	return fill_with( $template, apply_filters( 'openplug_seo_placeholders', $values ) );
}

/**
 * Names of the categories of a post, or of what works as such for its content type. The main one first.
 *
 * @param \WP_Post $post Post.
 * @return string[]
 */
function category_names( $post ) {
	return wp_list_pluck( categories_of( $post ), 'name' );
}

/**
 * Replaces the placeholders with the values given.
 *
 * @param string $template Text with placeholders.
 * @param array  $values   Placeholder => text.
 * @return string
 */
function fill_with( $template, array $values ) {
	if ( false === strpos( $template, '{' ) ) {
		return trim( $template );
	}
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strtr( $template, $values ), ENT_QUOTES, 'UTF-8' ) ) );

	// An empty placeholder must not leave a separator hanging, or two in a row.
	$sep = preg_quote( (string) settings()->get( 'separator' ), '/' );
	return '' === $sep ? $text : preg_replace( "/^(?:$sep\s+)+|(?:\s+$sep)+$|(?:\s+$sep)+(?=\s+$sep\s)/u", '', $text );
}

/**
 * Name of the current page, without the site.
 *
 * @return string
 */
function plain_title() {
	if ( is_singular() || ( is_home() && ! is_front_page() ) ) {
		return wp_strip_all_tags( single_post_title( '', false ) );
	}
	if ( is_front_page() ) {
		return get_bloginfo( 'name', 'display' );
	}
	if ( is_search() ) {
		/* translators: %s: words searched for. */
		return sprintf( __( 'Search results for &#8220;%s&#8221;', 'openplug-seo' ), get_search_query( false ) );
	}
	if ( is_404() ) {
		return __( 'Page not found', 'openplug-seo' );
	}
	if ( is_category() || is_tag() || is_tax() ) {
		return single_term_title( '', false );
	}
	if ( is_author() ) {
		return get_the_author_meta( 'display_name', get_queried_object_id() );
	}
	if ( is_post_type_archive() ) {
		return archive_name( archive_type() );
	}
	return wp_strip_all_tags( get_the_archive_title() );
}

/**
 * Name of the archive of a content type.
 *
 * @param string $type Post type.
 * @return string
 */
function archive_name( $type ) {
	$shop = 'product' === $type ? shop_page() : 0;
	if ( $shop ) {
		return wp_strip_all_tags( get_the_title( $shop ) );
	}
	$object = get_post_type_object( $type );
	// The filter is the one of WordPress, for who gives the archive another name.
	return $object ? (string) apply_filters( 'post_type_archive_title', $object->labels->name, $type ) : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
}

/**
 * Title of the current page.
 *
 * @return string
 */
function title() {
	$own   = own( 'title' );
	$title = fill( '' !== $own ? $own : template( 'title' ) );
	$page  = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	if ( $page > 1 ) {
		/* translators: %s: page number. */
		$title .= ' ' . settings()->get( 'separator' ) . ' ' . sprintf( __( 'Page %s', 'openplug-seo' ), number_format_i18n( $page ) );
	}
	return (string) apply_filters( 'openplug_seo_title', $title );
}

/**
 * Description of the current page.
 *
 * @return string
 */
function description() {
	$own         = own( 'description' );
	$template    = '' !== $own ? $own : template( 'description' );
	$description = '' !== $template ? fill( $template ) : summary();
	return (string) apply_filters( 'openplug_seo_description', $description );
}

/**
 * Title for social networks.
 *
 * @return string
 */
function social_title() {
	$own = own( 'social_title' );
	return '' !== $own ? fill( $own ) : title();
}

/**
 * Description for social networks.
 *
 * @return string
 */
function social_description() {
	$own = own( 'social_description' );
	return '' !== $own ? fill( $own ) : description();
}

/**
 * Text taken from the excerpt, the content or the term description.
 *
 * @return string
 */
function summary() {
	static $done = array(); // It is asked for twice on each page, and long posts take a while.
	$text = '';
	$post = current_post();
	if ( $post ) {
		$post = get_post( $post );
		if ( ! $post || post_password_required( $post ) ) {
			return '';
		}
		if ( ! isset( $done[ $post->ID ] ) ) {
			$done[ $post->ID ] = shorten( post_text( $post, true ) );
		}
		return $done[ $post->ID ];
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$text = term_description();
	} elseif ( is_author() ) {
		$text = get_the_author_meta( 'description', get_queried_object_id() );
	} elseif ( is_post_type_archive() ) {
		$text = get_the_post_type_description();
	}
	return shorten( $text );
}

/**
 * Text of a post, without what only makes sense on the page.
 *
 * @param \WP_Post $post    Post.
 * @param bool     $excerpt Whether the excerpt comes first, when there is one.
 * @return string
 */
function post_text( $post, $excerpt = false ) {
	if ( $excerpt && '' !== trim( $post->post_excerpt ) ) {
		return strip_shortcodes( $post->post_excerpt );
	}
	$text  = strip_shortcodes( $post->post_content );
	$level = ob_get_level();
	try {
		return excerpt_remove_blocks( $text );
	} catch ( \Throwable $error ) {
		// A block of another plugin that breaks must not stop the check of the whole site.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		return $text;
	}
}

/**
 * Plain text, cut at a word where search results end.
 *
 * @param string $text Text or HTML.
 * @return string
 */
function shorten( $text ) {
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $text ) ), ENT_QUOTES, 'UTF-8' ) ) );
	if ( mb_strlen( $text ) <= 160 && text_width( $text, 14 ) <= DESCRIPTION_ROOM ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, 158 );
	$end = strrpos( $cut, ' ' );
	$cut = $end ? substr( $cut, 0, $end ) : $cut;
	while ( text_width( $cut . '…', 14 ) > DESCRIPTION_ROOM ) {
		// By words, or by letters in the languages that don't divide them.
		$end = strrpos( $cut, ' ' );
		$cut = $end ? substr( $cut, 0, $end ) : mb_substr( $cut, 0, -1 );
	}
	return rtrim( $cut, ' ,;:.-' ) . '…';
}

/**
 * Address of the home page, in the language of the page being shown. Most plugins for languages change home_url();
 * one leaves it as it is, and has a function of its own.
 *
 * @return string
 */
function front_url() {
	return function_exists( 'pll_home_url' ) && function_exists( 'pll_current_language' ) && pll_current_language() ? pll_home_url() : home_url( '/' );
}

/**
 * Address search engines should use for this page.
 *
 * @return string
 */
function canonical() {
	$own = own( 'canonical' );
	if ( '' !== $own ) {
		return absolute( $own );
	}
	if ( is_404() || is_search() ) {
		return '';
	}
	if ( is_singular() && ! is_front_page() ) {
		// Never without the ID: WordPress would take the global post, which may be another one.
		return get_queried_object_id() ? (string) wp_get_canonical_url( get_queried_object_id() ) : '';
	}
	$url = '';
	if ( is_front_page() ) {
		$url = front_url();
	} elseif ( is_home() ) {
		$url = get_option( 'page_for_posts' ) ? get_permalink( get_option( 'page_for_posts' ) ) : front_url();
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$url = get_term_link( get_queried_object() );
	} elseif ( is_author() ) {
		$url = get_author_posts_url( get_queried_object_id() );
	} elseif ( is_post_type_archive() ) {
		$url = get_post_type_archive_link( archive_type() );
	} elseif ( is_date() ) {
		$url = date_url();
	}
	if ( ! is_string( $url ) || '' === $url ) {
		return '';
	}
	// WordPress moves the number of the page there, when a page is the front page.
	$paged = (int) get_query_var( is_singular() ? 'page' : 'paged' );
	if ( $paged > 1 ) {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() ) {
			return add_query_arg( 'paged', $paged, $url );
		}
		$parts = explode( '?', $url, 2 ); // Some addresses have a query also with permalinks.
		$url   = user_trailingslashit( trailingslashit( $parts[0] ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' ) . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}
	return $url;
}

/**
 * Address of the archive by date being shown.
 *
 * @return string Empty for those without one, such as a week or an hour.
 */
function date_url() {
	$all   = preg_replace( '/\D/', '', (string) get_query_var( 'm' ) ); // As in ?m=20240305, without permalinks.
	$year  = (int) get_query_var( 'year' );
	$month = (int) get_query_var( 'monthnum' );
	$day   = (int) get_query_var( 'day' );
	$year  = $year ? $year : (int) substr( $all, 0, 4 );
	$month = $month ? $month : (int) substr( $all, 4, 2 );
	$day   = $day ? $day : (int) substr( $all, 6, 2 );
	if ( ! $year || is_time() ) {
		return '';
	}
	if ( is_day() ) {
		return $month && $day ? get_day_link( $year, $month, $day ) : '';
	}
	if ( is_month() ) {
		return $month ? get_month_link( $year, $month ) : '';
	}
	return is_year() ? get_year_link( $year ) : '';
}

/**
 * Whole address, from one that starts at the root of the site.
 *
 * @param string $url Address, such as /page/.
 * @return string
 */
function absolute( $url ) {
	return preg_match( '#^/(?!/)#', $url ) ? preg_replace( '#^([a-z]+://[^/]+).*$#i', '$1', home_url() ) . $url : $url;
}

/**
 * Picture for social previews: address, width, height and alternative text.
 *
 * @return array{url:string,width:int,height:int,alt:string}|null
 */
function image() {
	$url  = own( 'image' );
	$id   = (int) own( 'image_id' );
	$post = current_post();
	if ( '' === $url && $post ) {
		$id = (int) get_post_thumbnail_id( $post );
	}
	if ( '' === $url && ! $id ) {
		list( $url, $id ) = default_image();
	}
	$data = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
	if ( $data ) {
		return array(
			'url'    => $data[0],
			'width'  => (int) $data[1],
			'height' => (int) $data[2],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}
	return '' === $url ? null : array(
		'url'    => $url,
		'width'  => 0,
		'height' => 0,
		'alt'    => '',
	);
}

/**
 * The picture for the pages without one, in the language of the page.
 *
 * @param string $language Language, when it is not the one of the page being shown.
 * @return array{0:string,1:int} Address, and ID in the Media Library.
 */
function default_image( $language = '' ) {
	$language = '' !== $language ? $language : current_language();
	$others   = (array) settings()->get( '_lang' );
	$own      = isset( $others[ $language ]['image'] ) ? (string) $others[ $language ]['image'] : '';
	if ( '' !== $own ) {
		return array( $own, isset( $others[ $language ]['image_id'] ) ? (int) $others[ $language ]['image_id'] : 0 );
	}
	return array( (string) settings()->get( 'image' ), (int) settings()->get( 'image_id' ) );
}

/**
 * Whether search engines should leave this page out.
 *
 * @return bool
 */
function is_hidden() {
	$own = own( 'noindex' );
	if ( '1' === $own ) {
		return true;
	}
	if ( is_front_page() || SHOWN === $own ) {
		return false; // Who hides the pages does not mean the whole site.
	}
	$post = current_post() ? get_post( current_post() ) : null;
	if ( $post && type_hidden( $post ) ) {
		return true;
	}
	if ( is_post_type_archive() && in_array( archive_type(), (array) settings()->get( 'noindex_types' ), true ) ) {
		return true;
	}
	if ( is_category() || is_tag() || is_tax() ) {
		return in_array( get_queried_object()->taxonomy, (array) settings()->get( 'noindex_taxes' ), true );
	}
	return is_search() || is_404() || ( is_author() && settings()->get( 'noindex_author' ) ) || ( is_date() && settings()->get( 'noindex_date' ) );
}

/**
 * Whether a post is hidden with all those of its kind.
 *
 * @param \WP_Post $post Post.
 * @return bool
 */
function type_hidden( $post ) {
	$types = (array) settings()->get( 'noindex_types' );
	if ( 'home' === post_key( $post ) ) {
		return false;
	}
	return in_array( $post->post_type, $types, true ) || ( shop_page() === $post->ID && in_array( 'product', $types, true ) ) || in_array( $post->ID, service_pages(), true );
}

/**
 * The pages of a shop that are only for who is buying: cart, checkout and account, in every language. WooCommerce asks
 * search engines to leave them out, so nobody has to write their texts.
 *
 * @return int[]
 */
function service_pages() {
	static $pages = null;
	if ( null === $pages || ! did_action( 'wp_loaded' ) ) {
		$pages = array();
		foreach ( function_exists( 'wc_get_page_id' ) ? array( 'cart', 'checkout', 'myaccount' ) : array() as $name ) {
			$id    = (int) wc_get_page_id( $name );
			$pages = $id > 0 ? array_merge( $pages, array( $id ), array_values( translations_of( $id ) ) ) : $pages;
		}
	}
	return $pages;
}

/**
 * Whether a post or term is hidden with all those of its kind, whatever it says of itself.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return bool
 */
function kind_hidden( $kind, $object ) {
	return 'post' === $kind ? type_hidden( $object ) : in_array( $object->taxonomy, (array) settings()->get( 'noindex_taxes' ), true );
}

/**
 * Kind of page a post is, as in pattern().
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function post_key( $post ) {
	$pages = 'page' === get_option( 'show_on_front' );
	if ( $pages && (int) get_option( 'page_on_front' ) === $post->ID ) {
		return 'home';
	}
	if ( $pages && (int) get_option( 'page_for_posts' ) === $post->ID ) {
		return '';
	}
	return shop_page() === $post->ID ? 'archive_product' : 'type_' . $post->post_type;
}

/**
 * Placeholders of a post or term, also when it is not the page being shown.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return array Placeholder => text.
 */
function values_of( $kind, $object ) {
	$values = array(
		'{title}'      => plain( 'post' === $kind ? $object->post_title : $object->name ),
		'{site}'       => plain( get_bloginfo( 'name', 'display' ) ),
		'{tagline}'    => plain( get_bloginfo( 'description', 'display' ) ),
		'{sep}'        => (string) settings()->get( 'separator' ),
		'{year}'       => wp_date( 'Y' ),
		'{author}'     => '',
		'{date}'       => '',
		'{category}'   => '',
		'{categories}' => '',
	);
	if ( 'post' === $kind ) {
		$names                  = array_map( __NAMESPACE__ . '\\plain', category_names( $object ) );
		$values['{author}']     = plain( get_the_author_meta( 'display_name', $object->post_author ) );
		$values['{date}']       = plain( get_the_date( '', $object ) );
		$values['{category}']   = (string) reset( $names );
		$values['{categories}'] = implode( ', ', $names );
	}
	return $values;
}

/**
 * Title and description of any post or term: what is written by hand, what would be there
 * without it, and what is shown.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return array{own:array,automatic:array,shown:array} Each with title and description.
 */
function texts( $kind, $object ) {
	$values = values_of( $kind, $object );
	if ( 'term' === $kind ) {
		$key  = 'tax_' . $object->taxonomy;
		$text = $object->description;
	} else {
		$key  = post_key( $object );
		$text = '' !== $object->post_password ? '' : post_text( $object, true );
	}
	$values['{excerpt}'] = shorten( $text );
	$language            = language( $kind, $object );
	$texts               = array();
	foreach ( array( 'title', 'description' ) as $what ) {
		$pattern                     = pattern( $key, $what, $language );
		$own                         = (string) get_metadata( $kind, 'term' === $kind ? $object->term_id : $object->ID, META . $what, true );
		$texts['own'][ $what ]       = $own;
		$texts['automatic'][ $what ] = fill_with( '' !== $pattern ? $pattern : '{excerpt}', $values );
		$texts['shown'][ $what ]     = '' !== $own ? fill_with( $own, $values ) : $texts['automatic'][ $what ];
	}
	return $texts;
}

/**
 * Text without tags and entities.
 *
 * @param string $text Text ready for HTML.
 * @return string
 */
function plain( $text ) {
	return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
}
