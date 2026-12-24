<?php
/**
 * What Google says about the pages of the site: clicks, how many times they were shown, place in the results and the
 * words people typed. It comes from Search Console, once a day, only after somebody has connected it.
 *
 * The site signs in with a service account, a key made by the owner in their own Google account: no server of ours is
 * in between, and the key can only read. Google gives nothing about single people.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const GOOGLE       = 'openplug_seo_google'; // Option with the key and how the last reading went, and name of the event.
const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';
const GOOGLE_API   = 'https://www.googleapis.com/webmasters/v3/sites';
const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
const GOOGLE_DAYS  = 28;
const GOOGLE_ROWS  = 25000; // As many as Google gives at once: the ones with more clicks.

add_action( GOOGLE, __NAMESPACE__ . '\\read_google' );
add_action( 'admin_init', __NAMESPACE__ . '\\plan_google' );
add_action( 'admin_post_openplug_seo_google_key', __NAMESPACE__ . '\\handle_google_key' );
add_action( 'admin_post_openplug_seo_google_read', __NAMESPACE__ . '\\handle_google_read' );
add_action( 'admin_post_openplug_seo_google_leave', __NAMESPACE__ . '\\handle_google_leave' );
add_action( 'admin_post_openplug_seo_google_use', __NAMESPACE__ . '\\handle_google_use' );

/**
 * Table with what Google says. A row without words is the whole page.
 *
 * @return string
 */
function searches_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_seo_searches';
}

/**
 * How the connection is.
 *
 * @return array account, key, property, read (when), from, to, error, rows; and total and before: clicks, shown, place.
 */
function google() {
	$state = get_option( GOOGLE );
	return ( is_array( $state ) ? $state : array() ) + array(
		'account'  => '',
		'key'      => '',
		'property' => '',
		'read'     => 0,
		'from'     => '',
		'to'       => '',
		'error'    => '',
		'total'    => array( 0, 0, 0 ),
		'before'   => array( 0, 0, 0 ),
	);
}

/**
 * Whether there are numbers to show.
 *
 * @return bool
 */
function has_google() {
	$state = google();
	return '' !== $state['account'] && $state['read'];
}

/**
 * Plans the reading of every day.
 */
function plan_google() {
	if ( '' !== google()['account'] && ! wp_next_scheduled( GOOGLE ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', GOOGLE );
	}
}

/**
 * Closes the key with the secrets of wp-config.php, or opens it: a copy of the database alone does not give it away.
 *
 * @param string $text Key, or what was saved.
 * @param bool   $open Whether to open it.
 * @return string Empty when it can't be opened, as after a move to a site with other secrets.
 */
function google_lock( $text, $open = false ) {
	$secret = sodium_crypto_generichash( wp_salt( 'secure_auth' ) . 'openplug-seo|google', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Only to write bytes in the database.
	if ( ! $open ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, $secret ) );
	}
	$raw = base64_decode( (string) $text, true );
	// phpcs:enable
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return '';
	}
	$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $secret );
	return false === $plain ? '' : $plain;
}

/**
 * Reads the file of the key.
 *
 * @param string $text Content of the file.
 * @return array{account:string,key:string}|\WP_Error
 */
function read_google_key( $text ) {
	$data = json_decode( trim( $text ), true );
	if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) || ! is_string( $data['client_email'] ) || ! is_string( $data['private_key'] ) || ! is_email( $data['client_email'] ) ) {
		return new \WP_Error( 'openplug_wrong_key', __( 'This is not the key of a service account. It is a file that ends in .json, which Google gives when you create the key.', 'openplug-seo' ) );
	}
	if ( ! function_exists( 'openssl_sign' ) || ! openssl_pkey_get_private( $data['private_key'] ) ) {
		return new \WP_Error( 'openplug_wrong_key', __( 'The server can not use this key. Create a new one; if it happens again, ask your host to turn on OpenSSL in PHP.', 'openplug-seo' ) );
	}
	return array(
		'account' => $data['client_email'],
		'key'     => $data['private_key'],
	);
}

/**
 * Signs in for an hour.
 *
 * @param string $account Address of the service account.
 * @param string $key     Its private key.
 * @return string|\WP_Error Token.
 */
function google_token( $account, $key ) {
	$pack = static function ( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- As the standard wants.
	};
	$now  = time();
	$text = $pack( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . $pack(
		wp_json_encode(
			array(
				'iss'   => $account,
				'scope' => GOOGLE_SCOPE,
				'aud'   => GOOGLE_TOKEN,
				'iat'   => $now,
				'exp'   => $now + 3600,
			)
		)
	);
	$sign = '';
	if ( ! openssl_sign( $text, $sign, $key, OPENSSL_ALGO_SHA256 ) ) {
		return new \WP_Error( 'openplug_wrong_key', __( 'The key can not be used. Create a new one and connect again.', 'openplug-seo' ) );
	}
	$answer = google_answer(
		wp_safe_remote_post(
			GOOGLE_TOKEN,
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $text . '.' . $pack( $sign ),
				),
			)
		)
	);
	return is_wp_error( $answer ) ? $answer : ( empty( $answer['access_token'] ) ? new \WP_Error( 'openplug_google', __( 'Google did not let the key in.', 'openplug-seo' ) ) : $answer['access_token'] );
}

/**
 * Reads an answer of Google, and turns its errors into what to do.
 *
 * @param array|\WP_Error $response From WordPress.
 * @return array|\WP_Error
 */
function google_answer( $response ) {
	if ( is_wp_error( $response ) ) {
		/* translators: %s: error. */
		return new \WP_Error( 'openplug_google', sprintf( __( 'Google could not be reached: %s', 'openplug-seo' ), $response->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 === $code && is_array( $data ) ) {
		return $data;
	}
	$said = isset( $data['error']['message'] ) ? $data['error']['message'] : ( isset( $data['error_description'] ) ? $data['error_description'] : '' );
	$said = is_string( $said ) ? sanitize_text_field( $said ) : '';
	$name = isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : ''; // Only when signing in.
	if ( 'disabled_client' === $name ) {
		return new \WP_Error( 'openplug_google', __( 'The service account is turned off in Google Cloud. Open it there and turn it on, or connect the key of another one.', 'openplug-seo' ) );
	}
	if ( '' === $name && ( false !== stripos( $said, 'has not been used' ) || false !== stripos( $said, 'disabled' ) ) ) {
		return new \WP_Error( 'openplug_google', __( 'The Search Console API is not turned on in your Google Cloud project: see step 1. After turning it on, wait a few minutes.', 'openplug-seo' ) );
	}
	if ( 'invalid_grant' === $name ) {
		return new \WP_Error( 'openplug_google', __( 'Google refuses the key: it was deleted, or the clock of the server is wrong. Create a new key and connect again.', 'openplug-seo' ) );
	}
	if ( 403 === $code ) {
		return new \WP_Error( 'openplug_google', __( 'The service account may no longer read this site. Add it again among the users of Search Console: see step 3.', 'openplug-seo' ) );
	}
	/* translators: 1: number of the error, 2: its text. */
	return new \WP_Error( 'openplug_google', trim( sprintf( __( 'Google answered with an error (%1$s). %2$s', 'openplug-seo' ), $code, $said ) ) );
}

/**
 * Finds which of the sites the account may read is this one.
 *
 * @param string $token From google_token().
 * @return string|\WP_Error Its name in Search Console.
 */
function find_property( $token ) {
	$answer = google_answer( wp_safe_remote_get( GOOGLE_API, array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ) ) );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	$home = trailingslashit( home_url() );
	$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
	$best = '';
	$wide = ''; // The domain above this one: its numbers are of other sites too.
	$seen = array();
	foreach ( isset( $answer['siteEntry'] ) ? (array) $answer['siteEntry'] : array() as $site ) {
		$name = isset( $site['siteUrl'] ) && is_string( $site['siteUrl'] ) ? $site['siteUrl'] : '';
		if ( '' === $name || ( isset( $site['permissionLevel'] ) && 'siteUnverifiedUser' === $site['permissionLevel'] ) ) {
			continue;
		}
		$seen[] = $name;
		if ( 0 === strpos( $name, 'sc-domain:' ) ) {
			$domain = strtolower( substr( $name, 10 ) );
			if ( in_array( $domain, array( $host, preg_replace( '/^www\./', '', $host ) ), true ) ) {
				return $name; // The whole domain, with and without www and https.
			}
			if ( substr( $host, -strlen( $domain ) - 1 ) === '.' . $domain && strlen( $name ) > strlen( $wide ) ) {
				$wide = $name;
			}
		} elseif ( 0 === stripos( $home, $name ) && strlen( $name ) > strlen( $best ) ) {
			$best = $name;
		}
	}
	if ( '' !== $best || '' !== $wide ) {
		return '' !== $best ? $best : $wide;
	}
	return new \WP_Error(
		'openplug_google',
		$seen
			/* translators: 1: address of this site, 2: names of other sites. */
			? sprintf( __( 'The key works, but it can read other sites and not %1$s: %2$s. In Search Console open this site and add the account among its users.', 'openplug-seo' ), $host, implode( ', ', array_slice( $seen, 0, 5 ) ) )
			: __( 'The key works, but it can read no site yet. In Search Console add the account among the users of this site: see step 3.', 'openplug-seo' )
	);
}

/**
 * The addresses to ask for, when what Search Console calls a site is more than this one: the whole domain for a
 * subdomain or a folder of it.
 *
 * @param string $property Name of the site.
 * @return array Empty when it is this site and nothing more.
 */
function google_part( $property ) {
	$home = wp_parse_url( trailingslashit( home_url() ) );
	$host = preg_replace( '/^www\./', '', strtolower( $home['host'] ) );
	if ( 'sc-domain:' . $host === strtolower( $property ) ? '/' === $home['path'] : trailingslashit( home_url() ) === $property ) {
		return array();
	}
	return array(
		array(
			'filters' => array(
				array(
					'dimension'  => 'page',
					'operator'   => 'includingRegex',
					'expression' => '^https?://(www\.)?' . preg_quote( $host . $home['path'] ),
				),
			),
		),
	);
}

/**
 * Asks for the numbers of a period.
 *
 * @param string   $token    Token.
 * @param string   $property Name of the site.
 * @param string   $from     First day.
 * @param string   $to       Last day.
 * @param string[] $by       page, query.
 * @return array[]|\WP_Error Rows with keys, clicks, impressions and position.
 */
function ask_google( $token, $property, $from, $to, array $by ) {
	$answer = google_answer(
		wp_safe_remote_post(
			GOOGLE_API . '/' . rawurlencode( $property ) . '/searchAnalytics/query',
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array_filter(
						array(
							'startDate'             => $from,
							'endDate'               => $to,
							'dimensions'            => $by,
							'type'                  => 'web',
							'rowLimit'              => GOOGLE_ROWS,
							'dimensionFilterGroups' => google_part( $property ),
						)
					)
				),
			)
		)
	);
	return is_wp_error( $answer ) ? $answer : ( isset( $answer['rows'] ) && is_array( $answer['rows'] ) ? $answer['rows'] : array() );
}

/**
 * Reads the numbers of the last four weeks, and of the four before.
 *
 * @return true|\WP_Error
 */
function read_google() {
	$state = google();
	if ( '' === $state['account'] || ! lock( GOOGLE ) ) {
		return new \WP_Error( 'openplug_google', __( 'Google is not connected, or it is being read right now.', 'openplug-seo' ) );
	}
	$done = fetch_google( $state );
	unlock( GOOGLE );
	$state = is_wp_error( $done ) ? array( 'error' => $done->get_error_message() ) + $state : $done;
	update_option( GOOGLE, $state, false );
	return is_wp_error( $done ) ? $done : true;
}

/**
 * The work of read_google().
 *
 * @param array $state From google().
 * @return array|\WP_Error New state.
 */
function fetch_google( array $state ) {
	global $wpdb;
	$key = google_lock( $state['key'], true );
	if ( '' === $key ) {
		return new \WP_Error( 'openplug_google', __( 'The key can not be read any more: the secret keys of the site have changed, as after a move. Connect Google again.', 'openplug-seo' ) );
	}
	$token = google_token( $state['account'], $key );
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$property = find_property( $token );
	if ( is_wp_error( $property ) ) {
		return $property;
	}
	wp_raise_memory_limit( 'admin' ); // The rows can be many, and from cron the limit is lower.
	// Google needs two or three days to count.
	$day   = static function ( $ago ) {
		return gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
	};
	$to    = 3;
	$from  = $to + GOOGLE_DAYS - 1;
	$asked = array();
	foreach ( array(
		'total'  => array( $from, $to, array() ),
		'was'    => array( $from + GOOGLE_DAYS, $to + GOOGLE_DAYS, array() ),
		'pages'  => array( $from, $to, array( 'page' ) ),
		'before' => array( $from + GOOGLE_DAYS, $to + GOOGLE_DAYS, array( 'page' ) ),
		'words'  => array( $from, $to, array( 'page', 'query' ) ),
	) as $name => $one ) {
		$asked[ $name ] = ask_google( $token, $property, $day( $one[0] ), $day( $one[1] ), $one[2] );
		if ( is_wp_error( $asked[ $name ] ) ) {
			return $asked[ $name ];
		}
	}

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = searches_table();
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			address char(32) NOT NULL,
			url text NOT NULL,
			words varchar(191) NOT NULL,
			clicks int(10) unsigned NOT NULL,
			clicks_before int(10) unsigned NOT NULL,
			shown int(10) unsigned NOT NULL,
			place float NOT NULL,
			round int(10) unsigned NOT NULL,
			PRIMARY KEY  (id),
			KEY address (address,round),
			KEY words (words)
		) {$wpdb->get_charset_collate()};"
	);
	$round = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(round) FROM %i', $table ) ) + 1; // phpcs:ignore WordPress.DB
	$rows  = array();
	$old   = array();
	foreach ( $asked['before'] as $row ) {
		$code         = address_key( strtok( (string) $row['keys'][0], '#' ) );
		$old[ $code ] = ( isset( $old[ $code ] ) ? $old[ $code ] : 0 ) + (int) $row['clicks'];
	}
	// The same page can have more than one address, such as those with a mark of a campaign: one row for all of them.
	foreach ( array( 'pages', 'words' ) as $name ) {
		foreach ( $asked[ $name ] as $row ) {
			$url   = strtok( (string) $row['keys'][0], '#' );
			$code  = address_key( $url );
			$words = 'words' === $name ? mb_substr( clean_text( (string) $row['keys'][1] ), 0, 191 ) : '';
			if ( '' === $code || ( 'words' === $name && '' === $words ) ) {
				continue;
			}
			$mark = $code . ' ' . $words;
			if ( ! isset( $rows[ $mark ] ) ) {
				$rows[ $mark ] = array( $code, $url, $words, 0, '' === $words && isset( $old[ $code ] ) ? $old[ $code ] : 0, 0, 0 );
			}
			$rows[ $mark ][3] += (int) $row['clicks'];
			$rows[ $mark ][5] += (int) $row['impressions'];
			$rows[ $mark ][6] += (float) $row['position'] * (int) $row['impressions'];
		}
		unset( $asked[ $name ] );
	}
	foreach ( array_chunk( $rows, 200 ) as $some ) {
		$values = array();
		foreach ( $some as $row ) {
			$row[6] = $row[5] ? round( $row[6] / $row[5], 1 ) : 0;
			array_push( $values, ...array_merge( $row, array( $round ) ) );
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (address, url, words, clicks, clicks_before, shown, place, round) VALUES ' . implode( ', ', array_fill( 0, count( $some ), '(%s, %s, %s, %d, %d, %d, %f, %d)' ) ), array_merge( array( $table ), $values ) ) ); // phpcs:ignore WordPress.DB
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE round < %d', $table, $round ) ); // phpcs:ignore WordPress.DB

	$sum = static function ( array $rows ) {
		$row = $rows ? $rows[0] : array( 'clicks' => 0, 'impressions' => 0, 'position' => 0 );
		return array( (int) $row['clicks'], (int) $row['impressions'], round( (float) $row['position'], 1 ) );
	};
	return array(
		'property' => $property,
		'read'     => time(),
		'from'     => $day( $from ),
		'to'       => $day( $to ),
		'error'    => '',
		'total'    => $sum( $asked['total'] ),
		'before'   => $sum( $asked['was'] ),
	) + $state;
}

/**
 * What Google says of some addresses.
 *
 * @param string[] $urls Addresses.
 * @return array clicks, before, shown, place, by short code of the address.
 */
function google_of( array $urls ) {
	global $wpdb;
	$codes = array_values( array_filter( array_unique( array_map( __NAMESPACE__ . '\\address_key', $urls ) ) ) );
	if ( ! $codes || ! has_google() ) {
		return array();
	}
	$found = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE words = '' AND address IN (" . implode( ',', array_fill( 0, count( $codes ), '%s' ) ) . ')', array_merge( array( searches_table() ), $codes ) ) ) as $row ) { // phpcs:ignore WordPress.DB
		$found[ $row->address ] = array(
			'clicks' => (int) $row->clicks,
			'before' => (int) $row->clicks_before,
			'shown'  => (int) $row->shown,
			'place'  => (float) $row->place,
		);
	}
	return $found;
}

/**
 * The words people typed when a page was shown, the most shown first.
 *
 * @param string $url   Address of the page.
 * @param int    $limit How many.
 * @return array[] words, clicks, shown, place.
 */
function words_of( $url, $limit = 10 ) {
	global $wpdb;
	$code = has_google() ? address_key( $url ) : '';
	return '' === $code ? array() : array_map( __NAMESPACE__ . '\\search_row', (array) $wpdb->get_results( $wpdb->prepare( "SELECT words, clicks, shown, place FROM %i WHERE address = %s AND words <> '' ORDER BY clicks DESC, shown DESC LIMIT %d", searches_table(), $code, $limit ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * A row, with numbers as numbers.
 *
 * @param object $row Row of the table.
 * @return array
 */
function search_row( $row ) {
	return array(
		'words'  => $row->words,
		'clicks' => (int) $row->clicks,
		'shown'  => (int) $row->shown,
		'place'  => round( (float) $row->place, 1 ),
	);
}

/**
 * Searches where the site is just below the first results: a little work there brings more than anywhere else.
 *
 * @param int $limit How many.
 * @return object[] Rows, with the address.
 */
function near_searches( $limit = 10 ) {
	global $wpdb;
	return has_google() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE words <> '' AND place >= 4 AND place <= 20 AND shown >= 10 ORDER BY shown / place DESC LIMIT %d", searches_table(), $limit ) ) : array(); // phpcs:ignore WordPress.DB
}

/**
 * Numbers in a few words.
 *
 * @param array $row clicks, shown and place.
 * @return string
 */
function google_words( array $row ) {
	/* translators: 1: number of clicks, 2: number of times, 3: place, such as 4.2. */
	return sprintf( _n( '%1$s click, shown %2$s times, place %3$s', '%1$s clicks, shown %2$s times, place %3$s', $row['clicks'], 'openplug-seo' ), number_format_i18n( $row['clicks'] ), number_format_i18n( $row['shown'] ), number_format_i18n( $row['place'], 1 ) );
}

/**
 * Prints the tab.
 */
function render_google() {
	$state = google();
	if ( '' === $state['account'] ) {
		render_google_steps();
		return;
	}
	$old   = $state['before'];
	$more  = static function ( $now, $before ) {
		$change = $before ? (int) round( 100 * ( $now - $before ) / $before ) : 0;
		return number_format_i18n( $now ) . ( $change ? ' (' . ( $change > 0 ? '+' : '−' ) . number_format_i18n( abs( $change ) ) . '%)' : '' );
	};
	$title = $state['error'] ? __( 'The last reading did not work', 'openplug-seo' ) : ( $state['total'][1] ? __( 'Your site in Google', 'openplug-seo' ) : __( 'Google has no numbers yet', 'openplug-seo' ) );
	/* translators: 1: first day, 2: last day. */
	$text = $state['error'] ? $state['error'] : ( $state['total'][1] ? sprintf( __( 'From %1$s to %2$s, compared with the four weeks before. Google needs a few days to count.', 'openplug-seo' ), wp_date( get_option( 'date_format' ), strtotime( $state['from'] ) ), wp_date( get_option( 'date_format' ), strtotime( $state['to'] ) ) ) : __( 'For a new site it is normal: the first ones come some days after Google has found the pages.', 'openplug-seo' ) );
	settings()->status(
		$state['error'] ? 'warning' : ( $state['total'][1] ? 'good' : 'off' ),
		$title,
		esc_html( $text ),
		$state['read'] ? array(
			__( 'Clicks', 'openplug-seo' )            => $more( $state['total'][0], $old[0] ),
			__( 'Times shown', 'openplug-seo' )       => $more( $state['total'][1], $old[1] ),
			__( 'Average place', 'openplug-seo' )     => number_format_i18n( $state['total'][2], 1 ) . ( $old[2] ? ' (' . number_format_i18n( $old[2], 1 ) . ')' : '' ),
			__( 'In Search Console', 'openplug-seo' ) => str_replace( 'sc-domain:', '', $state['property'] ),
		) : array(),
		static function () {
			settings()->open_form( 'openplug_seo_google_read' );
			submit_button( __( 'Read again', 'openplug-seo' ), 'secondary', 'submit', false );
			echo '</form>';
		}
	);
	render_near();
	render_google_pages();
	settings()->open_panel( __( 'The connection', 'openplug-seo' ), $state['account'], true );
	echo '<div class="openplug-body"><p>' . esc_html__( 'Disconnecting deletes the key and the numbers from this site. In Google nothing changes: to finish, delete the key there too.', 'openplug-seo' ) . '</p>';
	settings()->open_form( 'openplug_seo_google_leave' );
	submit_button( __( 'Disconnect', 'openplug-seo' ), 'secondary', 'submit', false );
	echo '</form></div>';
	settings()->close_panel( true );
}

/**
 * Prints the steps to connect.
 */
function render_google_steps() {
	settings()->open_panel( __( 'See what people type to find you', 'openplug-seo' ), __( 'Clicks, place and searches of each page, from your Google Search Console. They appear beside your pages, and tell you which words to work on. It takes about ten minutes, once.', 'openplug-seo' ) );
	echo '<div class="openplug-body"><ol class="openplug-seo-steps">';
	$steps = array(
		array( __( 'Open Google Cloud, create a project if you have none, and turn on the Search Console API.', 'openplug-seo' ), 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com', __( 'Open the API', 'openplug-seo' ) ),
		array( __( 'Create a service account: a name is enough, no role is needed. Open it, then Keys, Add key, JSON. A file is downloaded.', 'openplug-seo' ), 'https://console.cloud.google.com/iam-admin/serviceaccounts', __( 'Open the service accounts', 'openplug-seo' ) ),
		array( __( 'In Search Console open Settings, Users and permissions, and add the address of the service account, with the permission “Restricted”.', 'openplug-seo' ), 'https://search.google.com/search-console/users', __( 'Open Search Console', 'openplug-seo' ) ),
	);
	foreach ( $steps as $step ) {
		printf( '<li>%s <a href="%s" target="_blank" rel="noreferrer">%s</a></li>', esc_html( $step[0] ), esc_url( $step[1] ), esc_html( $step[2] ) );
	}
	echo '<li>' . esc_html__( 'Choose here the file you downloaded.', 'openplug-seo' );
	settings()->open_form( 'openplug_seo_google_key' );
	echo '<p><label class="screen-reader-text" for="openplug-seo-key">' . esc_html__( 'File of the key', 'openplug-seo' ) . '</label><input type="file" id="openplug-seo-key" name="key" accept=".json,application/json" required></p>';
	submit_button( __( 'Connect', 'openplug-seo' ), 'primary', 'submit', false );
	echo '</form></li></ol><p class="description">' . esc_html__( 'The key only reads, is kept closed with the secrets of this site, and goes nowhere but to Google. Nothing is sent about your visitors.', 'openplug-seo' ) . '</p></div>';
	settings()->close_panel();
}

/**
 * Prints the searches where the site is almost at the top.
 */
function render_near() {
	$rows = near_searches();
	if ( ! $rows ) {
		return;
	}
	settings()->open_panel( __( 'Almost at the top', 'openplug-seo' ), __( 'Searches where people see you, but below the first results. Work on these first: say those words better on the page.', 'openplug-seo' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $rows as $row ) {
		$id   = url_to_postid( $row->url );
		$page = $id ? find_page( 'post-' . $id ) : null;
		echo '<li><div><strong>' . esc_html( $row->words ) . '</strong><p>' . esc_html( google_words( search_row( $row ) ) ) . ' · <a href="' . esc_url( $page ? (string) get_edit_post_link( $id, 'raw' ) : $row->url ) . '">' . esc_html( $page ? plain( $page[1]->post_title ) : $row->url ) . '</a></p></div>';
		if ( $page && words_key( $row->words ) === words_key( (string) get_post_meta( $id, META . 'words', true ) ) ) {
			echo '<div>' . grade_mark( grade( $page[1] )['grade'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
		} elseif ( $page ) {
			echo '<div>';
			settings()->open_form( 'openplug_seo_google_use' );
			printf( '<input type="hidden" name="post" value="%d"><input type="hidden" name="words" value="%s">', (int) $id, esc_attr( $row->words ) );
			/* translators: %s: words. */
			printf( '<button type="submit" class="button" aria-label="%s">%s</button></form></div>', esc_attr( sprintf( __( 'Use “%s” for the score of the page', 'openplug-seo' ), $row->words ) ), esc_html__( 'Use for the score', 'openplug-seo' ) );
		}
		echo '</li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
}

/**
 * Prints the pages, the most visited first, each with its searches.
 */
function render_google_pages() {
	global $wpdb;
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE words = '' ORDER BY clicks DESC, shown DESC LIMIT 50", searches_table() ) ); // phpcs:ignore WordPress.DB
	if ( ! $rows ) {
		return;
	}
	settings()->open_panel( __( 'Your pages', 'openplug-seo' ), __( 'The fifty with more clicks. Open one to see what people typed.', 'openplug-seo' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $rows as $row ) {
		$id     = url_to_postid( $row->url );
		$path   = (string) wp_parse_url( $row->url, PHP_URL_PATH );
		$change = (int) $row->clicks - (int) $row->clicks_before;
		echo '<li><div><strong>' . esc_html( $id ? plain( get_the_title( $id ) ) : ( '/' === $path ? __( 'Home', 'openplug-seo' ) : rawurldecode( $path ) ) ) . '</strong><p>' . esc_html( google_words( search_row( $row ) ) );
		if ( $change ) {
			/* translators: %s: number with its sign. */
			echo ' · ' . esc_html( sprintf( __( '%s clicks compared with before', 'openplug-seo' ), ( $change > 0 ? '+' : '−' ) . number_format_i18n( abs( $change ) ) ) );
		}
		echo '</p>';
		$words = words_of( $row->url );
		if ( $words ) {
			echo '<details class="openplug-seo-typed"><summary>' . esc_html__( 'What people typed', 'openplug-seo' ) . '</summary><ul>';
			foreach ( $words as $one ) {
				echo '<li><span>' . esc_html( $one['words'] ) . '</span> <span>' . esc_html( google_words( $one ) ) . '</span></li>';
			}
			echo '</ul></details>';
		}
		echo '</div>' . ( $id && current_user_can( 'edit_post', $id ) ? '<a class="button" href="' . esc_url( (string) get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html__( 'Edit', 'openplug-seo' ) . '</a>' : '' ) . '</li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
}

/**
 * Connects: reads the file, and tries it at once.
 */
function handle_google_key() {
	settings()->verify( 'openplug_seo_google_key' );
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions -- verify() checks the nonce; the file is only read.
	$file = isset( $_FILES['key']['tmp_name'] ) && is_string( $_FILES['key']['tmp_name'] ) ? $_FILES['key']['tmp_name'] : '';
	$text = '' !== $file && is_uploaded_file( $file ) && filesize( $file ) < 20000 ? (string) file_get_contents( $file ) : '';
	// phpcs:enable
	$key  = read_google_key( $text );
	$done = is_wp_error( $key ) ? $key : fetch_google(
		array(
			'account' => $key['account'],
			'key'     => google_lock( $key['key'] ),
		)
	);
	if ( is_wp_error( $done ) ) {
		settings()->finish( 'google', $done->get_error_message(), 'error' );
	}
	update_option( GOOGLE, $done, false );
	plan_google();
	History::way();
	settings()->finish( 'google', __( 'Google is connected. The numbers are read again every day.', 'openplug-seo' ) );
}

/**
 * Reads now.
 */
function handle_google_read() {
	settings()->verify( 'openplug_seo_google_read' );
	$done = read_google();
	settings()->finish( 'google', is_wp_error( $done ) ? $done->get_error_message() : __( 'Read again.', 'openplug-seo' ), is_wp_error( $done ) ? 'error' : 'info' );
}

/**
 * Disconnects.
 */
function handle_google_leave() {
	settings()->verify( 'openplug_seo_google_leave' );
	leave_google();
	History::way();
	settings()->finish( 'google', __( 'Google is disconnected.', 'openplug-seo' ) );
}

/**
 * Deletes the key and the numbers.
 */
function leave_google() {
	global $wpdb;
	delete_option( GOOGLE );
	wp_clear_scheduled_hook( GOOGLE );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', searches_table() ) ); // phpcs:ignore WordPress.DB
}

/**
 * Takes a search as the words of a page.
 */
function handle_google_use() {
	settings()->verify( 'openplug_seo_google_use' );
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verify() checks the nonce; clean_fields() cleans.
	$page  = find_page( 'post-' . ( isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0 ) );
	$words = clean_fields( array( 'words' => isset( $_POST['words'] ) && is_string( $_POST['words'] ) ? wp_unslash( $_POST['words'] ) : '' ) );
	// phpcs:enable
	if ( ! $page || '' === $words['words'] ) {
		settings()->finish( 'google', __( 'You are not allowed to do this.', 'openplug-seo' ), 'error' );
	}
	store( 'post', $page[1]->ID, $words );
	/* translators: %s: name of a page. */
	settings()->finish( 'google', sprintf( __( '“%s” has its words, and its score.', 'openplug-seo' ), plain( $page[1]->post_title ) ) );
}
