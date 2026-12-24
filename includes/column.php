<?php
/**
 * A column in the lists of posts, pages and other content: how each one stands in search results. A click
 * opens title and description, with the preview of Google, and saves them there.
 *
 * What it shows comes from the list of the check: one query for the whole screen, however big the site is.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', __NAMESPACE__ . '\\add_column', 20 );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_column' );
add_action( 'wp_ajax_openplug_seo_read', __NAMESPACE__ . '\\ajax_read' );
add_action( 'wp_ajax_openplug_seo_write', __NAMESPACE__ . '\\ajax_write' );

/**
 * Adds the column to every kind of content with public pages. Not while another SEO plugin does the job:
 * it has a column of its own, and what we say would not be true.
 */
function add_column() {
	if ( other_plugin() ) {
		return;
	}
	foreach ( array_keys( post_types() ) as $type ) {
		add_filter( "manage_{$type}_posts_columns", __NAMESPACE__ . '\\columns' );
		add_action( "manage_{$type}_posts_custom_column", __NAMESPACE__ . '\\print_column', 10, 2 );
	}
}

/**
 * Puts the column before the date.
 *
 * @param array $columns Columns.
 * @return array
 */
function columns( $columns ) {
	$ours  = array( 'openplug_seo' => __( 'Search results', 'openplug-seo' ) );
	$place = array_search( 'date', array_keys( $columns ), true );
	return false === $place ? $columns + $ours : array_slice( $columns, 0, $place, true ) + $ours + array_slice( $columns, $place, null, true );
}

/**
 * Prints the column for a post.
 *
 * @param string $column Column name.
 * @param int    $id     Post ID.
 */
function print_column( $column, $id ) {
	if ( 'openplug_seo' === $column ) {
		echo column_cell( (int) $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	}
}

/**
 * What the check says about some posts, with the ones that share title or description.
 *
 * @param int[] $ids Post IDs.
 * @return array Row by ID, with same_title and same_description.
 */
function rows_of( array $ids ) {
	global $wpdb;
	update_touched(); // What was just saved, as with the quick edit of WordPress.
	$ids = array_filter( array_map( 'intval', $ids ) );
	if ( ! $ids ) {
		return array();
	}
	$in   = implode( ',', $ids );
	$loud = $wpdb->suppress_errors();
	$rows = array();
	// phpcs:disable WordPress.DB -- Only numbers.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, object, lang, title_hash, description_hash, description, hidden, aside, long_title, long_description FROM %i WHERE kind = 'post' AND object IN ($in)", table() ), ARRAY_A ) as $row ) {
		$rows[ (int) $row['object'] ] = $row + array(
			'same_title'       => false,
			'same_description' => false,
		);
	}
	$grades = grades_of( array_column( $rows, 'id' ) );
	foreach ( $rows as $id => $row ) {
		$rows[ $id ]['grade'] = isset( $grades[ (int) $row['id'] ] ) ? $grades[ (int) $row['id'] ] : null;
	}
	foreach ( array( 'title', 'description' ) as $what ) {
		$hashes = array_values( array_unique( array_filter( array_column( $rows, $what . '_hash' ) ) ) );
		if ( ! $hashes ) {
			continue;
		}
		$places = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$twice  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT lang, {$what}_hash AS hash FROM %i WHERE aside = 0 AND {$what}_hash IN ($places) GROUP BY lang, {$what}_hash HAVING COUNT(*) > 1", array_merge( array( table() ), $hashes ) ) ) as $same ) {
			$twice[ $same->lang . ' ' . $same->hash ] = true;
		}
		foreach ( $rows as $id => $row ) {
			$rows[ $id ][ 'same_' . $what ] = ! $row['aside'] && isset( $twice[ $row['lang'] . ' ' . $row[ $what . '_hash' ] ] );
		}
	}
	// phpcs:enable
	$wpdb->suppress_errors( $loud );
	return $rows;
}

/**
 * How a post stands, in two words.
 *
 * @param \WP_Post   $post Post.
 * @param array|null $row  From rows_of().
 * @return array{0:string,1:string} good, warning or off, and the words.
 */
function column_state( $post, $row ) {
	if ( 'publish' !== $post->post_status ) {
		return array( 'off', __( 'Not published', 'openplug-seo' ) );
	}
	if ( ! $row ) {
		return array( 'off', __( 'Not checked yet', 'openplug-seo' ) );
	}
	if ( $row['hidden'] ) {
		return array( 'off', __( 'Hidden', 'openplug-seo' ) );
	}
	if ( $row['aside'] ) {
		return array( 'off', __( 'Points to another address', 'openplug-seo' ) );
	}
	if ( '' === $row['description'] ) {
		return array( 'warning', __( 'No description', 'openplug-seo' ) );
	}
	if ( $row['same_title'] ) {
		return array( 'warning', __( 'Same title as another', 'openplug-seo' ) );
	}
	if ( $row['same_description'] ) {
		return array( 'warning', __( 'Same description as another', 'openplug-seo' ) );
	}
	if ( $row['long_title'] ) {
		return array( 'warning', __( 'Title cut', 'openplug-seo' ) );
	}
	if ( $row['long_description'] ) {
		return array( 'warning', __( 'Description cut', 'openplug-seo' ) );
	}
	if ( isset( $row['grade'] ) && $row['grade'] < GOOD_SCORE ) {
		return array( 'warning', score_words()[ grade_state( $row['grade'] ) ] );
	}
	return array( 'good', __( 'Good', 'openplug-seo' ) );
}

/**
 * The cell of a post.
 *
 * @param int  $id    Post ID.
 * @param bool $fresh Whether to read it again.
 * @return string HTML.
 */
function column_cell( $id, $fresh = false ) {
	static $rows = null;
	global $wp_query;
	if ( null === $rows || $fresh || ! array_key_exists( $id, $rows ) ) {
		// All those on the screen at once.
		$ids  = ! $fresh && null === $rows && ! empty( $wp_query->posts ) ? array_map( 'intval', wp_list_pluck( array_filter( $wp_query->posts, 'is_object' ), 'ID' ) ) : array();
		if ( count( $ids ) > 200 ) {
			// For pages WordPress asks for the whole tree, and shows a part: only what it has loaded.
			$ids = wp_using_ext_object_cache() ? array() : array_keys( array_filter( wp_cache_get_multiple( $ids, 'posts' ) ) );
		}
		$ids  = array_unique( array_merge( $ids, array( $id ) ) );
		$rows = rows_of( $ids ) + array_fill_keys( $ids, null ) + (array) $rows;
	}
	$post = get_post( $id );
	if ( ! $post ) {
		return '';
	}
	list( $state, $words ) = column_state( $post, $rows[ $id ] );
	$grade                 = 'publish' === $post->post_status && $rows[ $id ] ? $rows[ $id ]['grade'] : null;
	$mark                  = null !== $grade ? grade_mark( $grade ) . ' ' : '<span class="openplug-seo-mark is-' . esc_attr( $state ) . '" aria-hidden="true"></span>';
	if ( ! current_user_can( 'edit_post', $id ) || 'trash' === $post->post_status ) {
		return $mark . esc_html( $words );
	}
	$name = '' !== $post->post_title ? plain( $post->post_title ) : __( '(no title)', 'openplug-seo' );
	return sprintf(
		'<a href="%1$s" role="button" class="openplug-seo-open" data-post="%2$d" data-name="%3$s">%4$s%5$s<span class="screen-reader-text"> &middot; %6$s</span></a>',
		esc_url( (string) get_edit_post_link( $id, 'raw' ) ), // Without the script, the editor.
		$id,
		esc_attr( $name ),
		$mark,
		esc_html( $words ),
		/* translators: %s: name of a page. */
		esc_html( sprintf( __( 'edit title and description of %s', 'openplug-seo' ), $name ) )
	);
}

/**
 * Loads script and style in the lists that have the column.
 *
 * @param string $hook Current admin page.
 */
function enqueue_column( $hook ) {
	$screen = get_current_screen();
	if ( 'edit.php' !== $hook || other_plugin() || ! isset( post_types()[ $screen->post_type ] ) ) {
		return;
	}
	wp_enqueue_style( 'openplug-seo-editor', plugins_url( 'editor.css', __FILE__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-seo-preview', plugins_url( 'preview.js', __FILE__ ), array(), VERSION, true );
	wp_add_inline_script( 'openplug-seo-preview', 'window.openplugSeo = ' . wp_json_encode( preview_words(), JSON_HEX_TAG ) . ';', 'before' );
	wp_enqueue_script( 'openplug-seo-column', plugins_url( 'column.js', __FILE__ ), array( 'openplug-seo-preview' ), VERSION, true );
	add_action( 'admin_footer', __NAMESPACE__ . '\\render_window' );
}

/**
 * Prints the window with the fields, closed.
 */
function render_window() {
	echo '<dialog class="openplug-seo-window" id="openplug-seo-window" aria-labelledby="openplug-seo-window-title" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'openplug_seo_window' ) ) . '" data-failed="' . esc_attr__( 'It was not saved. Check the connection and try again.', 'openplug-seo' ) . '" data-away="' . esc_attr__( 'It was not saved: you have been away for a while, and WordPress wants to know that it is still you. Copy your text, then load the page again.', 'openplug-seo' ) . '" data-expired="' . esc_attr__( 'You have been away for a while, and WordPress wants to know that it is still you. Load the page again now?', 'openplug-seo' ) . '" data-unread="' . esc_attr__( 'It could not be opened. Load the page again and retry.', 'openplug-seo' ) . '" data-unsaved="' . esc_attr__( 'Close without saving what you wrote?', 'openplug-seo' ) . '">';
	echo '<form method="dialog"><h2 id="openplug-seo-window-title"></h2>';
	render_preview( 'search' );
	printf( '<p><label for="openplug-seo-window-w">%1$s</label><input type="text" id="openplug-seo-window-w" name="words" class="large-text" aria-describedby="openplug-seo-window-wh"><span class="description" id="openplug-seo-window-wh">%2$s</span></p>', esc_html__( 'Be found for', 'openplug-seo' ), esc_html__( 'What somebody would type in Google to find this page.', 'openplug-seo' ) );
	printf( '<p><label for="openplug-seo-window-t">%s</label><input type="text" id="openplug-seo-window-t" name="title" class="large-text" aria-describedby="openplug-seo-window-ts"><span class="description" id="openplug-seo-window-ts"></span></p>', esc_html__( 'Title', 'openplug-seo' ) );
	printf( '<p><label for="openplug-seo-window-d">%s</label><textarea id="openplug-seo-window-d" name="description" rows="3" class="large-text" aria-describedby="openplug-seo-window-ds"></textarea><span class="description" id="openplug-seo-window-ds"></span></p>', esc_html__( 'Description', 'openplug-seo' ) );
	echo '<p class="description">' . esc_html__( 'Empty: the text in gray.', 'openplug-seo' ) . '</p>';
	echo '<p><label><input type="checkbox" name="noindex" value="1"> ' . esc_html__( 'Ask search engines not to show this page', 'openplug-seo' ) . '</label></p>';
	echo '<p hidden><label for="openplug-seo-window-n">' . esc_html__( 'Search engines', 'openplug-seo' ) . '</label><select id="openplug-seo-window-n" name="choice"></select></p>';
	echo '<div class="openplug-seo-graded" aria-live="polite"></div>';
	echo '<p class="openplug-seo-note" hidden></p><div role="alert"><p class="openplug-seo-wrong"></p><p class="openplug-seo-away" hidden><button type="button" class="button">' . esc_html__( 'Load the page again', 'openplug-seo' ) . '</button></p></div>';
	echo '<p class="openplug-seo-buttons"><button type="submit" value="save" class="button button-primary">' . esc_html__( 'Save', 'openplug-seo' ) . '</button> <button type="button" class="button" data-close>' . esc_html__( 'Cancel', 'openplug-seo' ) . '</button> <a href="#" data-editor>' . esc_html__( 'Social texts and the rest, in the editor', 'openplug-seo' ) . '</a></p></form></dialog>';
	echo '<div class="screen-reader-text" role="status" id="openplug-seo-said" data-saved="' . esc_attr__( 'Saved.', 'openplug-seo' ) . '"></div>';
}

/**
 * Post of an Ajax request, if who asks can edit it. Otherwise it ends there.
 *
 * @return \WP_Post
 */
function asked_post() {
	check_ajax_referer( 'openplug_seo_window' );
	$page = isset( $_POST['post'] ) ? find_page( 'post-' . absint( $_POST['post'] ) ) : null; // It checks edit_post.
	if ( ! $page ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'openplug-seo' ) ), 403 );
	}
	return $page[1];
}

/**
 * Gives the window what it needs to show a post.
 */
function ajax_read() {
	$post   = asked_post();
	$fields = array();
	$was    = array();
	foreach ( array( 'words', 'title', 'description', 'noindex' ) as $key ) {
		$fields[ $key ] = clean_text( get_post_meta( $post->ID, META . $key, true ) );
		$was[ $key ]    = md5( $fields[ $key ] );
	}
	$note = '';
	if ( in_array( $post->ID, service_pages(), true ) ) {
		$note = __( 'A page only for who is buying: the shop keeps it out of search engines.', 'openplug-seo' );
	} elseif ( type_hidden( $post ) ) {
		$note = __( 'All the content of this kind is hidden from search engines, in the settings of OPSeo. Here you can choose otherwise for this one.', 'openplug-seo' );
	} elseif ( '' !== (string) get_post_meta( $post->ID, META . 'canonical', true ) ) {
		$note = __( 'This page tells search engines to look at another address. You can change it in the editor.', 'openplug-seo' );
	}
	$preview = post_preview( $post );
	// With the excerpt, when there is one: here nobody is writing it.
	$preview['text'] = '' !== $post->post_password ? '' : shorten( post_text( $post, true ) );
	wp_send_json_success(
		array(
			'fields'  => $fields,
			'was'     => $was,
			'preview' => $preview,
			'note'    => $note,
			'grade'   => grade_data( $post ),
		)
	);
}

/**
 * Saves what was changed in the window, and only that.
 */
function ajax_write() {
	$post = asked_post();
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by asked_post(); cleaned by clean_fields(); "was" is only compared.
	$input = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array();
	$was   = isset( $_POST['was'] ) && is_array( $_POST['was'] ) ? wp_unslash( $_POST['was'] ) : array();
	// phpcs:enable
	$changed = array();
	foreach ( array_intersect_key( clean_fields( $input ), array_flip( array( 'words', 'title', 'description', 'noindex' ) ) ) as $key => $value ) {
		$now = clean_text( get_post_meta( $post->ID, META . $key, true ) );
		if ( $value === $now ) {
			continue;
		}
		if ( ! isset( $was[ $key ] ) || md5( $now ) !== $was[ $key ] ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was saved: somebody else has changed these texts in the meantime. Close and open again to see the new ones.', 'openplug-seo' ) ), 409 );
		}
		$changed[ $key ] = $value;
	}
	store( 'post', $post->ID, $changed );
	note_fields( 'post', $post->ID );
	wp_send_json_success( array( 'cell' => column_cell( $post->ID, true ) ) );
}
