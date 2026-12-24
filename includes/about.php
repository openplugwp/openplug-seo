<?php
/**
 * What a page is about: an event, a recipe, a video or a job offer. A short form asks what search engines need to
 * show it as such, takes from the page what it can, and says what is missing. Nothing incomplete is ever printed.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * The kinds, with what each one asks.
 *
 * @return array[] By name in schema.org: label, help and fields. Each field has a label, a type (text, lines, datetime,
 *                 date, number, url, select, checkbox), need (always, or the field and the value that make it
 *                 necessary) and, where they serve, help and options.
 */
function about_kinds() {
	$promise = __( 'Google may show it in a special way. It does not promise it.', 'openplug-seo' );
	$place   = array(
		'street'   => array( __( 'Street and number', 'openplug-seo' ), 'text' ),
		'postcode' => array( __( 'Postcode', 'openplug-seo' ), 'text' ),
		'region'   => array( __( 'Region or state', 'openplug-seo' ), 'text' ),
	);
	$kinds   = array(
		'Event'       => array(
			'label'  => __( 'An event', 'openplug-seo' ),
			'help'   => $promise . ' ' . __( 'The name is the title of the page.', 'openplug-seo' ),
			'fields' => array(
				'start'    => array( __( 'Starts', 'openplug-seo' ), 'datetime', 'need' => true ),
				'end'      => array( __( 'Ends', 'openplug-seo' ), 'datetime' ),
				'where'    => array(
					__( 'Where', 'openplug-seo' ),
					'select',
					'options' => array(
						''       => __( 'In a place', 'openplug-seo' ),
						'online' => __( 'Online', 'openplug-seo' ),
						'both'   => __( 'In a place and online', 'openplug-seo' ),
					),
					'help'    => __( 'Google shows only the events people can go to.', 'openplug-seo' ),
				),
				'place'    => array( __( 'Name of the place', 'openplug-seo' ), 'text', 'need' => array( 'where', array( '', 'both' ) ) ),
				'street'   => $place['street'],
				'postcode' => $place['postcode'],
				'city'     => array( __( 'City', 'openplug-seo' ), 'text', 'need' => array( 'where', array( '', 'both' ) ) ),
				'region'   => $place['region'],
				'country'  => array( __( 'Country', 'openplug-seo' ), 'country' ),
				'online'   => array( __( 'Address to follow it online', 'openplug-seo' ), 'url', 'need' => array( 'where', array( 'online', 'both' ) ) ),
				'state'    => array(
					__( 'How it stands', 'openplug-seo' ),
					'select',
					'options' => array(
						''               => __( 'As planned', 'openplug-seo' ),
						'EventPostponed' => __( 'Put off, new date to be decided', 'openplug-seo' ),
						'EventCancelled' => __( 'Cancelled', 'openplug-seo' ),
					),
				),
				'price'    => array( __( 'Price', 'openplug-seo' ), 'number', 'with' => 'currency', 'help' => __( '0 if it is free. Empty: nothing is said.', 'openplug-seo' ) ),
				'currency' => array( __( 'Currency', 'openplug-seo' ), 'currency' ),
				'tickets'  => array( __( 'Address of the tickets', 'openplug-seo' ), 'url' ),
				'who'      => array( __( 'Who performs or speaks', 'openplug-seo' ), 'text' ),
			),
		),
		'Recipe'      => array(
			'label'  => __( 'A recipe', 'openplug-seo' ),
			'help'   => $promise . ' ' . __( 'Name, picture and description are those of the page.', 'openplug-seo' ),
			'fields' => array(
				'ingredients' => array( __( 'Ingredients', 'openplug-seo' ), 'lines', 'need' => true, 'help' => __( 'One per line, with the quantity: 200 g flour.', 'openplug-seo' ) ),
				'steps'       => array( __( 'Steps', 'openplug-seo' ), 'lines', 'need' => true, 'help' => __( 'One per line. They must be on the page too.', 'openplug-seo' ) ),
				'prepare'     => array( __( 'Minutes to prepare', 'openplug-seo' ), 'number' ),
				'cook'        => array( __( 'Minutes to cook', 'openplug-seo' ), 'number' ),
				'servings'    => array( __( 'Servings', 'openplug-seo' ), 'number' ),
				'calories'    => array( __( 'Calories in a serving', 'openplug-seo' ), 'number', 'with' => 'servings' ),
				'course'      => array( __( 'Course', 'openplug-seo' ), 'text', 'help' => __( 'Such as starter, main course or dessert.', 'openplug-seo' ) ),
				'cuisine'     => array( __( 'Cuisine', 'openplug-seo' ), 'text', 'help' => __( 'Such as Italian.', 'openplug-seo' ) ),
			),
		),
		'VideoObject' => array(
			'label'  => __( 'A video', 'openplug-seo' ),
			'help'   => $promise . ' ' . __( 'For a page made for one video, which must be on it. Name, picture and description are those of the page.', 'openplug-seo' ),
			'fields' => array(
				'video'   => array( __( 'Address of the video', 'openplug-seo' ), 'url', 'need' => true, 'help' => __( 'On YouTube or Vimeo, or its file.', 'openplug-seo' ) ),
				'since'   => array( __( 'Published on', 'openplug-seo' ), 'date', 'help' => __( 'Empty: the date of the page.', 'openplug-seo' ) ),
				'minutes' => array( __( 'Length', 'openplug-seo' ), 'length', 'help' => __( 'Minutes and seconds, such as 3:25.', 'openplug-seo' ) ),
			),
		),
		'JobPosting'  => array(
			'label'  => __( 'A job offer', 'openplug-seo' ),
			'help'   => $promise . ' ' . __( 'The title of the page must be the name of the job, and its text is the description. Once the last day is over, it is no longer given to search engines.', 'openplug-seo' ),
			'fields' => array(
				'until'    => array( __( 'Last day to apply', 'openplug-seo' ), 'date' ),
				'contract' => array(
					__( 'Contract', 'openplug-seo' ),
					'select',
					'options' => array(
						''           => __( 'I don\'t say it', 'openplug-seo' ),
						'FULL_TIME'  => __( 'Full time', 'openplug-seo' ),
						'PART_TIME'  => __( 'Part time', 'openplug-seo' ),
						'TEMPORARY'  => __( 'For a limited time', 'openplug-seo' ),
						'CONTRACTOR' => __( 'Freelance', 'openplug-seo' ),
						'INTERN'     => __( 'Internship', 'openplug-seo' ),
					),
				),
				'company'  => array( __( 'Who hires', 'openplug-seo' ), 'text', 'help' => __( 'Empty: who runs the site.', 'openplug-seo' ) ),
				'remote'   => array( __( 'All the work can be done from home', 'openplug-seo' ), 'checkbox' ),
				'street'   => $place['street'],
				'postcode' => $place['postcode'],
				'city'     => array( __( 'City', 'openplug-seo' ), 'text', 'need' => array( 'remote', array( '' ) ) ),
				'region'   => $place['region'],
				'country'  => array( __( 'Country', 'openplug-seo' ), 'country', 'need' => true, 'help' => __( 'Two letters, such as IT. For work from home, where people can apply from.', 'openplug-seo' ) ),
				'from'     => array( __( 'Pay, from', 'openplug-seo' ), 'number', 'with' => 'currency' ),
				'to'       => array( __( 'Pay, up to', 'openplug-seo' ), 'number', 'with' => 'from' ),
				'currency' => array( __( 'Currency', 'openplug-seo' ), 'currency' ),
				'unit'     => array(
					__( 'Paid by', 'openplug-seo' ),
					'select',
					'options' => array(
						''      => __( 'Year', 'openplug-seo' ),
						'MONTH' => __( 'Month', 'openplug-seo' ),
						'WEEK'  => __( 'Week', 'openplug-seo' ),
						'DAY'   => __( 'Day', 'openplug-seo' ),
						'HOUR'  => __( 'Hour', 'openplug-seo' ),
					),
				),
			),
		),
	);
	foreach ( $kinds as $kind => $about ) {
		foreach ( $about['fields'] as $name => $field ) {
			$kinds[ $kind ]['fields'][ $name ] = array(
				'label'   => $field[0],
				'type'    => $field[1],
				'need'    => isset( $field['need'] ) ? $field['need'] : false,
				'with'    => isset( $field['with'] ) ? $field['with'] : '', // Without this other one it is not told.
				'help'    => isset( $field['help'] ) ? $field['help'] : ( 'country' === $field[1] ? __( 'Two letters, such as IT or US.', 'openplug-seo' ) : ( 'currency' === $field[1] ? __( 'Three letters, such as EUR or USD.', 'openplug-seo' ) : '' ) ),
				'options' => isset( $field['options'] ) ? $field['options'] : array(),
			);
		}
	}
	return $kinds;
}

/**
 * Cleans what a page is about.
 *
 * @param mixed $input As saved (JSON), or type and fields. The fields can be under the name of their kind, as the form sends them.
 * @return string JSON, or empty when it is an ordinary page.
 */
function clean_about( $input ) {
	$input = is_string( $input ) ? json_decode( $input, true ) : $input;
	$kinds = about_kinds();
	$type  = is_array( $input ) && isset( $input['type'] ) && is_string( $input['type'] ) ? $input['type'] : '';
	if ( ! isset( $kinds[ $type ] ) ) {
		return '';
	}
	$given = isset( $input[ $type ] ) && is_array( $input[ $type ] ) ? $input[ $type ] : $input;
	$clean = array( 'type' => $type );
	foreach ( $kinds[ $type ]['fields'] as $name => $field ) {
		$value = isset( $given[ $name ] ) ? clean_answer( $field, $given[ $name ] ) : '';
		if ( '' !== $value && array() !== $value ) {
			$clean[ $name ] = $value;
		}
	}
	return (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/**
 * Cleans one answer. What makes no sense becomes empty, and is then asked for again.
 *
 * @param array $field From about_kinds().
 * @param mixed $value Value.
 * @return string|string[]
 */
function clean_answer( array $field, $value ) {
	if ( 'lines' === $field['type'] ) {
		$lines = is_array( $value ) ? array_filter( $value, 'is_scalar' ) : preg_split( '/\R/u', is_scalar( $value ) ? (string) $value : '' );
		return array_values( array_filter( array_map( __NAMESPACE__ . '\\clean_text', array_slice( (array) $lines, 0, 200 ) ), 'strlen' ) );
	}
	if ( 'checkbox' === $field['type'] ) {
		return $value && 'false' !== $value ? '1' : '';
	}
	$text = is_scalar( $value ) ? clean_text( (string) $value ) : '';
	switch ( $field['type'] ) {
		case 'select':
			return isset( $field['options'][ $text ] ) ? $text : '';
		case 'number':
			$text = str_replace( ',', '.', $text );
			return is_numeric( $text ) && $text >= 0 ? (string) (float) $text : '';
		case 'url':
			return absolute( esc_url_raw( $text ) );
		case 'country':
			return preg_match( '/^[a-z]{2}$/i', $text ) ? strtoupper( $text ) : '';
		case 'currency':
			return preg_match( '/^[a-z]{3}$/i', $text ) ? strtoupper( $text ) : '';
		case 'length':
			return preg_match( '/^(?:\d{1,2}:)?\d{1,3}:\d{2}$/', $text ) ? $text : '';
		case 'date':
			return preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $text, $at ) && checkdate( (int) $at[2], (int) $at[3], (int) $at[1] ) ? substr( $text, 0, 10 ) : '';
		case 'datetime':
			return preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[T ]([01]\d|2[0-3]):([0-5]\d))?/', $text, $at ) && checkdate( (int) $at[2], (int) $at[3], (int) $at[1] ) ? str_replace( ' ', 'T', $at[0] ) : '';
	}
	return $text;
}

/**
 * What a post is about.
 *
 * @param int $id Post ID.
 * @return array type and fields. Empty for an ordinary page.
 */
function about_of( $id ) {
	$saved = json_decode( (string) get_post_meta( $id, META . 'about', true ), true );
	return is_array( $saved ) && isset( $saved['type'] ) ? $saved : array();
}

/**
 * What is still missing, before search engines can be told.
 *
 * @param \WP_Post $post  Post.
 * @param array    $about From about_of().
 * @return string[] Names of the fields, by key.
 */
function about_missing( $post, array $about ) {
	$kinds = about_kinds();
	if ( ! $about || ! isset( $kinds[ $about['type'] ] ) ) {
		return array();
	}
	$missing = array();
	foreach ( $kinds[ $about['type'] ]['fields'] as $name => $field ) {
		$need = $field['need'];
		if ( is_array( $need ) ) {
			$need = in_array( isset( $about[ $need[0] ] ) ? $about[ $need[0] ] : '', $need[1], true );
		}
		if ( $need && empty( $about[ $name ] ) ) {
			$missing[ $name ] = $field['label'];
		}
	}
	if ( in_array( $about['type'], array( 'Recipe', 'VideoObject' ), true ) && ! about_picture( $post ) ) {
		$missing['picture'] = __( 'A featured image, or a social image', 'openplug-seo' );
	}
	if ( 'JobPosting' === $about['type'] && '' === trim( wp_strip_all_tags( post_text( $post ) ) ) ) {
		$missing['text'] = __( 'The description of the job, in the text of the page', 'openplug-seo' );
	}
	if ( 'Event' === $about['type'] && ! empty( $about['end'] ) && ! empty( $about['start'] ) && $about['end'] < $about['start'] ) {
		$missing['end'] = __( 'An end that comes after the start', 'openplug-seo' );
	}
	return $missing;
}

/**
 * What search engines are not told, because it makes no sense without something else: a price without its currency.
 *
 * @param array $about From about_of().
 * @return string[] Such as "Price (Currency)".
 */
function about_untold( array $about ) {
	$kinds  = about_kinds();
	$fields = $about && isset( $kinds[ $about['type'] ] ) ? $kinds[ $about['type'] ]['fields'] : array();
	$untold = array();
	foreach ( $fields as $name => $field ) {
		if ( '' !== $field['with'] && ! empty( $about[ $name ] ) && empty( $about[ $field['with'] ] ) ) {
			$untold[ $name ] = $field['label'] . ' (' . $fields[ $field['with'] ]['label'] . ')';
		}
	}
	return $untold;
}

/**
 * The picture of a post, for what it is about.
 *
 * @param \WP_Post $post Post.
 * @return string Address, or empty.
 */
function about_picture( $post ) {
	$own = (string) get_post_meta( $post->ID, META . 'image', true );
	return '' !== $own ? $own : (string) get_the_post_thumbnail_url( $post, 'full' );
}

/**
 * How a page stands, in words.
 *
 * @param \WP_Post $post  Post.
 * @param array    $about From about_of().
 * @return string Empty for an ordinary page.
 */
function about_words( $post, array $about ) {
	if ( ! $about ) {
		return '';
	}
	$missing = about_missing( $post, $about );
	if ( $missing ) {
		/* translators: %s: names of fields. */
		return sprintf( __( 'Still missing: %s. Until then, search engines are not told.', 'openplug-seo' ), implode( ', ', $missing ) );
	}
	if ( 'JobPosting' === $about['type'] && ! empty( $about['until'] ) && $about['until'] < wp_date( 'Y-m-d' ) ) {
		return __( 'The last day to apply is over: search engines are no longer told.', 'openplug-seo' );
	}
	$untold = about_untold( $about );
	/* translators: %s: names of fields, each with the one that is missing: Price (Currency). */
	return $untold ? sprintf( __( 'Complete, but this is left out until you write what is in brackets: %s.', 'openplug-seo' ), implode( ', ', $untold ) ) : __( 'Complete.', 'openplug-seo' );
}

/**
 * Structured data of what a page is about.
 *
 * @param \WP_Post $post        Post.
 * @param string   $url         Its address.
 * @param string   $description Its description.
 * @return array|null Null when there is nothing to say, or something is missing.
 */
function about_schema( $post, $url, $description ) {
	$about = $post instanceof \WP_Post && ! post_password_required( $post ) ? about_of( $post->ID ) : array();
	if ( ! $about || about_missing( $post, $about ) || ( 'JobPosting' === $about['type'] && ! empty( $about['until'] ) && $about['until'] < wp_date( 'Y-m-d' ) ) ) {
		return null;
	}
	$about = array_diff_key( $about, about_untold( $about ) );
	$get   = static function ( $name ) use ( $about ) {
		return isset( $about[ $name ] ) ? $about[ $name ] : '';
	};
	$when = static function ( $time ) {
		// With the hours of the site. A date alone stays a date.
		return strlen( $time ) > 10 ? ( new \DateTimeImmutable( $time, wp_timezone() ) )->format( 'c' ) : $time;
	};
	$long = static function ( $minutes ) {
		return '' !== $minutes && (float) $minutes > 0 ? 'PT' . (int) round( (float) $minutes ) . 'M' : null;
	};
	$address = clean(
		array(
			'streetAddress'   => $get( 'street' ),
			'postalCode'      => $get( 'postcode' ),
			'addressLocality' => $get( 'city' ),
			'addressRegion'   => $get( 'region' ),
			'addressCountry'  => $get( 'country' ),
		)
	);
	$address = $address ? array( '@type' => 'PostalAddress' ) + $address : null;
	$picture = about_picture( $post );
	$usual   = array(
		'@type'            => $about['type'],
		'@id'              => $url . '#about',
		'name'             => plain_title(),
		'description'      => $description,
		'image'            => $picture,
		'mainEntityOfPage' => array( '@id' => $url ),
	);
	switch ( $about['type'] ) {
		case 'Event':
			$modes  = array(
				''       => 'OfflineEventAttendanceMode',
				'online' => 'OnlineEventAttendanceMode',
				'both'   => 'MixedEventAttendanceMode',
			);
			$places = array();
			if ( 'online' !== $get( 'where' ) ) {
				$places[] = array(
					'@type'   => 'Place',
					'name'    => $get( 'place' ),
					'address' => $address,
				);
			}
			if ( '' !== $get( 'where' ) ) {
				$places[] = array(
					'@type' => 'VirtualLocation',
					'url'   => $get( 'online' ),
				);
			}
			$item = $usual + array(
				'startDate'           => $when( $get( 'start' ) ),
				'endDate'             => $get( 'end' ) ? $when( $get( 'end' ) ) : null,
				'eventStatus'         => 'https://schema.org/' . ( $get( 'state' ) ? $get( 'state' ) : 'EventScheduled' ),
				'eventAttendanceMode' => 'https://schema.org/' . $modes[ $get( 'where' ) ],
				'location'            => 1 === count( $places ) ? $places[0] : $places,
				'performer'           => '' !== $get( 'who' ) ? array(
					'@type' => 'PerformingGroup',
					'name'  => $get( 'who' ),
				) : null,
				'organizer'           => array( '@id' => home_url( '/' ) . '#owner' ),
				'offers'              => '' !== $get( 'price' ) ? clean(
					array(
						'@type'         => 'Offer',
						'price'         => $get( 'price' ),
						'priceCurrency' => $get( 'currency' ) ? $get( 'currency' ) : 'EUR', // Without one it is free.
						'url'           => $get( 'tickets' ) ? $get( 'tickets' ) : $url,
						'availability'  => 'https://schema.org/InStock',
					)
				) : null,
			);
			break;
		case 'Recipe':
			$steps = array();
			foreach ( $get( 'steps' ) as $step ) {
				$steps[] = array(
					'@type' => 'HowToStep',
					'text'  => $step,
				);
			}
			$item = $usual + array(
				'author'             => array(
					'@type' => 'Person',
					'name'  => get_the_author_meta( 'display_name', $post->post_author ),
				),
				'datePublished'      => get_the_date( 'c', $post ),
				'prepTime'           => $long( $get( 'prepare' ) ),
				'cookTime'           => $long( $get( 'cook' ) ),
				'totalTime'          => $long( '' !== $get( 'prepare' ) && '' !== $get( 'cook' ) ? $get( 'prepare' ) + $get( 'cook' ) : '' ),
				'recipeYield'        => $get( 'servings' ),
				'nutrition'          => '' !== $get( 'calories' ) ? array(
					'@type'    => 'NutritionInformation',
					'calories' => $get( 'calories' ) . ' calories',
				) : null,
				'recipeCategory'     => $get( 'course' ),
				'recipeCuisine'      => $get( 'cuisine' ),
				'recipeIngredient'   => $get( 'ingredients' ),
				'recipeInstructions' => $steps,
			);
			break;
		case 'VideoObject':
			$parts = array_map( 'intval', array_reverse( explode( ':', $get( 'minutes' ) ) ) );
			$total = '' !== $get( 'minutes' ) ? $parts[0] + 60 * $parts[1] + 3600 * ( isset( $parts[2] ) ? $parts[2] : 0 ) : 0;
			$file  = (bool) preg_match( '/\.(?:mp4|webm|ogv|mov|m4v)(?:$|\?)/i', $get( 'video' ) );
			$item  = array( 'image' => null ) + $usual + array(
				'thumbnailUrl' => $picture,
				'uploadDate'   => $get( 'since' ) ? $when( $get( 'since' ) . 'T00:00' ) : get_the_date( 'c', $post ),
				'duration'     => $total ? 'PT' . $total . 'S' : null,
				'contentUrl'   => $file ? $get( 'video' ) : null,
				'embedUrl'     => $file ? null : player_address( $get( 'video' ) ),
			);
			break;
		default:
			$remote = '' !== $get( 'remote' );
			$text   = wp_kses(
				post_text( $post ),
				array_fill_keys( array( 'p', 'br', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'strong', 'em' ), array() )
			);
			$item   = array(
				'name'        => null,
				'image'       => null,
				'title'       => plain_title(),
				'description' => trim( preg_replace( '/\s+/u', ' ', $text ) ),
			) + $usual + array(
				'datePosted'                    => get_the_date( 'Y-m-d', $post ),
				'validThrough'                  => $get( 'until' ) ? $when( $get( 'until' ) . 'T23:59' ) : null,
				'employmentType'                => $get( 'contract' ),
				'hiringOrganization'            => array(
					'@type' => 'Organization',
					'name'  => '' !== $get( 'company' ) ? $get( 'company' ) : owner_name(),
				) + ( '' === $get( 'company' ) ? clean(
					array(
						'sameAs' => home_url( '/' ),
						'logo'   => settings()->get( 'logo' ),
					)
				) : array() ),
				'jobLocationType'               => $remote ? 'TELECOMMUTE' : null,
				'applicantLocationRequirements' => $remote ? array(
					'@type' => 'Country',
					'name'  => $get( 'country' ),
				) : null,
				'jobLocation'                   => $get( 'city' ) ? array(
					'@type'   => 'Place',
					'address' => $address,
				) : null,
				'baseSalary'                    => $get( 'from' ) && $get( 'currency' ) ? array(
					'@type'    => 'MonetaryAmount',
					'currency' => $get( 'currency' ),
					'value'    => array(
						'@type'    => 'QuantitativeValue',
						'unitText' => $get( 'unit' ) ? $get( 'unit' ) : 'YEAR',
					) + ( $get( 'to' ) ? array(
						'minValue' => (float) $get( 'from' ),
						'maxValue' => (float) $get( 'to' ),
					) : array( 'value' => (float) $get( 'from' ) ) ),
				) : null,
			);
	}
	return clean( $item );
}

/**
 * Address of the player of a video, from the address of its page.
 *
 * @param string $url Address.
 * @return string Empty when it is a page and not a player: search engines want only the player.
 */
function player_address( $url ) {
	if ( preg_match( '~^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{6,})~i', $url, $found ) ) {
		return 'https://www.youtube.com/embed/' . $found[1];
	}
	if ( preg_match( '~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $url, $found ) ) {
		return 'https://player.vimeo.com/video/' . $found[1];
	}
	return preg_match( '~embed|player|iframe~i', $url ) ? $url : '';
}

/**
 * Prints the form, in the classic editor.
 *
 * @param \WP_Post $post Post.
 */
function render_about( $post ) {
	$about = about_of( $post->ID );
	$type  = $about ? $about['type'] : '';
	$kinds = about_kinds();
	echo '<p><label for="openplug-seo-about">' . esc_html__( 'This page is about', 'openplug-seo' ) . '</label> <select id="openplug-seo-about" name="openplug_seo[about][type]"><option value="">' . esc_html__( 'Nothing special: a page like the others', 'openplug-seo' ) . '</option>';
	foreach ( $kinds as $kind => $what ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $kind ), selected( $kind, $type, false ), esc_html( $what['label'] ) );
	}
	echo '</select></p>';
	if ( $about ) {
		echo '<p><strong>' . esc_html( about_words( $post, $about ) ) . '</strong></p>';
	}
	foreach ( $kinds as $kind => $what ) {
		echo '<fieldset class="openplug-seo-about" data-about="' . esc_attr( $kind ) . '"><legend><strong>' . esc_html( $what['label'] ) . '</strong></legend><p class="description">' . esc_html( $what['help'] ) . '</p><table class="form-table" role="presentation">';
		foreach ( $what['fields'] as $name => $field ) {
			$id    = 'openplug-seo-about-' . strtolower( $kind ) . '-' . $name;
			$named = 'openplug_seo[about][' . $kind . '][' . $name . ']';
			$value = $kind === $type && isset( $about[ $name ] ) ? $about[ $name ] : '';
			$aria  = '' !== $field['help'] ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
			$label = $field['label'] . ( $field['need'] ? ' *' : '' );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is built from an escaped part above.
			if ( 'lines' === $field['type'] ) {
				printf( '<textarea id="%s" name="%s" rows="6" class="large-text"%s>%s</textarea>', esc_attr( $id ), esc_attr( $named ), $aria, esc_textarea( implode( "\n", (array) $value ) ) );
			} elseif ( 'select' === $field['type'] ) {
				printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $named ), $aria );
				foreach ( $field['options'] as $option => $text ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( (string) $option, $value, false ), esc_html( $text ) );
				}
				echo '</select>';
			} elseif ( 'checkbox' === $field['type'] ) {
				printf( '<input type="checkbox" id="%s" name="%s" value="1"%s%s>', esc_attr( $id ), esc_attr( $named ), checked( '1', $value, false ), $aria );
			} else {
				$types = array(
					'datetime' => 'datetime-local',
					'date'     => 'date',
					'url'      => 'url',
					'number'   => 'number',
				);
				// A field for date and hour shows nothing if the hour is not there.
				$value = 'datetime' === $field['type'] && 10 === strlen( $value ) ? $value . 'T00:00' : $value;
				printf( '<input type="%s" id="%s" name="%s" value="%s"%s class="regular-text"%s>', esc_attr( isset( $types[ $field['type'] ] ) ? $types[ $field['type'] ] : 'text' ), esc_attr( $id ), esc_attr( $named ), esc_attr( $value ), 'number' === $field['type'] ? ' min="0" step="any"' : '', $aria );
			}
			// phpcs:enable
			echo '' !== $field['help'] ? '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $field['help'] ) . '</p>' : '';
			echo '</td></tr>';
		}
		echo '</table></fieldset>';
	}
}
