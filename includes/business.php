<?php
/**
 * A business with a place to visit: what it is, when it is open, and a block that tells it to visitors with the
 * same words search engines read.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

const DAYS = array( 1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ); // The names search engines want.

add_action( 'init', __NAMESPACE__ . '\\register_business' );
add_shortcode(
	'openplug_business',
	function ( $attributes ) {
		$show = shortcode_atts(
			array(
				'hours'    => 'yes',
				'days'     => 'yes',
				'contacts' => 'yes',
			),
			$attributes,
			'openplug_business'
		);
		return business_html( array_map( 'wp_validate_boolean', array_map( static function ( $value ) { return 'no' === $value ? false : $value; }, $show ) ) );
	}
);

/**
 * Kinds of business, by the name search engines give them.
 *
 * @return string[]
 */
function businesses() {
	$all = array(
		'AccountingService'      => __( 'Accountant', 'openplug-seo' ),
		'Attorney'               => __( 'Lawyer', 'openplug-seo' ),
		'AutoRepair'             => __( 'Car repair', 'openplug-seo' ),
		'Bakery'                 => __( 'Bakery', 'openplug-seo' ),
		'BarOrPub'               => __( 'Bar or pub', 'openplug-seo' ),
		'BeautySalon'            => __( 'Beauty salon', 'openplug-seo' ),
		'BedAndBreakfast'        => __( 'Bed and breakfast', 'openplug-seo' ),
		'BookStore'              => __( 'Bookshop', 'openplug-seo' ),
		'CafeOrCoffeeShop'       => __( 'Café', 'openplug-seo' ),
		'ChildCare'              => __( 'Child care', 'openplug-seo' ),
		'ClothingStore'          => __( 'Clothes shop', 'openplug-seo' ),
		'DaySpa'                 => __( 'Spa', 'openplug-seo' ),
		'Dentist'                => __( 'Dentist', 'openplug-seo' ),
		'Electrician'            => __( 'Electrician', 'openplug-seo' ),
		'Florist'                => __( 'Florist', 'openplug-seo' ),
		'FurnitureStore'         => __( 'Furniture shop', 'openplug-seo' ),
		'GeneralContractor'      => __( 'Builder', 'openplug-seo' ),
		'GroceryStore'           => __( 'Food shop', 'openplug-seo' ),
		'HairSalon'              => __( 'Hairdresser', 'openplug-seo' ),
		'HardwareStore'          => __( 'Hardware shop', 'openplug-seo' ),
		'HealthClub'             => __( 'Gym', 'openplug-seo' ),
		'Hotel'                  => __( 'Hotel', 'openplug-seo' ),
		'InsuranceAgency'        => __( 'Insurance agency', 'openplug-seo' ),
		'JewelryStore'           => __( 'Jeweller', 'openplug-seo' ),
		'Pharmacy'               => __( 'Pharmacy', 'openplug-seo' ),
		'Physician'              => __( 'Doctor', 'openplug-seo' ),
		'Plumber'                => __( 'Plumber', 'openplug-seo' ),
		'RealEstateAgent'        => __( 'Estate agent', 'openplug-seo' ),
		'Restaurant'             => __( 'Restaurant', 'openplug-seo' ),
		'Store'                  => __( 'Shop, of another kind', 'openplug-seo' ),
		'SportsActivityLocation' => __( 'Sports centre', 'openplug-seo' ),
		'TravelAgency'           => __( 'Travel agency', 'openplug-seo' ),
		'VeterinaryCare'         => __( 'Vet', 'openplug-seo' ),
		'Winery'                 => __( 'Winery', 'openplug-seo' ),
	);
	asort( $all );
	return array( '' => __( 'Something else', 'openplug-seo' ) ) + $all;
}

/**
 * Settings of the group.
 *
 * @return array
 */
function business_fields() {
	global $wp_locale;
	$here   = array( 'entity' => array( 'LocalBusiness' ) );
	$fields = array(
		'hours' => array(
			'type'    => 'radio',
			'local'   => true,
			'label'   => __( 'When it is open', 'openplug-seo' ),
			'options' => array(
				''       => __( 'I don\'t say it', 'openplug-seo' ),
				'week'   => __( 'At the hours of each day', 'openplug-seo' ),
				'always' => __( 'Always, day and night', 'openplug-seo' ),
			),
			'when'    => $here,
		),
	);
	foreach ( array_keys( DAYS ) as $day ) {
		$fields[ 'hours_' . $day ] = array(
			'type'        => 'text',
			'local'       => true,
			/* translators: %s: day of the week. */
			'label'       => sprintf( __( 'Hours: %s', 'openplug-seo' ), $wp_locale->get_weekday( $day % 7 ) ),
			'placeholder' => __( 'Closed', 'openplug-seo' ),
			'when'        => $here + array( 'hours' => array( 'week' ) ),
			'sanitize'    => __NAMESPACE__ . '\\clean_times',
		) + ( 1 === $day ? array( 'help' => __( 'Such as 9:00-13:00, 15:00-19:00. Empty: closed. If you close after midnight, 18:00-2:00.', 'openplug-seo' ) ) : array() );
	}
	return $fields + array(
		'special_days' => array(
			'type'        => 'lines',
			'local'       => true,
			'rows'        => 5,
			'label'       => __( 'Closed days and special hours', 'openplug-seo' ),
			'placeholder' => "12-25 Christmas\n2027-08-09 / 2027-08-22 Summer holidays\n2027-12-24 9:00-13:00",
			'help'        => __( 'One per line: the date as year-month-day, or month-day if it is every year. For more days in a row, the first and the last with / between them. Then the hours, if you are open, and a name if you like. Those that are over are not shown.', 'openplug-seo' ),
			'when'        => $here + array( 'hours' => array( 'week', 'always' ) ),
			'sanitize'    => __NAMESPACE__ . '\\clean_days',
		),
		'price_range'  => array(
			'type'  => 'text',
			'local' => true,
			'label' => __( 'Prices', 'openplug-seo' ),
			'help'  => __( 'From € to €€€€, or a range such as €10-30. Empty: nothing is said.', 'openplug-seo' ),
			'when'  => $here,
		),
		'map'          => array(
			'type'  => 'url',
			'local' => true,
			'label' => __( 'Address of the map', 'openplug-seo' ),
			'help'  => __( 'In Google Maps, open your business, then Share, Copy link.', 'openplug-seo' ),
			'when'  => $here,
		),
		'position'     => array(
			'type'     => 'text',
			'local'    => true,
			'label'    => __( 'Latitude and longitude', 'openplug-seo' ),
			'help'     => __( 'Such as 45.0703, 7.6869. In Google Maps, click your place with the right button: they are the first line.', 'openplug-seo' ),
			'when'     => $here,
			'sanitize' => __NAMESPACE__ . '\\clean_position',
		),
	);
}

/**
 * Reads hours as people write them.
 *
 * @param string $text Such as 9-13, 15:00-19:30 or 9 am - 5 pm.
 * @return array[]|null Opening and closing time of each part of the day. Null when it is not clear.
 */
function read_times( $text ) {
	$found = array();
	foreach ( preg_split( '/\s*(?:[,;+&]|\R)\s*/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
		$time = '(\d{1,2})(?:[:.h](\d{2}))?\s*(am|pm|a\.m\.|p\.m\.)?';
		if ( ! preg_match( "/^$time\s*[-–—]\s*$time$/iu", $part, $at, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}
		$both = array();
		foreach ( array( 1, 4 ) as $place ) {
			$hour   = (int) $at[ $place ];
			$minute = isset( $at[ $place + 1 ] ) ? (int) $at[ $place + 1 ] : 0;
			$half   = isset( $at[ $place + 2 ] ) ? strtolower( $at[ $place + 2 ][0] ) : '';
			if ( '' !== $half ) {
				if ( $hour < 1 || $hour > 12 ) {
					return null;
				}
				$hour = $hour % 12 + ( 'p' === $half ? 12 : 0 );
			}
			if ( 24 === $hour && ! $minute ) {
				$hour   = 23;
				$minute = 59;
			}
			if ( $hour > 23 || $minute > 59 ) {
				return null;
			}
			$both[] = sprintf( '%02d:%02d', $hour, $minute );
		}
		if ( $both[0] === $both[1] ) {
			return null;
		}
		$found[] = $both;
	}
	return $found;
}

/**
 * Hours as they are saved.
 *
 * @param array[] $times From read_times().
 * @return string
 */
function write_times( array $times ) {
	return implode( ', ', array_map( static function ( $both ) { return implode( '-', $both ); }, $times ) );
}

/**
 * Cleans the hours of a day. What can't be understood is said, and the ones of before stay.
 *
 * @param mixed $value Submitted value.
 * @param mixed $old   Saved value.
 * @return string
 */
function clean_times( $value, $old = '' ) {
	$text  = is_string( $value ) ? sanitize_text_field( $value ) : '';
	$times = read_times( $text );
	if ( null === $times ) {
		/* translators: %s: what was written. */
		add_settings_error( 'openplug_seo', 'openplug_seo_times', sprintf( __( 'These hours were not understood, and those of before are still there: "%s". Write them such as 9:00-13:00, 15:00-19:00.', 'openplug-seo' ), $text ) );
		return (string) $old;
	}
	return write_times( $times );
}

/**
 * Reads a line of the special days.
 *
 * @param string $line Such as 2027-08-09 / 2027-08-22 Holidays.
 * @return array|null from and to (Y-m-d, or m-d for every year), times, name.
 */
function read_day( $line ) {
	$date = '((?:\d{4}-)?\d{1,2}-\d{1,2})';
	if ( ! preg_match( "~^$date(?:\s*(?:/|–|—|\sto\s)\s*$date)?(?:[\s:,]+(.*))?$~u", trim( $line ), $found ) ) {
		return null;
	}
	$day = array(
		'from'  => $found[1],
		'to'    => ! empty( $found[2] ) ? $found[2] : $found[1],
		'times' => array(),
		'name'  => isset( $found[3] ) ? trim( $found[3] ) : '',
	);
	foreach ( array( 'from', 'to' ) as $end ) {
		$parts = array_map( 'intval', explode( '-', $day[ $end ] ) );
		$year  = 3 === count( $parts ) ? array_shift( $parts ) : 0;
		if ( ! checkdate( $parts[0], $parts[1], $year ? $year : 2028 ) ) { // A year with the 29th of February.
			return null;
		}
		$day[ $end ] = ( $year ? sprintf( '%04d-', $year ) : '' ) . sprintf( '%02d-%02d', $parts[0], $parts[1] );
	}
	if ( strlen( $day['from'] ) !== strlen( $day['to'] ) || ( strlen( $day['from'] ) > 5 && $day['to'] < $day['from'] ) ) {
		return null;
	}
	// The hours, if they are there, come before the name.
	$times = preg_match( '/^((?:[\d:.h]+\s*(?:[ap]\.?m\.?)?\s*[-–—]\s*[\d:.h]+\s*(?:[ap]\.?m\.?)?[\s,;]*)+)(.*)$/iu', $day['name'], $parts ) ? read_times( rtrim( $parts[1], " ,;\t" ) ) : null;
	if ( $times ) {
		$day['times'] = $times;
		$day['name']  = trim( $parts[2] );
	}
	return $day;
}

/**
 * Cleans the special days. The lines that can't be understood are said, and left out.
 *
 * @param mixed $value Submitted value.
 * @param mixed $old   Saved value.
 * @return string[]
 */
function clean_days( $value, $old = array() ) {
	$lines = is_array( $value ) ? $value : explode( "\n", is_string( $value ) ? $value : '' );
	$clean = array();
	$wrong = array();
	foreach ( $lines as $line ) {
		$line = is_string( $line ) ? sanitize_text_field( $line ) : '';
		if ( '' === $line ) {
			continue;
		}
		$day = read_day( $line );
		if ( $day ) {
			$clean[] = trim( $day['from'] . ( $day['to'] !== $day['from'] ? ' / ' . $day['to'] : '' ) . ' ' . write_times( $day['times'] ) . ( $day['times'] ? ' ' : '' ) . $day['name'] );
		} else {
			$wrong[] = $line;
		}
	}
	if ( $wrong ) {
		/* translators: %s: lines written by the person. */
		add_settings_error( 'openplug_seo', 'openplug_seo_days', sprintf( __( 'Nothing was changed in the special days, because this was not understood: "%s". Write the date first, such as 2027-12-25 or 12-25.', 'openplug-seo' ), implode( '", "', $wrong ) ) );
		return (array) $old;
	}
	return $clean;
}

/**
 * Cleans latitude and longitude.
 *
 * @param mixed $value Submitted value.
 * @param mixed $old   Saved value.
 * @return string
 */
function clean_position( $value, $old = '' ) {
	$text = is_string( $value ) ? sanitize_text_field( $value ) : '';
	if ( '' === $text ) {
		return '';
	}
	if ( preg_match( '/^(-?\d{1,2}(?:\.\d+)?)[\s,;]+(-?\d{1,3}(?:\.\d+)?)$/', $text, $found ) && abs( (float) $found[1] ) <= 90 && abs( (float) $found[2] ) <= 180 ) {
		return $found[1] . ', ' . $found[2];
	}
	/* translators: %s: what was written. */
	add_settings_error( 'openplug_seo', 'openplug_seo_position', sprintf( __( 'Latitude and longitude were not understood, and nothing was changed there: "%s". Write two numbers, such as 45.0703, 7.6869.', 'openplug-seo' ), $text ) );
	return (string) $old;
}

/**
 * When the business is open each day of the week.
 *
 * @return array[]|null By day, from 1 for Monday. Null when nobody has said it.
 */
function week() {
	$how = settings()->get( 'hours' );
	if ( 'LocalBusiness' !== settings()->get( 'entity' ) || ! in_array( $how, array( 'week', 'always' ), true ) ) {
		return null;
	}
	$week = array();
	foreach ( array_keys( DAYS ) as $day ) {
		$week[ $day ] = 'always' === $how ? array( array( '00:00', '23:59' ) ) : (array) read_times( (string) settings()->get( 'hours_' . $day ) );
	}
	return array_filter( $week ) ? $week : null; // All closed: somebody has chosen it and not filled it in yet.
}

/**
 * Special days from today to a year from now, the nearest first.
 *
 * @return array[] As from read_day(), with whole dates.
 */
function coming_days() {
	if ( null === week() ) {
		return array();
	}
	$today = wp_date( 'Y-m-d' );
	$limit = wp_date( 'Y-m-d', time() + YEAR_IN_SECONDS );
	$found = array();
	foreach ( (array) settings()->get( 'special_days' ) as $line ) {
		$day = is_string( $line ) ? read_day( $line ) : null;
		if ( ! $day ) {
			continue;
		}
		$years = strlen( $day['from'] ) > 5 ? array( null ) : range( (int) substr( $today, 0, 4 ) - 1, (int) substr( $today, 0, 4 ) + 1 );
		foreach ( $years as $year ) {
			$one = $day;
			if ( null !== $year ) {
				$one['from'] = $year . '-' . $day['from'];
				$one['to']   = ( $day['to'] < $day['from'] ? $year + 1 : $year ) . '-' . $day['to']; // Over the new year.
			}
			if ( $one['to'] >= $today && $one['from'] <= $limit && wp_checkdate( (int) substr( $one['from'], 5, 2 ), (int) substr( $one['from'], 8, 2 ), (int) substr( $one['from'], 0, 4 ), $one['from'] ) ) {
				$found[ $one['from'] . $one['to'] ] = $one;
				if ( null !== $year ) {
					break; // Of what comes every year, only the next one.
				}
			}
		}
	}
	ksort( $found );
	return array_values( $found );
}

/**
 * What is added to who runs the site, when it is a business with a place to visit.
 *
 * @return array
 */
function business_schema() {
	if ( 'LocalBusiness' !== settings()->get( 'entity' ) ) {
		return array();
	}
	$spans = array();
	foreach ( (array) week() as $day => $times ) {
		foreach ( $times as $both ) {
			$spans[ implode( '-', $both ) ][] = DAYS[ $day ];
		}
	}
	$hours = array();
	foreach ( $spans as $span => $days ) {
		list( $opens, $closes ) = explode( '-', $span );
		$hours[] = array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => $days,
			'opens'     => $opens,
			'closes'    => $closes,
		);
	}
	// Search engines read special days in the same place: those with dates count more than the week.
	foreach ( coming_days() as $day ) {
		foreach ( $day['times'] ? $day['times'] : array( array( '00:00', '00:00' ) ) as $both ) { // The same hour twice: closed.
			$hours[] = array(
				'@type'        => 'OpeningHoursSpecification',
				'validFrom'    => $day['from'],
				'validThrough' => $day['to'],
				'opens'        => $both[0],
				'closes'       => $both[1],
			);
		}
	}
	$place = array_map( 'trim', explode( ',', (string) settings()->get( 'position' ) ) );
	return array(
		'priceRange'                => settings()->get( 'price_range' ),
		'hasMap'                    => settings()->get( 'map' ),
		'geo'                       => 2 === count( $place ) ? array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => (float) $place[0],
			'longitude' => (float) $place[1],
		) : null,
		'openingHoursSpecification' => $hours,
	);
}

/**
 * The type of who runs the site, for search engines.
 *
 * @return string|string[]
 */
function entity_type() {
	$entity = settings()->get( 'entity' );
	$kind   = 'LocalBusiness' === $entity ? (string) settings()->get( 'business' ) : '';
	if ( '' === $kind || ! isset( businesses()[ $kind ] ) ) {
		return $entity;
	}
	// For schema.org a vet is not a kind of local business: it has to be said.
	return 'VeterinaryCare' === $kind ? array( 'LocalBusiness', $kind ) : $kind;
}

/**
 * The words visitors read in the block, in the language of the page. The days have those of WordPress.
 *
 * @param string $which closed or always.
 * @return string
 */
function business_word( $which ) {
	$words = array(
		'en' => array( 'Closed', 'Open 24 hours' ),
		'bg' => array( 'Затворено', 'Отворено денонощно' ),
		'ca' => array( 'Tancat', 'Obert 24 hores' ),
		'cs' => array( 'Zavřeno', 'Otevřeno nonstop' ),
		'da' => array( 'Lukket', 'Åbent hele døgnet' ),
		'de' => array( 'Geschlossen', '24 Stunden geöffnet' ),
		'el' => array( 'Κλειστά', 'Ανοιχτά όλο το 24ωρο' ),
		'es' => array( 'Cerrado', 'Abierto 24 horas' ),
		'et' => array( 'Suletud', 'Avatud ööpäevaringselt' ),
		'fi' => array( 'Suljettu', 'Avoinna ympäri vuorokauden' ),
		'fr' => array( 'Fermé', 'Ouvert 24h/24' ),
		'hr' => array( 'Zatvoreno', 'Otvoreno 0-24' ),
		'hu' => array( 'Zárva', 'Éjjel-nappal nyitva' ),
		'it' => array( 'Chiuso', 'Aperto 24 ore su 24' ),
		'lt' => array( 'Uždaryta', 'Dirba visą parą' ),
		'lv' => array( 'Slēgts', 'Atvērts visu diennakti' ),
		'nb' => array( 'Stengt', 'Døgnåpent' ),
		'nl' => array( 'Gesloten', '24 uur geopend' ),
		'pl' => array( 'Nieczynne', 'Czynne całą dobę' ),
		'pt' => array( 'Fechado', 'Aberto 24 horas' ),
		'ro' => array( 'Închis', 'Deschis nonstop' ),
		'ru' => array( 'Закрыто', 'Круглосуточно' ),
		'sk' => array( 'Zatvorené', 'Otvorené nonstop' ),
		'sl' => array( 'Zaprto', 'Odprto 24 ur' ),
		'sv' => array( 'Stängt', 'Öppet dygnet runt' ),
		'tr' => array( 'Kapalı', '24 saat açık' ),
		'uk' => array( 'Зачинено', 'Цілодобово' ),
	);
	$here  = strtolower( substr( get_locale(), 0, 2 ) );
	$here  = 'nn' === $here ? 'nb' : $here;
	$text  = isset( $words[ $here ] ) ? $words[ $here ] : $words['en'];

	/**
	 * Filters a word of the block with hours and contacts.
	 *
	 * @param string $word  Word.
	 * @param string $which closed or always.
	 */
	return (string) apply_filters( 'openplug_seo_business_word', $text[ 'always' === $which ? 1 : 0 ], $which );
}

/**
 * Hours as visitors read them, in the format of the site.
 *
 * @param array[] $times Hours of a day.
 * @return string
 */
function told_times( array $times ) {
	if ( ! $times ) {
		return business_word( 'closed' );
	}
	if ( array( array( '00:00', '23:59' ) ) === $times ) {
		return business_word( 'always' );
	}
	$told = static function ( $time ) {
		return date_i18n( get_option( 'time_format' ), strtotime( '1970-01-01 ' . $time . ' UTC' ) );
	};
	return implode( ', ', array_map( static function ( $both ) use ( $told ) { return $told( $both[0] ) . ' – ' . $told( $both[1] ); }, $times ) );
}

/**
 * Hours and contacts as visitors see them.
 *
 * @param array $show hours, days and contacts: whether to show each.
 * @return string HTML. Empty when there is nothing to say.
 */
function business_html( array $show ) {
	global $wp_locale;
	$html = '';
	if ( ! empty( $show['contacts'] ) ) {
		$get     = array( settings(), 'get' );
		$lines   = array( '<strong>' . esc_html( owner_name() ) . '</strong>' );
		$city    = trim( $get( 'postcode' ) . ' ' . $get( 'city' ) . ( $get( 'region' ) ? ' (' . $get( 'region' ) . ')' : '' ) );
		$address = array_filter( array( esc_html( $get( 'street' ) ), esc_html( $city ) ), 'strlen' );
		$map     = $address && 'LocalBusiness' === $get( 'entity' ) ? $get( 'map' ) : '';
		if ( $address ) {
			$lines[] = $map ? '<a href="' . esc_url( $map ) . '">' . implode( '<br>', $address ) . '</a>' : implode( '<br>', $address );
		}
		if ( $get( 'phone' ) ) {
			$lines[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $get( 'phone' ) ), array( 'tel' ) ) . '">' . esc_html( $get( 'phone' ) ) . '</a>';
		}
		if ( $get( 'email' ) ) {
			$lines[] = '<a href="' . esc_url( 'mailto:' . $get( 'email' ), array( 'mailto' ) ) . '">' . antispambot( esc_html( $get( 'email' ) ) ) . '</a>';
		}
		$html .= count( $lines ) > 1 ? '<address>' . implode( '<br>', $lines ) . '</address>' : '';
	}
	$week = week();
	if ( $week && ! empty( $show['hours'] ) ) {
		$html .= '<table class="openplug-business-hours"><tbody>';
		$first = (int) get_option( 'start_of_week' );
		for ( $place = 0; $place < 7; $place++ ) {
			$day   = ( $first + $place ) % 7; // For WordPress, Sunday is 0.
			$html .= '<tr><th scope="row">' . esc_html( $wp_locale->get_weekday( $day ) ) . '</th><td>' . esc_html( told_times( $week[ $day ? $day : 7 ] ) ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
	}
	$days = ! empty( $show['days'] ) ? array_slice( coming_days(), 0, 6 ) : array();
	if ( $days ) {
		$html .= '<ul class="openplug-business-days">';
		foreach ( $days as $day ) {
			$told  = static function ( $date ) {
				return date_i18n( get_option( 'date_format' ), strtotime( $date . ' UTC' ) );
			};
			$html .= '<li>' . esc_html( $told( $day['from'] ) . ( $day['to'] !== $day['from'] ? ' – ' . $told( $day['to'] ) : '' ) . ': ' . told_times( $day['times'] ) . ( '' !== $day['name'] ? ' (' . $day['name'] . ')' : '' ) ) . '</li>';
		}
		$html .= '</ul>';
	}
	return $html;
}

/**
 * Registers the block.
 */
function register_business() {
	wp_register_script( 'openplug-seo-business', plugins_url( 'business.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), VERSION, true );
	$choice = array(
		'type'    => 'boolean',
		'default' => true,
	);
	register_block_type(
		'openplug/business',
		array(
			'api_version'           => 3,
			'title'                 => __( 'Hours and contacts', 'openplug-seo' ),
			'description'           => __( 'When you are open and how to reach you, always the same that search engines read. You write them once, in SEO, Settings.', 'openplug-seo' ),
			'category'              => 'widgets',
			'icon'                  => 'clock',
			'keywords'              => array( 'hours', 'address', 'phone', 'business' ),
			'attributes'            => array(
				'hours'    => $choice,
				'days'     => $choice,
				'contacts' => $choice,
			),
			'supports'              => array(
				'html'       => false,
				'align'      => true,
				'color'      => array( 'link' => true ),
				'typography' => array(
					'fontSize'   => true,
					'lineHeight' => true,
				),
				'spacing'    => array(
					'margin'  => true,
					'padding' => true,
				),
			),
			'editor_script_handles' => array( 'openplug-seo-business' ),
			'render_callback'       => static function ( $attributes ) {
				$html = business_html( $attributes );
				if ( '' === $html ) {
					// In the editor, who works on the page is told why there is nothing.
					return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ? '<p>' . esc_html__( 'There is nothing to show yet: write hours and contacts in SEO, Settings. Visitors see nothing here.', 'openplug-seo' ) . '</p>' : '';
				}
				return '<div ' . get_block_wrapper_attributes( array( 'class' => 'openplug-business' ) ) . '>' . $html . '</div>';
			},
		)
	);
}
