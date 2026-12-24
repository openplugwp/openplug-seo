<?php
/**
 * Third tab: the pictures without a text, one after the other. A picture, a field, Tab, the next one.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const PICTURES_SHOWN = 20;

add_action( 'admin_post_openplug_seo_pictures', __NAMESPACE__ . '\\handle_pictures' );

/**
 * The lists of the tab, with what each one holds.
 *
 * @return array[] By name in the address: state of the pictures and title.
 */
function picture_views() {
	return array(
		''           => array( TO_WRITE, __( 'Without a text', 'openplug-seo' ) ),
		'hand'       => array( BY_HAND, __( 'To change by hand', 'openplug-seo' ) ),
		'decoration' => array( DECORATION, __( 'Only decoration', 'openplug-seo' ) ),
	);
}

/**
 * Which list and which piece of it is asked for, from the address or from the form.
 *
 * @return array{0:string,1:int}
 */
function wanted_pictures() {
	// phpcs:disable WordPress.Security.NonceVerification -- Only chooses what to list.
	$view = isset( $_REQUEST['view'] ) ? sanitize_key( $_REQUEST['view'] ) : '';
	$page = isset( $_REQUEST['paged'] ) ? absint( $_REQUEST['paged'] ) : 1;
	// phpcs:enable
	return array( isset( picture_views()[ $view ] ) ? $view : '', max( 1, $page ) );
}

/**
 * Some pictures of a list, each with one of the pages it is on.
 *
 * @param int $state State.
 * @param int $page  Which piece.
 * @return object[] picture, attachment, src, object, total.
 */
function some_pictures( $state, $page ) {
	global $wpdb;
	// phpcs:disable WordPress.DB
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT picture, COUNT(*) AS total, MIN(object) AS object FROM %i WHERE state = %d GROUP BY picture ORDER BY picture DESC LIMIT %d OFFSET %d', pictures_table(), $state, PICTURES_SHOWN, ( $page - 1 ) * PICTURES_SHOWN ) );
	foreach ( $rows as $row ) {
		$one             = $wpdb->get_row( $wpdb->prepare( 'SELECT attachment, src FROM %i WHERE state = %d AND picture = %s AND object = %d LIMIT 1', pictures_table(), $state, $row->picture, $row->object ) );
		$row->attachment = $one ? (int) $one->attachment : 0;
		$row->src        = $one ? $one->src : '';
	}
	// phpcs:enable
	_prime_post_caches( array_filter( array_merge( array_map( 'intval', array_column( $rows, 'object' ) ), array_column( $rows, 'attachment' ) ) ), false );
	return $rows;
}

/**
 * A text to start from, taken from what is already known about a picture. Never saved without a click.
 *
 * @param int    $attachment ID in the Media Library, or 0.
 * @param string $src        Its address.
 * @return string Empty when there is nothing sensible.
 */
function suggestion( $attachment, $src ) {
	$file = $attachment ? get_post( $attachment ) : null;
	if ( $file ) {
		foreach ( array( get_post_meta( $attachment, '_wp_attachment_image_alt', true ), $file->post_excerpt ) as $text ) {
			$text = clean_text( $text );
			if ( '' !== $text ) {
				return $text;
			}
		}
	}
	$name = $file ? $file->post_title : pathinfo( rawurldecode( (string) wp_parse_url( $src, PHP_URL_PATH ) ), PATHINFO_FILENAME );
	$name = clean_text( preg_replace( array( '/\.(?:jpe?g|png|gif|webp|avif|svg)$/i', '/-\d+x\d+$/', '/-(?:scaled|rotated)$/', '/[-_+]+/' ), array( '', '', '', ' ' ), $name ) );
	// Names given by cameras, phones and programs say nothing: neither do those made of numbers.
	if ( preg_match( '/^(?:img|image|dsc|dscn|pxl|photo|picture|screenshot|untitled|whatsapp|unnamed|scan|download|shutterstock|adobestock|istock)\b/i', $name ) || preg_match_all( '/\d/', $name ) > 4 || ! preg_match( '/\p{L}{3,}\s+\p{L}{2,}/u', $name ) ) {
		return '';
	}
	return mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 );
}

/**
 * Prints the tab.
 */
function render_gallery() {
	$counts              = count_checks(); // First: it makes the tables again, if they were lost.
	$check               = check_state();
	$running             = $check && 'done' !== $check['step'];
	$totals              = count_pictures();
	list( $view, $page ) = wanted_pictures();
	$views               = picture_views();
	$total               = $totals[ $views[ $view ][0] ];
	$pages               = max( 1, (int) ceil( $total / PICTURES_SHOWN ) );
	$page                = min( $page, $pages );
	$address             = function ( $view, $page = 1 ) {
		return settings()->url( 'pictures', array_filter( array( 'view' => $view, 'paged' => $page > 1 ? $page : '' ) ) );
	};

	if ( waiting_job() ) {
		go_on_later();
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The texts you wrote are being put on the pages. It goes on by itself: you can go on too.', 'openplug-seo' ) . '</p></div>';
	}
	if ( $running ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Your pages are still being looked at: more pictures may come.', 'openplug-seo' ) . '</p></div>';
	}
	if ( $totals[ BY_HAND ] || $totals[ DECORATION ] ) {
		$links = array();
		foreach ( $views as $name => $item ) {
			if ( '' === $name || $totals[ $item[0] ] ) {
				$links[] = sprintf( '<li><a href="%s"%s>%s <span>%s</span></a></li>', esc_url( $address( $name ) ), $name === $view ? ' aria-current="page"' : '', esc_html( $item[1] ), esc_html( number_format_i18n( $totals[ $item[0] ] ) ) );
			}
		}
		echo '<ul class="openplug-pills">' . implode( ' ', $links ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	}
	if ( ! $total ) {
		if ( '' !== $view ) {
			settings()->nothing( __( 'Nothing here', 'openplug-seo' ), __( 'No picture is in this list.', 'openplug-seo' ), $address( '' ), __( 'See the pictures without a text', 'openplug-seo' ) );
		} elseif ( ! $running ) {
			settings()->nothing( $counts['all'] ? __( 'Every picture found in your pages has its text', 'openplug-seo' ) : __( 'No picture yet', 'openplug-seo' ), __( 'When you publish one without, it will be here.', 'openplug-seo' ) );
			render_unread();
		}
		return;
	}

	$lead = array(
		''           => __( 'Say in a few words what you see, as to somebody on the phone. Who can\'t see the picture hears it, and Google finds it. Then Tab, and the next one.', 'openplug-seo' ),
		'hand'       => __( 'These are in a block or a shortcode of another plugin, which keeps the text in its own way: OPSeo does not touch them. Open the page and write the text in the settings of the picture.', 'openplug-seo' ),
		'decoration' => __( 'Who can\'t see the page is not told about these. Take the mark away to write a text.', 'openplug-seo' ),
	);
	echo '<form method="post" class="openplug-seo-pictures" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-unsaved="' . esc_attr__( 'You have texts that are not saved.', 'openplug-seo' ) . '"><input type="hidden" name="action" value="openplug_seo_pictures"><input type="hidden" name="view" value="' . esc_attr( $view ) . '"><input type="hidden" name="paged" value="' . (int) $page . '">';
	wp_nonce_field( 'openplug_seo_pictures' );
	echo '<section class="card openplug-panel"><div class="openplug-head openplug-seo-pictures-head"><div><h2>' . esc_html( $views[ $view ][1] ) . '</h2><p>' . esc_html( $lead[ $view ] ) . '</p></div>';
	if ( '' === $view ) {
		Ai::bar( __( 'Write the texts of these pictures', 'openplug-seo' ), __( 'Your AI looks at each picture, and receives the name of its page. You read, then save.', 'openplug-seo' ) );
	}
	echo '</div><ul>';
	foreach ( some_pictures( $views[ $view ][0], $page ) as $number => $row ) {
		render_picture( $row, $view, $number );
	}
	echo '</ul></section>';
	if ( 'hand' !== $view ) {
		echo '<div class="openplug-save"><button type="submit" class="button button-primary">' . esc_html( '' === $view && $pages > 1 ? __( 'Save and see the next ones', 'openplug-seo' ) : __( 'Save Changes', 'openplug-seo' ) ) . '</button><span class="openplug-unsaved" role="status"></span></div>';
	}
	echo '</form>';
	if ( $pages > 1 ) {
		echo '<nav class="openplug-buttons openplug-seo-turn" aria-label="' . esc_attr__( 'Pages of the list', 'openplug-seo' ) . '">';
		echo $page > 1 ? '<a class="button" href="' . esc_url( $address( $view, $page - 1 ) ) . '">' . esc_html__( 'Back', 'openplug-seo' ) . '</a> ' : '';
		/* translators: 1: page of the list, 2: all of them. */
		echo '<span>' . esc_html( sprintf( __( '%1$s of %2$s', 'openplug-seo' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) ) . '</span>';
		echo $page < $pages ? ' <a class="button" href="' . esc_url( $address( $view, $page + 1 ) ) . '">' . esc_html__( 'Leave these for later', 'openplug-seo' ) . '</a>' : '';
		echo '</nav>';
	}
	render_unread();
	if ( 'hand' !== $view ) {
		wp_enqueue_script( 'openplug-seo-gallery', plugins_url( 'gallery.js', __FILE__ ), array(), VERSION, true );
	}
}

/**
 * Says which pictures are not looked at.
 */
function render_unread() {
	echo '<p class="description">' . esc_html__( 'Pictures of the theme, of synced patterns, of a page builder and of the gallery of a product are not in this list: OPSeo reads the text of the pages and the featured images.', 'openplug-seo' ) . '</p>';
}

/**
 * Prints one picture.
 *
 * @param object $row    From some_pictures().
 * @param string $view   List being shown.
 * @param int    $number Its place, from 0.
 */
function render_picture( $row, $view, $number ) {
	$post  = get_post( $row->object );
	$small = $row->attachment ? wp_get_attachment_image_src( $row->attachment, 'medium' ) : false;
	$small = $small ? $small[0] : absolute( $row->src );
	$name  = $post && '' !== $post->post_title ? plain( $post->post_title ) : __( '(no title)', 'openplug-seo' );
	$id    = 'openplug-seo-picture-' . $number;
	$file  = wp_basename( (string) strtok( $row->attachment ? (string) get_post_meta( $row->attachment, '_wp_attached_file', true ) : $row->src, '?' ) );
	/* translators: 1: name of a page, 2: number of other pages. */
	$where = $row->total > 1 ? sprintf( _n( 'On %1$s and %2$s other page', 'On %1$s and %2$s other pages', $row->total - 1, 'openplug-seo' ), $name, number_format_i18n( $row->total - 1 ) ) : /* translators: %s: name of a page. */ sprintf( __( 'On %s', 'openplug-seo' ), $name );
	printf( '<li class="openplug-seo-picture"><img src="%1$s" alt="" loading="lazy"><p class="openplug-seo-where" id="%2$s-where"><strong>%3$s</strong><span>%4$s</span></p>', esc_url( $small ), esc_attr( $id ), esc_html( $file ), esc_html( $where ) );
	if ( 'hand' === $view ) {
		$edit = get_edit_post_link( $row->object, 'raw' );
		if ( $edit ) {
			/* translators: %s: name of a page. */
			printf( '<a class="button" href="%s">%s</a>', esc_url( $edit ), esc_html( sprintf( __( 'Edit %s', 'openplug-seo' ), $name ) ) );
		}
		echo '</li>';
		return;
	}
	if ( '' === $view ) {
		$idea = suggestion( $row->attachment, $row->src );
		printf( '<div class="openplug-seo-says"><label class="screen-reader-text" for="%1$s">%2$s</label><input type="text" id="%1$s" name="text[%3$s]" value="" placeholder="%2$s" aria-describedby="%1$s-where" autocomplete="off"><p class="openplug-seo-idea">', esc_attr( $id ), esc_attr__( 'What it shows', 'openplug-seo' ), esc_attr( $row->picture ) );
		if ( $row->attachment ) {
			Ai::button( PICTURE_IDEA, $id, array( 'picture' => $row->picture ) );
		}
		if ( '' !== $idea ) {
			/* translators: %s: a text for a picture. */
			printf( '<button type="button" class="button-link hide-if-no-js" data-idea="%s">%s</button>', esc_attr( $idea ), esc_html( sprintf( __( 'Use “%s”', 'openplug-seo' ), $idea ) ) );
		}
		echo '</p></div>';
	}
	printf( '<input type="hidden" name="seen[]" value="%1$s"><label class="openplug-seo-only"><input type="checkbox" name="decoration[%1$s]" value="1"%2$s aria-describedby="%3$s-where"> %4$s</label></li>', esc_attr( $row->picture ), checked( 'decoration', $view, false ), esc_attr( $id ), esc_html__( 'Only decoration', 'openplug-seo' ) );
}

/**
 * Saves the texts.
 */
function handle_pictures() {
	settings()->verify( 'openplug_seo_pictures' );
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); each text goes through clean_text(), each name through a pattern.
	$written = isset( $_POST['text'] ) && is_array( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : array();
	$marked  = isset( $_POST['decoration'] ) && is_array( $_POST['decoration'] ) ? $_POST['decoration'] : array();
	$seen    = isset( $_POST['seen'] ) && is_array( $_POST['seen'] ) ? wp_unslash( $_POST['seen'] ) : array();
	// phpcs:enable
	list( $view, $page ) = wanted_pictures();
	$back                = array_filter( array( 'view' => $view, 'paged' => $page > 1 ? $page : '' ) );
	$texts               = array();
	$undone              = 0;
	foreach ( array_slice( $seen, 0, 100 ) as $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/^(?:b\d{20}|a[0-9a-f]{32})$/', $key ) ) {
			continue;
		}
		if ( 'decoration' === $view ) {
			if ( empty( $marked[ $key ] ) ) {
				undecorate( $key );
				++$undone;
			}
			continue;
		}
		$text = isset( $written[ $key ] ) && is_scalar( $written[ $key ] ) ? clean_text( $written[ $key ] ) : '';
		if ( '' !== $text ) {
			$texts[ $key ] = $text;
		} elseif ( ! empty( $marked[ $key ] ) ) {
			$texts[ $key ] = '';
		}
	}
	if ( $undone || $texts ) {
		History::way();
	}
	if ( $undone ) {
		update_touched();
		/* translators: %s: number of pictures. */
		settings()->finish( 'pictures', sprintf( _n( '%s picture is back among those without a text.', '%s pictures are back among those without a text.', $undone, 'openplug-seo' ), number_format_i18n( $undone ) ), 'success', $back );
	}
	if ( ! $texts ) {
		settings()->finish( 'pictures', __( 'Nothing was changed.', 'openplug-seo' ), 'info', $back );
	}
	$done    = save_texts_of( $texts );
	$plain   = count( array_filter( $texts, 'strlen' ) );
	$message = array();
	if ( $plain ) {
		/* translators: %s: number of texts. */
		$message[] = sprintf( _n( '%s text saved.', '%s texts saved.', $plain, 'openplug-seo' ), number_format_i18n( $plain ) );
	}
	if ( count( $texts ) > $plain ) {
		/* translators: %s: number of pictures. */
		$message[] = sprintf( _n( '%s picture marked as decoration.', '%s pictures marked as decoration.', count( $texts ) - $plain, 'openplug-seo' ), number_format_i18n( count( $texts ) - $plain ) );
	}
	if ( $done['left'] ) {
		$message[] = __( 'They are being put on the pages, which goes on by itself.', 'openplug-seo' );
	}
	if ( $done['busy'] ) {
		/* translators: %s: number of pages. */
		$message[] = sprintf( _n( '%s page was not changed, because somebody is writing on it now: its pictures are still here.', '%s pages were not changed, because somebody is writing on them now: their pictures are still here.', $done['busy'], 'openplug-seo' ), number_format_i18n( $done['busy'] ) );
	}
	settings()->finish( 'pictures', implode( ' ', $message ), $done['busy'] ? 'warning' : 'success', $back );
}
