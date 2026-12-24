<?php
/**
 * Titles and descriptions in a spreadsheet: for a client, a translator, or many changes at once.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const CSV_COLUMNS = array( 'id', 'address', 'name', 'shown title', 'shown description', 'title', 'description', 'words' );
const CSV_ROWS    = 5000;

add_action( 'admin_post_openplug_seo_export', __NAMESPACE__ . '\\handle_export' );
add_action( 'admin_post_openplug_seo_upload', __NAMESPACE__ . '\\handle_upload' );
add_action( 'admin_post_openplug_seo_apply', __NAMESPACE__ . '\\handle_apply' );

/**
 * Prints the CSV tools.
 *
 * @param array $wanted Pages shown, from wanted().
 */
function render_csv( array $wanted ) {
	settings()->open_panel( __( 'Work in a spreadsheet', 'openplug-seo' ), __( 'To change many texts at once, or to have somebody else write them.', 'openplug-seo' ), true );
	echo '<div class="openplug-body"><p>' . esc_html__( 'Download the pages listed above as a CSV file and write in the last three columns: "title", "description", and "words" for what each page should be found with. An empty cell changes nothing. When you upload the file, you see the changes before they are saved.', 'openplug-seo' ) . '</p>';
	settings()->open_form( 'openplug_seo_export' );
	foreach ( $wanted as $name => $value ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
	}
	submit_button( __( 'Download CSV', 'openplug-seo' ), 'secondary', 'submit', false );
	echo '</form><br>';
	settings()->open_form( 'openplug_seo_upload' );
	echo '<p><label for="openplug-seo-csv">' . esc_html__( 'CSV file', 'openplug-seo' ) . '</label> <input type="file" id="openplug-seo-csv" name="file" accept=".csv,text/csv" required></p>';
	submit_button( __( 'Upload and see the changes', 'openplug-seo' ), 'secondary', 'submit', false );
	echo '</form></div>';
	settings()->close_panel( true );
}

/**
 * Keeps a cell that starts like a formula from running in a spreadsheet.
 *
 * @param string $text Text.
 * @return string
 */
function protect_cell( $text ) {
	// In many countries spreadsheets divide the cells at semicolons too, even between quotes.
	return preg_replace( '/(^|[;\t\r\n]\s*)(?=[=+\-@])/', "\$1'", (string) $text );
}

/**
 * Takes away what protect_cell() added.
 *
 * @param string $text Text.
 * @return string
 */
function unprotect_cell( $text ) {
	return preg_replace( "/(^|[;\t\r\n]\s*)'(?=[=+\-@])/", '$1', (string) $text );
}

/**
 * Sends the pages listed as CSV.
 */
function handle_export() {
	global $wpdb;
	settings()->verify( 'openplug_seo_export' );
	$wanted = wanted();
	$where  = wanted_where( $wanted );
	if ( '' !== $wanted['s'] ) {
		$like   = '%' . $wpdb->esc_like( $wanted['s'] ) . '%';
		$where .= $wpdb->prepare( ' AND (name LIKE %s OR title LIKE %s OR description LIKE %s)', $like, $like, $like );
	}
	$table = table();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=titles-' . wp_date( 'Y-m-d' ) . '.csv' );
	// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // Excel needs it to read accents.
	fputcsv( $out, CSV_COLUMNS, ',', '"', '' );
	$last = 0;
	do {
		$rows = $wpdb->get_results( "SELECT id, kind, object, name, title, description FROM $table WHERE $where AND id > " . (int) $last . ' ORDER BY id LIMIT 200' );
		foreach ( array( 'post', 'term' ) as $kind ) {
			$ids = array_map( 'intval', wp_list_pluck( wp_list_filter( $rows, array( 'kind' => $kind ) ), 'object' ) );
			'post' === $kind ? _prime_post_caches( $ids ) : _prime_term_caches( $ids );
		}
		foreach ( $rows as $row ) {
			$last = $row->id;
			$url  = 'post' === $row->kind ? get_permalink( (int) $row->object ) : get_term_link( (int) $row->object );
			$line = array(
				$row->kind . '-' . $row->object,
				is_string( $url ) ? $url : '',
				$row->name,
				$row->title,
				$row->description,
				get_metadata( $row->kind, $row->object, META . 'title', true ),
				get_metadata( $row->kind, $row->object, META . 'description', true ),
				get_metadata( $row->kind, $row->object, META . 'words', true ),
			);
			fputcsv( $out, array_map( __NAMESPACE__ . '\\protect_cell', $line ), ',', '"', '' );
		}
	} while ( $rows );
	fclose( $out );
	// phpcs:enable
	exit;
}

/**
 * Reads a CSV as spreadsheets write it: any of their separators and encodings.
 *
 * @param string $text Content of the file.
 * @return array[]|null Rows by column name, or null when the columns are not there.
 */
function read_csv( $text ) {
	if ( 0 === strpos( $text, "\xFF\xFE" ) && function_exists( 'mb_convert_encoding' ) ) {
		$text = mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16LE' );
	} elseif ( ! preg_match( '//u', $text ) && function_exists( 'mb_convert_encoding' ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
	}
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
	$text = preg_replace( "/^sep=.\r?\n/", '', $text );
	// phpcs:disable WordPress.WP.AlternativeFunctions
	$file = fopen( 'php://temp', 'r+' );
	fwrite( $file, $text );
	rewind( $file );
	$first     = (string) fgets( $file );
	$separator = ',';
	foreach ( array( ';', "\t" ) as $other ) {
		$separator = substr_count( $first, $other ) > substr_count( $first, $separator ) ? $other : $separator;
	}
	rewind( $file );
	$names = array_map(
		function ( $name ) {
			return strtolower( trim( (string) $name ) );
		},
		(array) fgetcsv( $file, 0, $separator, '"', '' )
	);
	$rows  = array();
	if ( ! in_array( 'id', $names, true ) || ! array_intersect( array( 'title', 'description', 'words' ), $names ) ) {
		fclose( $file );
		return null;
	}
	while ( false !== ( $line = fgetcsv( $file, 0, $separator, '"', '' ) ) && count( $rows ) <= CSV_ROWS ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$row = array();
		foreach ( $names as $index => $name ) {
			$row[ $name ] = isset( $line[ $index ] ) ? trim( unprotect_cell( $line[ $index ] ) ) : '';
		}
		$rows[] = $row;
	}
	fclose( $file );
	// phpcs:enable
	return $rows;
}

/**
 * Finds what a file would change.
 *
 * @param array[] $rows From read_csv().
 * @return array{changes:array[],unknown:int} Changes, and rows whose page is not on this site.
 */
function find_changes( array $rows ) {
	$changes = array();
	$unknown = 0;
	$path    = function ( $url ) {
		$parts = wp_parse_url( $url );
		return untrailingslashit( isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '' ) . '?' . ( isset( $parts['query'] ) ? $parts['query'] : '' );
	};
	foreach ( $rows as $row ) {
		$new = array_filter(
			clean_fields( array_intersect_key( $row, array_flip( 'post' === substr( (string) $row['id'], 0, 4 ) ? array( 'title', 'description', 'words' ) : array( 'title', 'description' ) ) ) ),
			function ( $value ) {
				return '' !== $value && strlen( $value ) <= 2000;
			}
		);
		if ( ! $new ) {
			continue;
		}
		$page = find_page( $row['id'] );
		$url  = $page ? ( 'post' === $page[0] ? get_permalink( $page[1] ) : get_term_link( $page[1] ) ) : '';
		// The same number is another page on another site. The domain can differ, as on a copy of the site.
		if ( ! $page || ( ! empty( $row['address'] ) && is_string( $url ) && $path( $url ) !== $path( $row['address'] ) ) ) {
			++$unknown;
			continue;
		}
		$id = 'post' === $page[0] ? $page[1]->ID : $page[1]->term_id;
		foreach ( $new as $name => $value ) {
			$now = (string) get_metadata( $page[0], $id, META . $name, true );
			if ( $now !== $value ) {
				$changes[ $page[0] . '-' . $id . '-' . $name ] = array( $page[0], $id, $name, $now, $value );
			}
		}
	}
	return array(
		'changes' => array_values( $changes ),
		'unknown' => $unknown,
	);
}

/**
 * Name of the changes waiting for a yes, one set for each person.
 *
 * @return string
 */
function waiting() {
	return 'openplug_seo_csv_' . get_current_user_id();
}

/**
 * Reads an uploaded file, and shows what it would change.
 */
function handle_upload() {
	settings()->verify( 'openplug_seo_upload' );
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions -- verify() checks the nonce; the file is only read.
	$file = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : '';
	if ( '' === $file || ! is_uploaded_file( $file ) ) {
		settings()->finish( 'pages', __( 'No file has arrived. Nothing was changed.', 'openplug-seo' ), 'error' );
	}
	if ( filesize( $file ) > 5 * MB_IN_BYTES ) {
		settings()->finish( 'pages', __( 'The file is larger than 5 MB. Divide it in more files. Nothing was changed.', 'openplug-seo' ), 'error' );
	}
	$rows = read_csv( (string) file_get_contents( $file ) );
	// phpcs:enable
	if ( null === $rows ) {
		settings()->finish( 'pages', __( 'The columns "id" and "title" or "description" are not in the first line of this file. Download the CSV from here and start from that one. Nothing was changed.', 'openplug-seo' ), 'error' );
	}
	if ( count( $rows ) > CSV_ROWS ) {
		/* translators: %s: number of rows. */
		settings()->finish( 'pages', sprintf( __( 'The file has more than %s rows. Divide it in more files. Nothing was changed.', 'openplug-seo' ), number_format_i18n( CSV_ROWS ) ), 'error' );
	}
	$found = find_changes( $rows );
	if ( ! $found['changes'] ) {
		/* translators: %s: number of rows. */
		$more = $found['unknown'] ? ' ' . sprintf( _n( '%s row is about a page that is not on this site.', '%s rows are about pages that are not on this site.', $found['unknown'], 'openplug-seo' ), number_format_i18n( $found['unknown'] ) ) : '';
		settings()->finish( 'pages', __( 'There is nothing to change in this file.', 'openplug-seo' ) . $more, 'info' );
	}
	set_transient( waiting(), $found, HOUR_IN_SECONDS );
	settings()->finish( 'pages', '', 'info', array( 'review' => 1 ) );
}

/**
 * Prints the changes of a file, before they are saved.
 *
 * @return bool Whether there are any.
 */
function render_review() {
	$found = isset( $_GET['review'] ) ? get_transient( waiting() ) : false; // phpcs:ignore WordPress.Security.NonceVerification -- Only shows.
	if ( ! is_array( $found ) ) {
		return false;
	}
	$count = count( $found['changes'] );
	/* translators: %s: number of texts. */
	settings()->open_panel( sprintf( _n( '%s text will change', '%s texts will change', $count, 'openplug-seo' ), number_format_i18n( $count ) ), __( 'Nothing is saved yet. The texts that are there now will be lost: to keep them, download the CSV first.', 'openplug-seo' ) );
	echo '<div class="openplug-body">';
	if ( $found['unknown'] ) {
		/* translators: %s: number of rows. */
		echo '<p>' . esc_html( sprintf( _n( '%s row is left out: its page is not on this site.', '%s rows are left out: their pages are not on this site.', $found['unknown'], 'openplug-seo' ), number_format_i18n( $found['unknown'] ) ) ) . '</p>';
	}
	settings()->open_form( 'openplug_seo_apply' );
	submit_button( __( 'Save these texts', 'openplug-seo' ), 'primary', 'submit', false );
	echo ' <a class="button" href="' . esc_url( settings()->url( 'pages' ) ) . '">' . esc_html__( 'Cancel', 'openplug-seo' ) . '</a></form></div>';
	settings()->close_panel();

	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'openplug-seo' ) . '</th><th scope="col">' . esc_html__( 'Now', 'openplug-seo' ) . '</th><th scope="col">' . esc_html__( 'After', 'openplug-seo' ) . '</th></tr></thead><tbody>';
	foreach ( array_slice( $found['changes'], 0, 100 ) as $change ) {
		list( $kind, $id, $name, $now, $new ) = $change;
		$object                               = 'post' === $kind ? get_post( $id ) : get_term( $id );
		$page                                 = $object instanceof \WP_Post ? $object->post_title : ( $object instanceof \WP_Term ? $object->name : '' );
		printf(
			'<tr><td><strong>%s</strong><br>%s</td><td>%s</td><td>%s</td></tr>',
			esc_html( plain( $page ) ),
			esc_html( 'title' === $name ? __( 'Title', 'openplug-seo' ) : ( 'words' === $name ? __( 'Be found for', 'openplug-seo' ) : __( 'Description', 'openplug-seo' ) ) ),
			'' === $now ? '<em>' . esc_html__( 'Automatic', 'openplug-seo' ) . '</em>' : esc_html( $now ),
			esc_html( $new )
		);
	}
	echo '</tbody></table>';
	if ( $count > 100 ) {
		/* translators: %s: number of texts. */
		echo '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-seo' ), number_format_i18n( $count - 100 ) ) ) . '</p>';
	}
	return true;
}

/**
 * Saves the changes of a file.
 */
function handle_apply() {
	settings()->verify( 'openplug_seo_apply' );
	$found = get_transient( waiting() );
	delete_transient( waiting() );
	if ( ! is_array( $found ) ) {
		settings()->finish( 'pages', __( 'These changes are no longer here: upload the file again. Nothing was changed.', 'openplug-seo' ), 'error' );
	}
	$done = 0;
	$late = 0;
	foreach ( $found['changes'] as $change ) {
		$page = find_page( $change[0] . '-' . $change[1] ); // It may have been deleted, or closed to this person.
		if ( $page && get_metadata( $page[0], $change[1], META . $change[2], true ) !== $change[3] ) {
			++$late;
		} elseif ( $page ) {
			store( $page[0], $change[1], array( $change[2] => $change[4] ) );
			++$done;
		}
	}
	/* translators: %s: number of texts. */
	$message = sprintf( _n( '%s text saved.', '%s texts saved.', $done, 'openplug-seo' ), number_format_i18n( $done ) );
	if ( $late ) {
		/* translators: %s: number of texts. */
		$message .= ' ' . sprintf( _n( '%s text was not saved: somebody changed it after you uploaded the file.', '%s texts were not saved: somebody changed them after you uploaded the file.', $late, 'openplug-seo' ), number_format_i18n( $late ) );
	}
	settings()->finish( 'pages', $message, $late ? 'warning' : 'success' );
}
