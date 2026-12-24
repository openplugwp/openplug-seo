<?php
/**
 * Shows, while writing, how a page will look in search results and on social networks.
 *
 * The page works the same without it: editor.js fills it in and shows it.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_editor' );

/**
 * Loads script and style where there are our fields.
 *
 * @param string $hook Current admin page.
 */
function enqueue_editor( $hook ) {
	$screen = get_current_screen();
	$post   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
	if ( $post ? ! isset( post_types()[ $screen->post_type ] ) : 'term.php' !== $hook && ! settings()->is_here() ) {
		return;
	}
	$words = preview_words();
	$needs = array( 'openplug-seo-preview' );
	$name  = 'editor';
	if ( $post && $screen->is_block_editor() ) {
		$name  = 'sidebar';
		$needs = array_merge( $needs, array( 'wp-plugins', 'wp-rich-text', 'wp-core-data', 'wp-html-entities', 'wp-editor', 'wp-edit-post', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-data' ) );
		$words = $words + array(
			'name'   => __( 'SEO', 'openplug-seo' ),
			'remove' => __( 'Remove the picture', 'openplug-seo' ),
			'off'    => __( 'Previews on social networks are turned off in the settings of OPSeo.', 'openplug-seo' ),
			'social' => (bool) settings()->get( 'social' ),
			'icon'   => (string) get_site_icon_url( 64 ),
			'groups' => array_map(
				function ( $group ) {
					$group['fields'] = array_map( __NAMESPACE__ . '\\plain_pair', $group['fields'] );
					return $group;
				},
				field_groups()
			),
			'page'   => get_post() ? post_preview( get_post() ) : null,
			'more'   => post_words(),
			'look'   => look_words(),
			'grade'  => get_post() ? grade_data( get_post() ) : null,
			'known'  => get_post() ? known_of( get_post()->ID ) : new \stdClass(),
			'kinds'  => about_kinds(),
			'asks'   => get_post() ? links_data( get_post() ) : null,
			'tax'    => category_field( $screen->post_type ),
			'ai'     => get_post() && Ai::ready() ? array(
				'url'     => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( IDEA ),
				'page'    => 'post-' . get_post()->ID,
				'suggest' => __( 'Suggest', 'openplug-seo' ),
				'again'   => __( 'Another one', 'openplug-seo' ),
				'read'    => __( 'Written by your AI from the text of this page: read it. It is saved with the page.', 'openplug-seo' ),
			) : null,
		);
	} elseif ( current_user_can( 'upload_files' ) ) {
		// WordPress listens to the first call only: it must know the post.
		wp_enqueue_media( $post && get_post() ? array( 'post' => get_post()->ID ) : array() );
	}
	if ( $post && 'editor' === $name ) {
		$words['more'] = post_words();
	}
	wp_enqueue_style( 'openplug-seo-editor', plugins_url( 'editor.css', __FILE__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-seo-preview', plugins_url( 'preview.js', __FILE__ ), array(), VERSION, true );
	wp_enqueue_script( 'openplug-seo-' . $name, plugins_url( $name . '.js', __FILE__ ), $needs, VERSION, true );
	wp_add_inline_script( 'openplug-seo-preview', 'window.openplugSeo = ' . wp_json_encode( $words, JSON_HEX_TAG ) . ';', 'before' );
}

/**
 * Words of the panel in the block editor.
 *
 * @return string[]
 */
function look_words() {
	return array(
		'name'   => __( 'SEO', 'openplug-seo' ),
		'show'   => __( 'Show', 'openplug-seo' ),
		'all'    => __( 'Social networks, links and more', 'openplug-seo' ),
		'hidden' => __( 'This page is hidden from search engines.', 'openplug-seo' ),
	);
}

/**
 * What the list of pages knows of one that can't be seen from its text.
 *
 * @param int $id Post ID.
 * @return array Whether all those of its kind are hidden, and the pictures that only decorate.
 */
function known_of( $id ) {
	$known = array( 'hidden' => kind_hidden( 'post', get_post( $id ) ) );
	// Pictures marked as decoration need no text.
	preg_match_all( '/wp-image-(\d+)/', (string) get_post_field( 'post_content', $id ), $found );
	$known['decoration'] = array_values(
		array_filter(
			array_map( 'intval', array_unique( $found[1] ) ),
			static function ( $picture ) {
				return (bool) get_post_meta( $picture, META . 'decoration', true );
			}
		)
	);
	return $known;
}

/**
 * How the block editor calls the categories of a kind of content.
 *
 * @param string $type Post type.
 * @return array|null name of the taxonomy, and of its field. Null when it has none, or not in the block editor.
 */
function category_field( $type ) {
	$taxonomy = get_taxonomy( main_taxonomy( $type ) );
	return $taxonomy && $taxonomy->show_in_rest ? array(
		'name'  => $taxonomy->name,
		'field' => $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name,
	) : null;
}

/**
 * Words of the scripts.
 *
 * @return string[]
 */
function preview_words() {
	return array(
		'choose' => __( 'Choose a picture', 'openplug-seo' ),
		'use'    => __( 'Use this picture', 'openplug-seo' ),
		/* translators: %s: number of characters. */
		'fits'   => __( '%s characters', 'openplug-seo' ),
		/* translators: %s: number of characters. */
		'cut'    => __( '%s characters: the end may be cut off.', 'openplug-seo' ),
		'none'   => __( 'Nothing to take it from: write one or two sentences.', 'openplug-seo' ),
	);
}

/**
 * Label and help without HTML.
 *
 * @param string[] $field Label and help.
 * @return string[]
 */
function plain_pair( array $field ) {
	return array_map( __NAMESPACE__ . '\\plain', $field );
}

/**
 * What the preview needs to know about a post or term.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @param string            $key    Kind of page, as in pattern().
 * @param string            $url    Its address.
 * @param string            $text   Its text.
 * @return array
 */
function preview( $kind, $object, $key, $url, $text ) {
	$language = language( $kind, $object );
	return array(
		'patterns' => array(
			'title'       => pattern( $key, 'title', $language ),
			'description' => pattern( $key, 'description', $language ),
		),
		'values'   => values_of( $kind, $object ),
		'text'     => shorten( $text ),
		'url'      => $url,
		'featured' => 'post' === $kind ? (string) get_the_post_thumbnail_url( $object, 'large' ) : '',
		'image'    => default_image( $language )[0],
		'choices'  => choices( $kind, $object ),
	);
}

/**
 * What can be chosen for search engines, where a box to hide the page is not enough: all those of its kind are hidden.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return array[]|null Value and label of each. Null for the box alone.
 */
function choices( $kind, $object ) {
	$hidden = kind_hidden( $kind, $object );
	if ( ! $hidden && SHOWN !== get_metadata( $kind, 'post' === $kind ? $object->ID : $object->term_id, META . 'noindex', true ) ) {
		return null;
	}
	return array(
		array(
			'value' => '',
			'label' => $hidden ? __( 'Like the others of its kind: hidden', 'openplug-seo' ) : __( 'Like the others of its kind: shown', 'openplug-seo' ),
		),
		array(
			'value' => SHOWN,
			'label' => __( 'Always shown', 'openplug-seo' ),
		),
		array(
			'value' => '1',
			'label' => __( 'Always hidden', 'openplug-seo' ),
		),
	);
}

/**
 * The same, for a post.
 *
 * @param \WP_Post $post Post.
 * @return array
 */
function post_preview( $post ) {
	$preview = preview( 'post', $post, post_key( $post ), (string) get_permalink( $post ), post_text( $post ) );
	if ( 'auto-draft' === $post->post_status ) {
		$preview['values']['{title}'] = '';
	}
	return $preview;
}

/**
 * The same, for a term.
 *
 * @param \WP_Term $term Term.
 * @return array
 */
function term_preview( $term ) {
	$url = get_term_link( $term );
	return preview( 'term', $term, 'tax_' . $term->taxonomy, is_string( $url ) ? $url : '', $term->description );
}

/**
 * Prints an empty preview. The labels are for screen readers too: what it shows comes from the fields.
 *
 * @param string $group search or social.
 */
function render_preview( $group ) {
	if ( 'social' === $group ) {
		if ( ! settings()->get( 'social' ) ) {
			echo '<p class="description">' . esc_html__( 'Previews on social networks are turned off in the settings of OPSeo.', 'openplug-seo' ) . '</p>';
			return;
		}
		echo '<div class="openplug-seo-preview" data-preview="social" role="group" aria-label="' . esc_attr__( 'Preview on social networks', 'openplug-seo' ) . '" hidden><div class="openplug-seo-card"><img alt="" hidden><div><span data-part="host"></span><strong data-part="title"></strong><span data-part="description"></span></div></div></div>';
		return;
	}
	$icon = get_site_icon_url( 64 );
	echo '<div class="openplug-seo-preview" data-preview="search" role="group" aria-label="' . esc_attr__( 'Preview in search results', 'openplug-seo' ) . '" hidden><p class="openplug-seo-devices">';
	printf( '<button type="button" class="button button-small" data-device="computer" aria-pressed="true">%s</button> <button type="button" class="button button-small" data-device="phone" aria-pressed="false">%s</button>', esc_html__( 'Computer', 'openplug-seo' ), esc_html__( 'Phone', 'openplug-seo' ) );
	echo '</p><div class="openplug-seo-result"><div class="openplug-seo-site">';
	echo $icon ? '<img src="' . esc_url( $icon ) . '" alt="">' : '<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>';
	echo '<span><span data-part="site"></span><span data-part="address"></span></span></div><strong data-part="title"></strong><span data-part="description"></span></div></div>';
}
