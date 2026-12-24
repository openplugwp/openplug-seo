<?php
/**
 * Second tab: titles and descriptions of every page, to change them one after the other.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_seo_texts', __NAMESPACE__ . '\\handle_texts' );

/**
 * Which pages are asked for, from the address or from a form.
 *
 * @return array{type:string,show:string,language:string,s:string}
 */
function wanted() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to list.
	$wanted = array();
	foreach ( array( 'type', 'show', 'language', 's' ) as $name ) {
		$wanted[ $name ] = isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : '';
	}
	// phpcs:enable
	$wanted['type'] = isset( kinds()[ $wanted['type'] ] ) ? $wanted['type'] : '';
	$wanted['show'] = isset( checks()[ $wanted['show'] ] ) ? $wanted['show'] : '';

	$wanted['language'] = isset( languages()[ $wanted['language'] ] ) ? $wanted['language'] : '';
	return $wanted;
}

/**
 * Content types and taxonomies, with their names. A type and a taxonomy may have the same one.
 *
 * @return array
 */
function kinds() {
	$kinds = array();
	foreach ( post_types() as $type ) {
		$kinds[ 'post-' . $type->name ] = $type->labels->name;
	}
	foreach ( taxonomies() as $taxonomy ) {
		$kinds[ 'term-' . $taxonomy->name ] = $taxonomy->labels->name;
	}
	return $kinds;
}

/**
 * The condition in the table for the pages asked for, without the search.
 *
 * @param array $wanted From wanted().
 * @return string
 */
function wanted_where( array $wanted ) {
	global $wpdb;
	$where = '' !== $wanted['show'] ? checks()[ $wanted['show'] ]['where'] : '1=1';
	if ( '' !== $wanted['type'] ) {
		list( $kind, $type ) = explode( '-', $wanted['type'], 2 );
		$where              .= $wpdb->prepare( ' AND kind = %s AND type = %s', $kind, $type );
	}
	if ( ! empty( $wanted['language'] ) ) {
		$where .= $wpdb->prepare( ' AND lang = %s', substr( $wanted['language'], 0, 20 ) );
	}
	return $where;
}

/**
 * Prints the tab.
 */
function render_texts() {
	if ( render_review() ) {
		return;
	}
	require_once __DIR__ . '/table.php';
	$wanted = wanted();
	$checks = checks();
	$labels = array( '' => __( 'All pages', 'openplug-seo' ) ) + array_map(
		function ( $check ) {
			return $check['label'];
		},
		$checks
	);
	$menu   = function ( $name, $label, array $options ) use ( $wanted ) {
		printf( '<label class="screen-reader-text" for="openplug-seo-%1$s">%2$s</label><select id="openplug-seo-%1$s" name="%1$s">', esc_attr( $name ), esc_html( $label ) );
		foreach ( $options as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( (string) $value, $wanted[ $name ], false ), esc_html( $text ) );
		}
		echo '</select> ';
	};
	// What there is to do comes first, with how much of it: one click, and only those.
	$counts = count_checks();
	echo '<ul class="openplug-pills" aria-label="' . esc_attr__( 'What to show', 'openplug-seo' ) . '">';
	foreach ( $labels as $name => $label ) {
		$count = $counts[ '' === $name ? 'all' : $name ];
		if ( $count || $name === $wanted['show'] || '' === $name ) {
			$to = settings()->url( 'pages', array_filter( array( 'show' => $name ) + $wanted ) );
			printf( '<li><a class="openplug-pill" href="%s"%s>%s <span>%s</span></a></li>', esc_url( $to ), $name === $wanted['show'] ? ' aria-current="true"' : '', esc_html( $label ), esc_html( number_format_i18n( $count ) ) );
		}
	}
	echo '</ul>';
	echo '<div class="openplug-filters"><form method="get" class="openplug-search"><input type="hidden" name="page" value="openplug-seo"><input type="hidden" name="tab" value="pages"><input type="hidden" name="show" value="' . esc_attr( $wanted['show'] ) . '">';
	$menu( 'type', __( 'Kind of page', 'openplug-seo' ), array( '' => __( 'Every kind', 'openplug-seo' ) ) + kinds() );
	if ( languages() ) {
		$menu( 'language', __( 'Language', 'openplug-seo' ), array( '' => __( 'Every language', 'openplug-seo' ) ) + languages() );
	}
	printf( '<label class="screen-reader-text" for="openplug-seo-s">%1$s</label><input type="search" id="openplug-seo-s" name="s" value="%2$s" placeholder="%1$s"> ', esc_attr__( 'Search', 'openplug-seo' ), esc_attr( $wanted['s'] ) );
	echo '<button type="submit" class="button hide-if-js">' . esc_html__( 'Show', 'openplug-seo' ) . '</button></form>';
	if ( 'no_words' === $wanted['show'] ) {
		Ai::bar( __( 'Write the search words of this list', 'openplug-seo' ), __( 'The title and the text of each page go to your AI. You read, then save.', 'openplug-seo' ), 'words' );
	} elseif ( ! in_array( $wanted['show'], array( 'same_title', 'long_title', 'hidden', 'same_words' ), true ) ) {
		Ai::bar( __( 'Write the empty descriptions of this list', 'openplug-seo' ), __( 'The title and the text of each page go to your AI. You read, then save.', 'openplug-seo' ), 'description' );
	}
	echo '</div>';
	if ( '' !== $wanted['show'] ) {
		echo '<p class="openplug-seo-lead">' . esc_html( $checks[ $wanted['show'] ]['help'] ) . '</p>';
	}
	if ( 'no_description' === $wanted['show'] && '' === $wanted['type'] ) {
		render_many_tags();
	}

	$table = new Table(
		array(
			'table'    => table(),
			'columns'  => array(
				'name'        => __( 'Page', 'openplug-seo' ),
				'words'       => __( 'Be found for', 'openplug-seo' ),
				'title'       => __( 'Title', 'openplug-seo' ),
				'description' => __( 'Description', 'openplug-seo' ),
			),
			'sortable' => array( 'name', 'words', 'title', 'description' ),
			'search'   => array( 'name', 'words', 'title', 'description' ),
			// Equal texts one next to the other.
			'order'    => isset( $checks[ $wanted['show'] ]['order'] ) ? $checks[ $wanted['show'] ]['order'] : 'changed',
			'where'    => wanted_where( $wanted ),
			'cell'     => __NAMESPACE__ . '\\text_cell',
			'url'      => settings()->url( 'pages' ),
			'empty'    => '' !== implode( '', $wanted ) ? __( 'No page like this.', 'openplug-seo' ) : __( 'Your pages will be here as soon as the first check is finished.', 'openplug-seo' ),
		)
	);
	$table->prepare_items();
	list_grades( grades_of( array_column( (array) $table->items, 'id' ) ) );
	echo '<form method="post" class="openplug-seo-texts" data-openplug-watch="' . esc_attr__( 'You have texts that are not saved.', 'openplug-seo' ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="openplug_seo_texts">';
	wp_nonce_field( 'openplug_seo_texts', 'openplug_seo_texts' ); // The list has one of its own, called _wpnonce.
	foreach ( $wanted as $name => $value ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
	}
	$table->display();
	if ( $table->items ) {
		echo '<div class="openplug-save">';
		submit_button( '', 'primary', 'submit', false );
		echo '<span>' . esc_html__( 'Empty: the text in gray.', 'openplug-seo' ) . '</span></div>';
	}
	echo '</form>';
	render_csv( $wanted );
}

/**
 * When most of what is missing are pages of tags, writing them one by one is seldom the answer.
 */
function render_many_tags() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$many = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'term' AND type IN ( 'post_tag', 'product_tag' ) AND aside = 0 AND description = ''", table() ) ); // phpcs:ignore WordPress.DB
	if ( $many > 5 ) {
		/* translators: %s: number of pages. */
		echo '<p>' . esc_html( sprintf( __( '%s of these are pages of tags. If they only repeat your posts, you can hide them all from search engines instead of writing them.', 'openplug-seo' ), number_format_i18n( $many ) ) ) . ' <a href="' . esc_url( settings()->url( 'settings' ) . '#openplug-group-hide' ) . '">' . esc_html__( 'Choose what to hide', 'openplug-seo' ) . '</a></p>';
	}
}

/**
 * The scores of the rows being shown.
 *
 * @param array|null $grades Score by ID of the row, to remember them.
 * @return array
 */
function list_grades( $grades = null ) {
	static $kept = array();
	$kept = null === $grades ? $kept : $grades;
	return $kept;
}

/**
 * What Google says of a page, on one line.
 *
 * @param string $url Address.
 * @return string HTML, or empty.
 */
function google_line( $url ) {
	$found = google_of( array( $url ) );
	return $found ? '<span class="openplug-seo-about-page">Google: ' . esc_html( google_words( reset( $found ) ) ) . '</span>' : '';
}

/**
 * Prints one cell.
 *
 * @param object $row    Row of the table.
 * @param string $column Column name.
 * @return string|array
 */
function text_cell( $row, $column ) {
	static $seen = array();
	$key = $row->kind . '-' . (int) $row->object;
	if ( ! isset( $seen[ $key ] ) ) {
		$object       = 'post' === $row->kind ? get_post( $row->object ) : get_term( (int) $row->object );
		$seen[ $key ] = array( $object, $object instanceof \WP_Post || $object instanceof \WP_Term ? texts( $row->kind, $object ) : null );
	}
	list( $object, $texts ) = $seen[ $key ];
	if ( null === $texts ) {
		return esc_html( $row->$column );
	}
	$name = '' !== $row->name ? $row->name : __( '(no title)', 'openplug-seo' );
	if ( 'name' === $column ) {
		$kinds = kinds();
		$type  = $row->kind . '-' . $row->type;
		$edit  = 'post' === $row->kind ? get_edit_post_link( $object, 'raw' ) : get_edit_term_link( $object );
		$view  = 'post' === $row->kind ? get_permalink( $object ) : get_term_link( $object );
		$links = array();
		if ( $edit ) {
			/* translators: %s: name of the page. */
			$links['edit'] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( $edit ), esc_attr( sprintf( __( 'Edit %s', 'openplug-seo' ), $name ) ), esc_html__( 'Edit', 'openplug-seo' ) );
		}
		if ( is_string( $view ) ) {
			/* translators: %s: name of the page. */
			$links['view'] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( $view ), esc_attr( sprintf( __( 'View %s', 'openplug-seo' ), $name ) ), esc_html__( 'View', 'openplug-seo' ) );
		}
		if ( 'post' === $row->kind && 'lonely' === wanted()['show'] ) {
			/* translators: %s: name of the page. */
			$links['link'] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( settings()->url( 'overview', array( 'links' => (int) $row->object ) ) ), esc_attr( sprintf( __( 'Where to link %s', 'openplug-seo' ), $name ) ), esc_html__( 'Where to link it', 'openplug-seo' ) );
		}
		$about = array( isset( $kinds[ $type ] ) ? $kinds[ $type ] : $row->type );
		if ( '' !== $row->lang ) {
			$tongues = languages();
			$about[] = isset( $tongues[ $row->lang ] ) ? $tongues[ $row->lang ] : $row->lang;
		}
		$grades = list_grades();
		return array( '<strong>' . esc_html( $name ) . '</strong> ' . grade_mark( isset( $grades[ (int) $row->id ] ) ? $grades[ (int) $row->id ] : null ) . ( $row->hidden ? ' <span class="openplug-tag">' . esc_html__( 'Hidden', 'openplug-seo' ) . '</span>' : '' ) . '<span class="openplug-seo-about-page">' . esc_html( implode( ' · ', $about ) ) . '</span>' . google_line( is_string( $view ) ? $view : '' ), $links );
	}
	if ( 'words' === $column && 'post' !== $row->kind ) {
		return '';
	}
	$own    = clean_text( 'words' === $column ? get_post_meta( $object->ID, META . 'words', true ) : $texts['own'][ $column ] ); // As it comes back from the form.
	$labels = array(
		/* translators: %s: name of the page. */
		'words'       => __( 'Words to find %s with', 'openplug-seo' ),
		/* translators: %s: name of the page. */
		'title'       => __( 'Title of %s', 'openplug-seo' ),
		/* translators: %s: name of the page. */
		'description' => __( 'Description of %s', 'openplug-seo' ),
	);
	$label = sprintf( $labels[ $column ], $name );
	// What was here when the page was opened, to notice if somebody else has changed it since.
	$was = '<input type="hidden" name="was[' . esc_attr( $key ) . '][' . esc_attr( $column ) . ']" value="' . esc_attr( md5( $own ) ) . '">';
	ob_start();
	Ai::button(
		IDEA,
		'openplug-seo-' . $key . '-' . $column,
		array(
			'page' => $key,
			'what' => $column,
			'kind' => $column,
		)
	);
	$idea = (string) ob_get_clean();
	return $was . sprintf(
		'<textarea id="openplug-seo-%1$s-%2$s" name="text[%1$s][%2$s]" rows="%3$d" aria-label="%4$s" placeholder="%5$s"%8$s data-values="%6$s">%7$s</textarea>',
		esc_attr( $key ),
		esc_attr( $column ),
		'description' === $column ? 2 : 1,
		esc_attr( $label ),
		'words' === $column ? '' : esc_attr( $texts['automatic'][ $column ] ),
		esc_attr( false !== strpos( $own, '{' ) ? wp_json_encode( values_of( $row->kind, $object ), JSON_HEX_QUOT | JSON_HEX_AMP ) : '' ),
		esc_textarea( $own ),
		'words' === $column ? '' : ' data-size="' . esc_attr( $column ) . '"'
	) . $idea;
}

/**
 * Post or term of a key such as post-12, if it is one of those we work on.
 *
 * @param string $key Key.
 * @return array{0:string,1:\WP_Post|\WP_Term}|null
 */
function find_page( $key ) {
	if ( ! is_string( $key ) || ! preg_match( '/^(post|term)-(\d{1,19})$/', $key, $found ) ) {
		return null;
	}
	$object = 'post' === $found[1] ? get_post( (int) $found[2] ) : get_term( (int) $found[2] );
	if ( $object instanceof \WP_Post && isset( post_types()[ $object->post_type ] ) && current_user_can( 'edit_post', $object->ID ) ) {
		return array( 'post', $object );
	}
	if ( $object instanceof \WP_Term && isset( taxonomies()[ $object->taxonomy ] ) && current_user_can( 'edit_term', $object->term_id ) ) {
		return array( 'term', $object );
	}
	return null;
}

/**
 * Saves the texts that were changed.
 */
function handle_texts() {
	check_admin_referer( 'openplug_seo_texts', 'openplug_seo_texts' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-seo' ), '', array( 'response' => 403 ) );
	}
	$texts = isset( $_POST['text'] ) && is_array( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned by clean_fields().
	$was   = isset( $_POST['was'] ) && is_array( $_POST['was'] ) ? wp_unslash( $_POST['was'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	$done  = 0;
	$late  = 0;
	foreach ( $texts as $key => $fields ) {
		$page = is_array( $fields ) ? find_page( $key ) : null;
		if ( ! $page ) {
			continue;
		}
		$id      = 'post' === $page[0] ? $page[1]->ID : $page[1]->term_id;
		$changed = array();
		foreach ( array_intersect_key( clean_fields( $fields ), array_flip( array( 'words', 'title', 'description' ) ) ) as $name => $value ) {
			$now = clean_text( get_metadata( $page[0], $id, META . $name, true ) );
			if ( $value === $now ) {
				continue;
			}
			$seen = isset( $was[ $key ][ $name ] ) && is_string( $was[ $key ][ $name ] ) ? $was[ $key ][ $name ] : '';
			if ( md5( $value ) === $seen ) {
				continue; // Not touched here: the new text is the one of somebody else.
			}
			if ( md5( $now ) !== $seen ) {
				++$late;
				continue;
			}
			$changed[ $name ] = $value;
		}
		if ( $changed ) {
			store( $page[0], $id, $changed );
			$done += count( $changed );
		}
	}
	$back = array_filter( wanted(), 'strlen' );
	$page = isset( $_POST['paged'] ) ? absint( $_POST['paged'] ) : 0;
	if ( $page > 1 ) {
		$back['paged'] = $page;
	}
	/* translators: %s: number of texts. */
	$message = $done ? sprintf( _n( '%s text saved.', '%s texts saved.', $done, 'openplug-seo' ), number_format_i18n( $done ) ) : ( $late ? '' : __( 'Nothing was changed.', 'openplug-seo' ) );
	if ( $late ) {
		/* translators: %s: number of texts. */
		$message .= ' ' . sprintf( _n( '%s text was not saved, because somebody else has changed it in the meantime. The new one is below.', '%s texts were not saved, because somebody else has changed them in the meantime. The new ones are below.', $late, 'openplug-seo' ), number_format_i18n( $late ) );
	}
	settings()->finish( 'pages', trim( $message ), $late ? 'warning' : ( $done ? 'success' : 'info' ), array_map( 'rawurlencode', $back ) );
}
