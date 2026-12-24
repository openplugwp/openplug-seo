<?php
/**
 * Fields for single posts and terms.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_box' );
add_action( 'save_post', __NAMESPACE__ . '\\save_post_fields' );
add_action( 'edited_term', __NAMESPACE__ . '\\save_term_fields' );
add_action(
	'admin_init',
	function () {
		foreach ( taxonomies() as $taxonomy ) {
			add_action( $taxonomy->name . '_edit_form', __NAMESPACE__ . '\\render_term_fields', 20 );
		}
	}
);

/**
 * Fields, in groups. The first group is always open.
 *
 * @return array[] Each with a title and its fields: label and help.
 */
function field_groups() {
	return array(
		'search'   => array(
			'title'  => __( 'In search results', 'openplug-seo' ),
			'fields' => array(
				'words'       => array( __( 'Be found for', 'openplug-seo' ), __( 'What somebody would type in Google to find this page, such as “rooms with breakfast in Umbria”. Visitors do not see it.', 'openplug-seo' ) ),
				'title'       => array( __( 'Title', 'openplug-seo' ), __( 'Empty: the text in gray. <code>{title}</code> <code>{sep}</code> <code>{site}</code> work here too.', 'openplug-seo' ) ),
				'description' => array( __( 'Description', 'openplug-seo' ), __( 'Empty: taken from the excerpt or the text. Search engines may choose another piece of the page.', 'openplug-seo' ) ),
			),
		),
		'social'   => array(
			'title'  => __( 'On social networks', 'openplug-seo' ),
			'fields' => array(
				'social_title'       => array( __( 'Social title', 'openplug-seo' ), __( 'Empty: the same as in search results.', 'openplug-seo' ) ),
				'social_description' => array( __( 'Social description', 'openplug-seo' ), __( 'Empty: the same as in search results.', 'openplug-seo' ) ),
				'image'              => array( __( 'Social image', 'openplug-seo' ), __( '1200 by 630 pixels. Empty: the featured image.', 'openplug-seo' ) ),
			),
		),
		'indexing' => array(
			'title'  => __( 'Advanced', 'openplug-seo' ),
			'fields' => array(
				'noindex'   => array( __( 'Search engines', 'openplug-seo' ), __( 'Ask search engines not to show this page', 'openplug-seo' ) ),
				'canonical' => array( __( 'Canonical address', 'openplug-seo' ), __( 'Only if the same content lives at another address. This page then leaves the sitemap.', 'openplug-seo' ) ),
			),
		),
	);
}

/**
 * Adds the box to the classic editor. The block editor has our panel, which saves the same
 * fields: with both, the old values of one would replace the new ones of the other.
 *
 * @param string $type Post type.
 */
function add_box( $type ) {
	if ( isset( post_types()[ $type ] ) ) {
		add_meta_box( 'openplug-seo', __( 'Search and social', 'openplug-seo' ), __NAMESPACE__ . '\\render_box', $type, 'normal', 'high', array( '__back_compat_meta_box' => true ) );
	}
}

/**
 * Prints the box.
 *
 * @param \WP_Post $post Post.
 */
function render_box( $post ) {
	render_fields(
		function ( $key ) use ( $post ) {
			return get_post_meta( $post->ID, META . $key, true );
		},
		post_preview( $post ),
		$post
	);
}

/**
 * Prints the fields of a term.
 *
 * @param \WP_Term $term Term.
 */
function render_term_fields( $term ) {
	echo '<h2>' . esc_html__( 'Search and social', 'openplug-seo' ) . '</h2>';
	render_fields(
		function ( $key ) use ( $term ) {
			return get_term_meta( $term->term_id, META . $key, true );
		},
		term_preview( $term )
	);
}

/**
 * Prints the fields.
 *
 * @param callable      $read    Returns the saved value of a field.
 * @param array         $preview What the preview needs to know about the page.
 * @param \WP_Post|null $post    The post, for the groups that only posts have.
 */
function render_fields( $read, array $preview, $post = null ) {
	wp_nonce_field( 'openplug_seo_fields', 'openplug_seo_nonce', false );
	echo '<div class="openplug-seo-fields" data-openplug-seo="' . esc_attr( wp_json_encode( $preview, JSON_HEX_QUOT | JSON_HEX_AMP ) ) . '">';
	foreach ( field_groups() as $group => $content ) {
		if ( ! $post ) {
			unset( $content['fields']['words'] ); // Only posts have a score.
		}
		$values = array();
		foreach ( array_keys( $content['fields'] ) as $key ) {
			$values[ $key ] = (string) $read( $key );
		}
		if ( 'search' !== $group ) {
			// What is already filled in must be seen.
			printf( '<details%s><summary>%s</summary>', '' !== implode( '', $values ) ? ' open' : '', esc_html( $content['title'] ) );
		}
		if ( 'indexing' !== $group ) {
			render_preview( $group );
		}
		echo '<table class="form-table" role="presentation">';
		foreach ( $content['fields'] as $key => $field ) {
			render_row( $key, $field, $values[ $key ], $preview['choices'] );
		}
		echo '</table>';
		if ( $post && 'search' === $group ) {
			echo '<div class="openplug-seo-graded" aria-live="polite" data-openplug-grade="' . esc_attr( wp_json_encode( grade_data( $post ), JSON_HEX_QUOT | JSON_HEX_AMP ) ) . '"></div>';
		}
		echo 'search' !== $group ? '</details>' : '';
	}
	if ( $post ) {
		render_post_groups( $post, (int) $read( 'main_category' ) );
	}
	echo '</div>';
}

/**
 * Prints the groups only a post has: its main category, what it is about, the links to other pages.
 *
 * @param \WP_Post $post   Post.
 * @param int      $chosen ID of its main category, or 0.
 */
function render_post_groups( $post, $chosen ) {
	$terms = categories_of( $post );
	$words = post_words();
	if ( count( $terms ) > 1 ) {
		printf( '<details%s><summary>%s</summary><p><label for="openplug-seo-main">%s</label> <select id="openplug-seo-main" name="openplug_seo[main_category]" aria-describedby="openplug-seo-main-help"><option value="">%s</option>', $chosen ? ' open' : '', esc_html( $words['path'] ), esc_html( $words['main'] ), esc_html( $words['first'] ) );
		foreach ( $terms as $term ) {
			printf( '<option value="%d"%s>%s</option>', (int) $term->term_id, selected( $term->term_id, $chosen, false ), esc_html( plain( $term->name ) ) );
		}
		echo '</select></p><p class="description" id="openplug-seo-main-help">' . esc_html( $words['main_help'] ) . '</p></details>';
	}
	echo '<details' . ( about_of( $post->ID ) ? ' open' : '' ) . '><summary>' . esc_html( $words['about'] ) . '</summary>';
	render_about( $post );
	echo '</details>';
	if ( 'auto-draft' !== $post->post_status ) {
		echo '<details class="hide-if-no-js" data-openplug-links="' . esc_attr( wp_json_encode( links_data( $post ) ) ) . '"><summary>' . esc_html( $words['links'] ) . '</summary><p class="description">' . esc_html( $words['links_help'] ) . '</p><p><button type="button" class="button">' . esc_html( $words['look'] ) . '</button></p><div role="status"></div></details>';
	}
}

/**
 * What the scripts need to ask for the links of a post.
 *
 * @param \WP_Post $post Post.
 * @return array
 */
function links_data( $post ) {
	return array(
		'url'   => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'openplug_seo_links' ),
		'post'  => $post->ID,
	);
}

/**
 * Words of the groups only a post has, for the box and for the block editor.
 *
 * @return string[]
 */
function post_words() {
	return array(
		'path'       => __( 'Path from the home page', 'openplug-seo' ),
		'main'       => __( 'Main category', 'openplug-seo' ),
		'first'      => __( 'The first one', 'openplug-seo' ),
		'main_help'  => __( 'The one in the path that search engines and visitors see: Home, category, page. If the addresses of your site have the category, this one is used, and the old address leads to the new one.', 'openplug-seo' ),
		'about'      => __( 'This page is about', 'openplug-seo' ),
		'ordinary'   => __( 'Nothing special: a page like the others', 'openplug-seo' ),
		/* translators: %s: names of fields. */
		'missing'    => __( 'Still missing: %s. Until then, search engines are not told.', 'openplug-seo' ),
		'complete'   => __( 'Complete.', 'openplug-seo' ),
		/* translators: %s: names of fields, each with the one that is missing: Price (Currency). */
		'untold'     => __( 'Complete, but this is left out until you write what is in brackets: %s.', 'openplug-seo' ),
		'picture'    => __( 'A featured image, or a social image', 'openplug-seo' ),
		'links'      => __( 'Links to your other pages', 'openplug-seo' ),
		'links_help' => __( 'Finds the pages of yours that this text names and does not link to.', 'openplug-seo' ),
		'look'       => __( 'Look for links', 'openplug-seo' ),
		'looking'    => __( 'Looking…', 'openplug-seo' ),
		/* translators: 1: words of the text, 2: name of a page. */
		'found'      => __( 'You mention "%1$s": link it to "%2$s"?', 'openplug-seo' ),
		'add'        => __( 'Add the link', 'openplug-seo' ),
		'added'      => __( 'Added. Save the page to keep it.', 'openplug-seo' ),
		'not_added'  => __( 'Those words are no longer in the text, or are in a block of another plugin. Add the link by hand.', 'openplug-seo' ),
		'copy'       => __( 'Copy the address', 'openplug-seo' ),
		'copied'     => __( 'Copied', 'openplug-seo' ),
		'nothing'    => __( 'Nothing to suggest: this text names no other page of yours, or links to it already.', 'openplug-seo' ),
		'failed'     => __( 'It did not work. Check the connection and try again.', 'openplug-seo' ),
	);
}

/**
 * Prints one field.
 *
 * @param string       $key     Name.
 * @param string[]     $field   Label and help.
 * @param string       $value   Saved value.
 * @param array[]|null $choices From choices(), for search engines.
 */
function render_row( $key, array $field, $value, $choices = null ) {
	$id   = 'openplug-seo-field-' . str_replace( '_', '-', $key ); // WordPress calls the title of the box openplug-seo-title.
	$name = 'openplug_seo[' . $key . ']';
	echo '<tr><th scope="row">';
	if ( 'noindex' === $key && $choices ) {
		printf( '<label for="%1$s">%2$s</label></th><td><select id="%1$s" name="%3$s">', esc_attr( $id ), esc_html( $field[0] ), esc_attr( $name ) );
		foreach ( $choices as $choice ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $choice['value'] ), selected( $choice['value'], $value, false ), esc_html( $choice['label'] ) );
		}
		echo '</select></td></tr>';
		return;
	}
	if ( 'noindex' === $key ) {
		printf( '%s</th><td><label for="%s"><input type="checkbox" id="%s" name="%s" value="1"%s> %s</label></td></tr>', esc_html( $field[0] ), esc_attr( $id ), esc_attr( $id ), esc_attr( $name ), checked( '1', $value, false ), esc_html( $field[1] ) );
		return;
	}
	printf( '<label for="%s">%s</label></th><td>', esc_attr( $id ), esc_html( $field[0] ) );
	if ( in_array( $key, array( 'description', 'social_description' ), true ) ) {
		printf( '<textarea id="%1$s" name="%2$s" rows="3" class="large-text" aria-describedby="%1$s-help">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
	} else {
		printf( '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="large-text" aria-describedby="%2$s-help">', in_array( $key, array( 'image', 'canonical' ), true ) ? 'url' : 'text', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
	}
	printf( '<p class="description" id="%s-help">%s</p></td></tr>', esc_attr( $id ), wp_kses_post( $field[1] ) );
}

/**
 * Submitted fields, cleaned, or null when the form was not ours.
 *
 * @return array|null
 */
function submitted() {
	if ( ! isset( $_POST['openplug_seo'], $_POST['openplug_seo_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['openplug_seo_nonce'] ), 'openplug_seo_fields' ) ) {
		return null;
	}
	$input = (array) wp_unslash( $_POST['openplug_seo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned by clean_fields().
	// A box that is off sends nothing.
	return clean_fields( $input + array( 'noindex' => '' ) );
}

/**
 * Saves the box.
 *
 * @param int $id Post ID.
 */
function save_post_fields( $id ) {
	$values = wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ? null : submitted();
	// A save can touch other posts too: only the one in the form gets the fields.
	if ( null !== $values && isset( $_POST['post_ID'] ) && absint( $_POST['post_ID'] ) === (int) $id ) { // phpcs:ignore WordPress.Security.NonceVerification -- submitted() checks it.
		store( 'post', $id, $values );
		note_fields( 'post', $id );
	}
}

/**
 * Saves the fields of a term.
 *
 * @param int $id Term ID.
 */
function save_term_fields( $id ) {
	$values = current_user_can( 'edit_term', $id ) ? submitted() : null;
	if ( null !== $values && isset( $_POST['tag_ID'] ) && absint( $_POST['tag_ID'] ) === (int) $id ) { // phpcs:ignore WordPress.Security.NonceVerification -- submitted() checks it.
		store( 'term', $id, $values );
		note_fields( 'term', $id );
	}
}
