<?php
/**
 * Titles built by clicking: what the script needs to show pieces instead of codes, and the result beside.
 *
 * The fields stay plain text with codes such as {title}: without the script they are written by hand.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_titles', 20 );

/**
 * Whether the page being shown has patterns to write.
 *
 * @return bool
 */
function has_patterns() {
	if ( ! settings()->is_here() ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only what is shown.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	return 'settings' === $tab || isset( $_GET['setup'] ) || ( '' === $tab && settings()->needs_setup() );
	// phpcs:enable
}

/**
 * Loads the script.
 */
function enqueue_titles() {
	if ( ! has_patterns() ) {
		return;
	}
	wp_enqueue_script( 'openplug-seo-titles', plugins_url( 'titles.js', __FILE__ ), array( 'openplug-seo-preview' ), VERSION, true );
	wp_add_inline_script( 'openplug-seo-titles', 'window.openplugSeoTitles = ' . wp_json_encode( titles_data(), JSON_HEX_TAG ) . ';', 'before' );
	add_action(
		'admin_footer',
		function () {
			echo '<template id="openplug-seo-result">';
			render_preview( 'search' );
			echo '</template>';
		}
	);
}

/**
 * Pieces, usual patterns, and a real page for each kind.
 *
 * @return array
 */
function titles_data() {
	$usual  = array(
		'title'       => '{title} {sep} {site}',
		'description' => '{excerpt}',
	);
	$same   = array( '{sep}', '{site}', '{tagline}', '{year}' );
	$kinds  = array();
	$home   = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
	$values = $home ? texts_values( 'post', $home ) : site_values();
	$kinds['home'] = array(
		'fields' => array(
			'title'       => 'home_title',
			'description' => 'home_description',
		),
		'usual'  => array(
			'title'       => defaults()['home_title'],
			'description' => defaults()['home_description'],
		),
		'empty'  => false, // Empty is a choice of its own there.
		'pieces' => $home ? array_merge( array( '{title}' ), $same, array( '{excerpt}' ) ) : $same,
		'values' => $values,
		'url'    => home_url( '/' ),
		'name'   => '',
	);
	$add = function ( $key, array $pieces, array $sample = array() ) use ( &$kinds, $usual ) {
		$kinds[ $key ] = array(
			'fields' => array(
				'title'       => 'title_' . $key,
				'description' => 'description_' . $key,
			),
			'usual'  => $usual,
			'empty'  => true,
			'pieces' => $pieces,
		) + $sample;
	};
	foreach ( post_types() as $type ) {
		$post = get_posts(
			array(
				'post_type'    => $type->name,
				'post_status'  => 'publish',
				'numberposts'  => 1,
				'has_password' => false,
				'exclude'      => array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ), shop_page() ) ), // They follow other patterns.
			)
		);
		$add(
			'type_' . $type->name,
			array( '{title}', '{sep}', '{site}', '{category}', '{categories}', '{author}', '{date}', '{year}', '{tagline}', '{excerpt}' ),
			$post ? array(
				'values' => texts_values( 'post', $post[0] ),
				'url'    => (string) get_permalink( $post[0] ),
				'name'   => plain( $post[0]->post_title ),
			) : array()
		);
		if ( $type->has_archive ) {
			$name = plain( archive_name( $type->name ) );
			$add(
				'archive_' . $type->name,
				array_merge( array( '{title}' ), $same, array( '{excerpt}' ) ),
				array(
					'values' => array(
						'{title}'   => $name,
						'{excerpt}' => shorten( (string) $type->description ),
					) + site_values(),
					'url'    => (string) get_post_type_archive_link( $type->name ),
					'name'   => $name,
				)
			);
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy' => $taxonomy->name,
				'number'   => 1,
				'orderby'  => 'count',
				'order'    => 'DESC',
			)
		);
		$term  = is_array( $terms ) && $terms ? reset( $terms ) : null;
		$link  = $term ? get_term_link( $term ) : '';
		$add(
			'tax_' . $taxonomy->name,
			array_merge( array( '{title}' ), $same, array( '{excerpt}' ) ),
			$term ? array(
				'values' => texts_values( 'term', $term ),
				'url'    => is_string( $link ) ? $link : '',
				'name'   => plain( $term->name ),
			) : array()
		);
	}
	$user = wp_get_current_user();
	$add(
		'author',
		array_merge( array( '{title}' ), $same, array( '{excerpt}' ) ),
		array(
			'values' => array(
				'{title}'   => plain( $user->display_name ),
				'{author}'  => plain( $user->display_name ),
				'{excerpt}' => shorten( (string) $user->description ),
			) + site_values(),
			'url'    => get_author_posts_url( $user->ID ),
			'name'   => plain( $user->display_name ),
		)
	);
	return array(
		'option' => 'openplug_seo',
		'kinds'  => $kinds,
		'words'  => piece_words() + array(
			'name'       => __( 'Name', 'openplug-seo' ),
			'add'        => __( 'Insert', 'openplug-seo' ),
			/* translators: %s: name of a piece, such as Site name. */
			'added'      => __( 'Add %s', 'openplug-seo' ),
			/* translators: %s: name of a piece, such as Site name. */
			'remove'     => __( 'Remove %s', 'openplug-seo' ),
			'text'       => __( 'Your words', 'openplug-seo' ),
			'usual'      => __( 'Put back the usual one', 'openplug-seo' ),
			/* translators: %s: name of a page. */
			'sample'     => __( 'In Google: %s', 'openplug-seo' ),
			'home'       => __( 'In Google', 'openplug-seo' ),
			'untold'     => __( 'There is no text to take a description from: write one or two sentences above, or Google chooses a piece of the page.', 'openplug-seo' ),
			'textless'   => __( 'This page has no text to take a description from. Write one only for it: click its state in the list of pages.', 'openplug-seo' ),
			'untagged'   => __( 'Your site has no tagline, so there is no description. Write one or two sentences above.', 'openplug-seo' ),
			'none'       => __( 'As soon as there is a page of this kind, here is how it looks in Google.', 'openplug-seo' ),
		),
	);
}

/**
 * Names of the pieces.
 *
 * @return string[] By code.
 */
function piece_words() {
	return array(
		'{title}'      => __( 'Title', 'openplug-seo' ),
		'{site}'       => __( 'Site name', 'openplug-seo' ),
		'{tagline}'    => __( 'Tagline', 'openplug-seo' ),
		'{sep}'        => __( 'Separator', 'openplug-seo' ),
		'{category}'   => __( 'Category', 'openplug-seo' ),
		'{categories}' => __( 'All categories', 'openplug-seo' ),
		'{author}'     => __( 'Author', 'openplug-seo' ),
		'{date}'       => __( 'Date', 'openplug-seo' ),
		'{year}'       => __( 'This year', 'openplug-seo' ),
		'{excerpt}'    => __( 'Its text', 'openplug-seo' ),
	);
}

/**
 * Values of the pieces that are the same on every page.
 *
 * @return array
 */
function site_values() {
	return array(
		'{title}'      => plain( get_bloginfo( 'name', 'display' ) ),
		'{site}'       => plain( get_bloginfo( 'name', 'display' ) ),
		'{tagline}'    => plain( get_bloginfo( 'description', 'display' ) ),
		'{sep}'        => (string) settings()->get( 'separator' ),
		'{year}'       => wp_date( 'Y' ),
		'{author}'     => '',
		'{date}'       => '',
		'{category}'   => '',
		'{categories}' => '',
		'{excerpt}'    => '',
	);
}

/**
 * Values of the pieces for a page, with its text.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return array
 */
function texts_values( $kind, $object ) {
	return array( '{excerpt}' => shorten( 'post' === $kind ? post_text( $object, true ) : $object->description ) ) + values_of( $kind, $object );
}
