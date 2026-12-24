<?php
/**
 * Copies texts and settings written with another SEO plugin.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * The plugins whose texts and settings can be copied.
 *
 * @return array[] By ID: name, the constant that says it is active, its files, its option, and the keys of its texts.
 */
function others() {
	return array(
		'yoast'     => array(
			'name'     => 'Yoast SEO',
			'constant' => 'WPSEO_VERSION',
			'files'    => array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ),
			'option'   => 'wpseo_titles',
			'fields'   => array(
				'title'              => '_yoast_wpseo_title',
				'description'        => '_yoast_wpseo_metadesc',
				'social_title'       => '_yoast_wpseo_opengraph-title',
				'social_description' => '_yoast_wpseo_opengraph-description',
				'image'              => '_yoast_wpseo_opengraph-image',
				'canonical'          => '_yoast_wpseo_canonical',
				'noindex'            => '_yoast_wpseo_meta-robots-noindex',
				'main_category'      => '_yoast_wpseo_primary_category',
				'words'              => '_yoast_wpseo_focuskw',
			),
		),
		'rankmath'  => array(
			'name'     => 'Rank Math',
			'constant' => 'RANK_MATH_VERSION',
			'files'    => array( 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ),
			'option'   => 'rank-math-options-titles',
			'fields'   => array(
				'title'              => 'rank_math_title',
				'description'        => 'rank_math_description',
				'social_title'       => 'rank_math_facebook_title',
				'social_description' => 'rank_math_facebook_description',
				'image'              => 'rank_math_facebook_image',
				'canonical'          => 'rank_math_canonical_url',
				'noindex'            => 'rank_math_robots',
				'main_category'      => 'rank_math_primary_category',
				'words'              => 'rank_math_focus_keyword',
			),
		),
		'aioseo'    => array(
			'name'     => 'All in One SEO',
			'constant' => 'AIOSEO_VERSION',
			'files'    => array( 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ),
			'option'   => 'aioseo_options',
			'fields'   => array(), // It has a table of its own.
		),
		'seopress'  => array(
			'name'     => 'SEOPress',
			'constant' => 'SEOPRESS_VERSION',
			'files'    => array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ),
			'option'   => 'seopress_titles_option_name',
			'fields'   => array(
				'title'              => '_seopress_titles_title',
				'description'        => '_seopress_titles_desc',
				'social_title'       => '_seopress_social_fb_title',
				'social_description' => '_seopress_social_fb_desc',
				'image'              => '_seopress_social_fb_img',
				'canonical'          => '_seopress_robots_canonical',
				'noindex'            => '_seopress_robots_index',
				'main_category'      => '_seopress_robots_primary_cat',
				'words'              => '_seopress_analysis_target_kw',
			),
		),
		'framework' => array(
			'name'     => 'The SEO Framework',
			'constant' => 'THE_SEO_FRAMEWORK_VERSION',
			'files'    => array( 'autodescription/autodescription.php' ),
			'option'   => 'autodescription-site-settings',
			'fields'   => array(
				'title'              => '_genesis_title',
				'description'        => '_genesis_description',
				'social_title'       => '_open_graph_title',
				'social_description' => '_open_graph_description',
				'image'              => '_social_image_url',
				'canonical'          => '_genesis_canonical_uri',
				'noindex'            => '_genesis_noindex',
			),
		),
		'slim'      => array(
			'name'     => 'Slim SEO',
			'constant' => 'SLIM_SEO_VER',
			'files'    => array( 'slim-seo/slim-seo.php', 'slim-seo-pro/slim-seo-pro.php' ),
			'option'   => 'slim_seo',
			'fields'   => array(),
		),
	);
}

/**
 * All the fields of a page in one value: by the key it is saved with.
 *
 * @param string $plugin ID, as in others().
 * @return array[] Key => our name => theirs.
 */
function bundles( $plugin ) {
	$all = array(
		'slim'      => array(
			'slim_seo' => array(
				'title'              => 'title',
				'description'        => 'description',
				'social_title'       => 'facebook_title',
				'social_description' => 'facebook_description',
				'image'              => 'facebook_image',
				'canonical'          => 'canonical',
				'noindex'            => 'noindex',
			),
		),
		'framework' => array(
			'autodescription-term-settings' => array(
				'title'              => 'doctitle',
				'description'        => 'description',
				'social_title'       => 'og_title',
				'social_description' => 'og_description',
				'image'              => 'social_image_url',
				'canonical'          => 'canonical',
				'noindex'            => 'noindex',
			),
		),
	);
	return isset( $all[ $plugin ] ) ? $all[ $plugin ] : array();
}

/**
 * Turns %%title%%, %title%, {{ post.title }} and #post_title into {title}.
 *
 * @param string $text   Text with their placeholders.
 * @param bool   $hashes Whether the placeholders start with #. Elsewhere that is a hashtag.
 * @param array  $lost   Those that have no equal here are added to it.
 * @return string
 */
function convert_placeholders( $text, $hashes = false, array &$lost = array() ) {
	$groups = array(
		'title'      => array( 'title', 'post_title', 'post.title', 'term', 'term_title', 'term.name', '_category_title', 'category_title', 'tag_title', 'taxonomy_title', 'archive_title', 'pt_plural', 'cpt_plural', 'post_type.plural', 'post_type.labels.plural' ),
		'site'       => array( 'sitename', 'sitetitle', 'site_title', 'site.title', 'blog_title' ),
		'tagline'    => array( 'sitedesc', 'tagline', 'site_description', 'site.description' ),
		'sep'        => array( 'sep', 'separator_sa' ),
		'excerpt'    => array( 'excerpt', 'excerpt_only', 'post_excerpt', 'post_excerpt_only', 'post.excerpt', 'post.auto_description', 'post_content', 'post.content', 'term_description', 'category_description', '_category_description', 'tag_description', 'taxonomy_description', 'term.description', 'term.auto_description', 'user_description', 'author_bio', 'author.description' ),
		'category'   => array( 'primary_category', 'category', 'post_category' ),
		'categories' => array( 'categories', 'post.categories' ),
		'author'     => array( 'name', 'post_author', 'author_name', 'author.display_name' ),
		'date'       => array( 'date', 'post_date', 'post.date' ),
		'year'       => array( 'currentyear', 'current_year', 'current.year' ),
	);
	$names  = array();
	foreach ( $groups as $ours => $theirs ) {
		$names += array_fill_keys( $theirs, '{' . $ours . '}' );
	}
	// Those that have no equal here. With a # the names must be known: any other may be a hashtag.
	$others = array( 'alt_tag', 'archive_date', 'attachment_caption', 'attachment_description', 'author_first_name', 'author_last_name', 'author_link', 'author_link_alt', 'author_url', 'blog_link', 'category_link', 'category_link_alt', 'current_date', 'current_day', 'current_month', 'featured_image', 'featured_image_url', 'page_number', 'parent_title', 'permalink', 'post_day', 'post_link', 'post_link_alt', 'post_modified_date', 'post_month', 'post_year', 'search_term', 'site_link', 'site_link_alt', 'tax_parent_name' );
	$text   = preg_replace_callback(
		$hashes ? '/#(?:(?:custom_field|tax_name)-[\w-]+|([a-z_]+))/' : '/%%([\w-]+)(?:\([^)]*\))?%%|%([a-z_]+)(?:\([^)]*\))?%|\{\{\s*([\w.-]*)[^{}]*\}\}/',
		function ( $found ) use ( $names, $others, $hashes, &$lost ) {
			$name = count( $found ) > 1 ? end( $found ) : '';
			if ( '%%category%%' === $found[0] ) {
				return '{categories}'; // The same word means all of them in one plugin, and the first one in another.
			}
			if ( isset( $names[ $name ] ) ) {
				return $names[ $name ];
			}
			if ( $hashes && '' !== $name && ! in_array( $name, $others, true ) ) {
				return $found[0];
			}
			// The number of the page is added by itself.
			if ( ! in_array( $name, array( 'page', 'pagenumber', 'pagetotal', 'page_number', 'current_pagination', 'paged' ), true ) ) {
				$lost[] = $found[0];
			}
			return '';
		},
		(string) $text
	);
	// Page numbers are added by themselves: without theirs, two separators could be left in a row.
	$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
	return preg_replace( '/^(?:\{sep\} )+|(?: \{sep\})+$|(?: \{sep\})+(?= \{sep\} )/', '', $text );
}

/**
 * Whether a value of another plugin asks to hide the page: 1, yes, noindex, or a list with noindex.
 *
 * @param mixed $value Their value.
 * @return bool
 */
function says_noindex( $value ) {
	$value = is_array( $value ) ? $value : array( $value );
	return (bool) array_intersect( array( '1', 'yes', 'noindex' ), array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
}

/**
 * Whether a value of another plugin asks to show the page even if its kind is hidden: 2, -1, index, or a list
 * that says other things and not noindex.
 *
 * @param mixed $value Their value.
 * @return bool
 */
function says_shown( $value ) {
	return is_array( $value ) ? $value && ! says_noindex( $value ) : is_scalar( $value ) && in_array( (string) $value, array( '2', '-1', 'index' ), true );
}

/**
 * Whether a post or term is of a kind hidden both here and in the other plugin. Only then it matters that it was
 * shown on purpose: where the kind is hidden by a choice made in OPSeo, that choice stays.
 *
 * @param string $kind   post or term.
 * @param int    $id     Its ID.
 * @param string $plugin ID, as in others().
 * @return bool
 */
function hidden_in_both( $kind, $id, $plugin ) {
	static $theirs = array();
	if ( ! isset( $theirs[ $plugin ] ) ) {
		$theirs[ $plugin ] = isset( others()[ $plugin ] ) ? their_settings( $plugin ) : array();
	}
	$name   = 'post' === $kind ? 'noindex_types' : 'noindex_taxes';
	$both   = array_intersect( (array) settings()->get( $name ), isset( $theirs[ $plugin ][ $name ] ) ? $theirs[ $plugin ][ $name ] : array() );
	$object = 'post' === $kind ? get_post( $id ) : get_term( $id );
	if ( 'post' === $kind ) {
		return $object && ( in_array( $object->post_type, $both, true ) || ( shop_page() === (int) $id && in_array( 'product', $both, true ) ) );
	}
	return $object instanceof \WP_Term && in_array( $object->taxonomy, $both, true );
}

/**
 * Saves the fields found for a post or a term. Never replaces one that is already filled in.
 *
 * @param string $kind   post or term.
 * @param int    $id     Its ID.
 * @param array  $values Field => their value.
 * @param bool   $hashes See convert_placeholders().
 * @param array  $lost   What could not be copied whole is added to it: kind, ID, field, their text, ours.
 * @param string $plugin ID of the plugin they come from, as in others().
 * @return int Fields saved.
 */
function keep( $kind, $id, array $values, $hashes = false, array &$lost = array(), $plugin = '' ) {
	$done = 0;
	foreach ( $values as $key => $value ) {
		$theirs  = $value;
		$missing = array();
		if ( 'noindex' === $key ) {
			$value = says_noindex( $value ) ? '1' : ( says_shown( $value ) && hidden_in_both( $kind, $id, $plugin ) ? SHOWN : '' );
		} elseif ( 'main_category' === $key ) {
			$value = 'post' === $kind && is_scalar( $value ) && get_term( absint( $value ) ) instanceof \WP_Term ? (string) absint( $value ) : '';
		} elseif ( ! is_string( $value ) ) {
			continue;
		} elseif ( 'words' === $key ) {
			$value = 'post' === $kind ? clean_text( strtok( $value, ',' ) ) : ''; // The first one is the one that counts.
		} elseif ( 'image' === $key || 'canonical' === $key ) {
			$value = absolute( esc_url_raw( trim( $value ) ) );
		} else {
			$value = clean_text( convert_placeholders( $value, $hashes, $missing ) );
		}
		if ( metadata_exists( $kind, $id, META . $key ) ) {
			continue;
		}
		if ( $missing ) {
			$lost[] = array( $kind, $id, $key, clean_text( $theirs ), $value );
		}
		if ( '' !== $value && add_metadata( $kind, $id, META . $key, wp_slash( $value ), true ) ) {
			++$done;
			$file = 'image' === $key ? attachment_url_to_postid( $value ) : 0;
			$file && add_metadata( $kind, $id, META . 'image_id', $file, true ); // For its size.
		}
	}
	return $done;
}

/**
 * Values with our names.
 *
 * @param array $theirs Their values.
 * @param array $fields Our name => theirs.
 * @return array
 */
function pick( array $theirs, array $fields ) {
	$values = array();
	foreach ( $fields as $ours => $name ) {
		if ( isset( $theirs[ $name ] ) ) {
			$values[ $ours ] = $theirs[ $name ];
		}
	}
	return $values;
}

/**
 * Settings written with another plugin, in our words.
 *
 * @param string $plugin ID, as in others().
 * @param array  $lost   Patterns that could not be copied whole are added to it: "setting", 0, its name, their text, ours.
 * @return array Values by setting; null, empty text and empty list are for what it does not say.
 */
function their_settings( $plugin, array &$lost = array() ) {
	$option = get_option( others()[ $plugin ]['option'] );
	$option = is_string( $option ) && 'aioseo' === $plugin ? json_decode( $option, true ) : $option;
	if ( ! is_array( $option ) ) {
		return array();
	}
	$text = function ( $key, $value ) use ( $plugin, &$lost ) {
		$missing = array();
		$ours    = is_string( $value ) ? clean_text( convert_placeholders( $value, 'aioseo' === $plugin, $missing ) ) : '';
		if ( $missing ) {
			$lost[] = array( 'setting', 0, $key, clean_text( $value ), $ours );
		}
		return $ours;
	};
	$ours = call_user_func( __NAMESPACE__ . '\\from_' . $plugin, $option, $text );

	// One way of cleaning for all, as in the settings page.
	foreach ( $ours as $key => $value ) {
		if ( in_array( $key, array( 'name', 'phone', 'x_account', 'street', 'city', 'region', 'postcode', 'country', 'google', 'bing', 'pinterest', 'yandex' ), true ) ) {
			$value        = is_scalar( $value ) ? (string) $value : '';
			$ours[ $key ] = sanitize_text_field( preg_match( '/content\s*=\s*["\']([^"\']+)/i', $value, $match ) ? $match[1] : $value );
		} elseif ( in_array( $key, array( 'logo', 'image' ), true ) ) {
			$ours[ $key ] = is_string( $value ) ? esc_url_raw( $value ) : '';
		} elseif ( 'profiles' === $key ) {
			$ours[ $key ] = array_values( array_unique( array_filter( array_map( 'esc_url_raw', array_filter( $value, 'is_string' ) ) ) ) );
		} elseif ( 'email' === $key ) {
			$ours[ $key ] = is_string( $value ) ? sanitize_email( $value ) : '';
		}
	}
	return $ours;
}

/**
 * A value of an array, however deep.
 *
 * @param mixed  $values Array.
 * @param string $path   Names divided by dots.
 * @return mixed Null when it is not there.
 */
function reach( $values, $path ) {
	foreach ( explode( '.', $path ) as $name ) {
		if ( ! is_array( $values ) || ! isset( $values[ $name ] ) ) {
			return null;
		}
		$values = $values[ $name ];
	}
	return $values;
}

/**
 * Settings of the first of others().
 *
 * @param array    $titles Its option.
 * @param callable $text   Turns a pattern into ours: name of the setting, their text.
 * @return array
 */
function from_yoast( array $titles, $text ) {
	$social = (array) get_option( 'wpseo_social', array() );
	$main   = (array) get_option( 'wpseo', array() );
	$person = 'person' === reach( $titles, 'company_or_person' );
	$signs  = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);
	$sign   = (string) reach( $titles, 'separator' );
	$ours   = array(
		'separator'          => isset( $signs[ $sign ] ) ? $signs[ $sign ] : html_entity_decode( '&' . $sign . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'home_title'         => $text( 'home_title', reach( $titles, 'title-home-wpseo' ) ),
		'home_description'   => $text( 'home_description', reach( $titles, 'metadesc-home-wpseo' ) ),
		'title_author'       => $text( 'title_author', reach( $titles, 'title-author-wpseo' ) ),
		'description_author' => $text( 'description_author', reach( $titles, 'metadesc-author-wpseo' ) ),
		// Archives it had turned off come back with WordPress: hidden, at least.
		'noindex_author'     => isset( $titles['noindex-author-wpseo'] ) ? (int) ( $titles['noindex-author-wpseo'] || reach( $titles, 'disable-author' ) ) : null,
		'noindex_date'       => isset( $titles['noindex-archive-wpseo'] ) ? (int) ( $titles['noindex-archive-wpseo'] || reach( $titles, 'disable-date' ) ) : null,
		'noindex_types'      => array(),
		'noindex_taxes'      => defaults()['noindex_taxes'],
		'name'               => $person ? '' : reach( $titles, 'company_name' ),
		'logo'               => reach( $titles, $person ? 'person_logo' : 'company_logo' ),
		'entity'             => $person ? 'Person' : '',
		'phone'              => reach( $titles, 'org-phone' ),
		'email'              => reach( $titles, 'org-email' ),
		'image'              => reach( $social, 'og_default_image' ),
		'x_account'          => reach( $social, 'twitter_site' ),
		'google'             => reach( $main, 'googleverify' ),
		'bing'               => reach( $main, 'msverify' ),
		'yandex'             => reach( $main, 'yandexverify' ),
		'pinterest'          => reach( $social, 'pinterestverify' ),
		'profiles'           => (array) reach( $social, 'other_social_urls' ),
	);
	if ( 'page' === get_option( 'show_on_front' ) ) {
		// A page chosen as home follows the pattern of the pages.
		$ours['home_title']       = $text( 'home_title', reach( $titles, 'title-page' ) );
		$ours['home_description'] = $text( 'home_description', reach( $titles, 'metadesc-page' ) );
	}
	foreach ( array( 'youtube_url', 'mastodon_url', 'pinterest_url', 'myspace_url', 'linkedin_url', 'instagram_url', 'wikipedia_url', 'facebook_site' ) as $name ) {
		array_unshift( $ours['profiles'], reach( $social, $name ) );
	}
	foreach ( post_types() as $type ) {
		$name = $type->name;
		foreach ( array( 'type_' => '', 'archive_' => 'ptarchive-' ) as $key => $theirs ) {
			$ours[ 'title_' . $key . $name ]       = $text( 'title_' . $key . $name, reach( $titles, 'title-' . $theirs . $name ) );
			$ours[ 'description_' . $key . $name ] = $text( 'description_' . $key . $name, reach( $titles, 'metadesc-' . $theirs . $name ) );
		}
		if ( reach( $titles, 'noindex-' . $name ) ) {
			$ours['noindex_types'][] = $name;
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$name                              = $taxonomy->name;
		$ours[ 'title_tax_' . $name ]       = $text( 'title_tax_' . $name, reach( $titles, 'title-tax-' . $name ) );
		$ours[ 'description_tax_' . $name ] = $text( 'description_tax_' . $name, reach( $titles, 'metadesc-tax-' . $name ) );
		if ( reach( $titles, 'noindex-tax-' . $name ) ) {
			$ours['noindex_taxes'][] = $name;
		}
	}
	return $ours;
}

/**
 * Settings of the second of others().
 *
 * @param array    $titles Its option.
 * @param callable $text   Turns a pattern into ours.
 * @return array
 */
function from_rankmath( array $titles, $text ) {
	$main   = (array) get_option( 'rank-math-options-general', array() );
	$hidden = function ( $key ) use ( $titles ) {
		return 'on' === reach( $titles, $key . '_custom_robots' ) && says_noindex( reach( $titles, $key . '_robots' ) );
	};
	$phones = reach( $titles, 'phone_numbers' );
	$phone  = is_array( $phones ) && $phones ? reach( reset( $phones ), 'number' ) : null;
	$ours   = array(
		'separator'          => html_entity_decode( (string) reach( $titles, 'title_separator' ), ENT_QUOTES, 'UTF-8' ),
		'home_title'         => $text( 'home_title', reach( $titles, 'homepage_title' ) ),
		'home_description'   => $text( 'home_description', reach( $titles, 'homepage_description' ) ),
		'title_author'       => $text( 'title_author', reach( $titles, 'author_archive_title' ) ),
		'description_author' => $text( 'description_author', reach( $titles, 'author_archive_description' ) ),
		'noindex_author'     => isset( $titles['author_custom_robots'] ) ? (int) ( $hidden( 'author' ) || 'on' === reach( $titles, 'disable_author_archives' ) ) : null,
		'noindex_date'       => isset( $titles['date_archive_robots'] ) ? (int) ( says_noindex( $titles['date_archive_robots'] ) || 'on' === reach( $titles, 'disable_date_archives' ) ) : null,
		'noindex_types'      => array(),
		'noindex_taxes'      => defaults()['noindex_taxes'],
		'name'               => reach( $titles, 'knowledgegraph_name' ),
		'logo'               => reach( $titles, 'knowledgegraph_logo' ),
		'entity'             => 'person' === reach( $titles, 'knowledgegraph_type' ) ? 'Person' : '',
		'phone'              => $phone ? $phone : reach( $titles, 'phone' ),
		'email'              => reach( $titles, 'email' ),
		'image'              => reach( $titles, 'open_graph_image' ),
		'x_account'          => reach( $titles, 'twitter_author_names' ),
		'google'             => reach( $main, 'google_verify' ),
		'bing'               => reach( $main, 'bing_verify' ),
		'yandex'             => reach( $main, 'yandex_verify' ),
		'pinterest'          => reach( $main, 'pinterest_verify' ),
		'profiles'           => array_merge( array( reach( $titles, 'social_url_facebook' ) ), (array) preg_split( '/\s+/', (string) reach( $titles, 'social_additional_profiles' ) ) ),
	);
	if ( 'page' === get_option( 'show_on_front' ) ) {
		// A page chosen as home follows the pattern of the pages.
		$ours['home_title']       = $text( 'home_title', reach( $titles, 'pt_page_title' ) );
		$ours['home_description'] = $text( 'home_description', reach( $titles, 'pt_page_description' ) );
	}
	foreach ( array( 'street' => 'streetAddress', 'city' => 'addressLocality', 'region' => 'addressRegion', 'postcode' => 'postalCode', 'country' => 'addressCountry' ) as $key => $name ) {
		$ours[ $key ] = reach( $titles, 'local_address.' . $name );
	}
	foreach ( post_types() as $type ) {
		$name = $type->name;
		foreach ( array( 'type_' => '', 'archive_' => '_archive' ) as $key => $theirs ) {
			$ours[ 'title_' . $key . $name ]       = $text( 'title_' . $key . $name, reach( $titles, 'pt_' . $name . $theirs . '_title' ) );
			$ours[ 'description_' . $key . $name ] = $text( 'description_' . $key . $name, reach( $titles, 'pt_' . $name . $theirs . '_description' ) );
		}
		if ( $hidden( 'pt_' . $name ) ) {
			$ours['noindex_types'][] = $name;
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$name                              = $taxonomy->name;
		$ours[ 'title_tax_' . $name ]       = $text( 'title_tax_' . $name, reach( $titles, 'tax_' . $name . '_title' ) );
		$ours[ 'description_tax_' . $name ] = $text( 'description_tax_' . $name, reach( $titles, 'tax_' . $name . '_description' ) );
		if ( $hidden( 'tax_' . $name ) ) {
			$ours['noindex_taxes'][] = $name;
		}
	}
	return $ours;
}

/**
 * Settings of the third of others().
 *
 * @param array    $all  Its option.
 * @param callable $text Turns a pattern into ours.
 * @return array
 */
function from_aioseo( array $all, $text ) {
	$more   = json_decode( (string) get_option( 'aioseo_options_dynamic' ), true );
	$look   = (array) reach( $all, 'searchAppearance' );
	$hidden = function ( $page ) {
		// It is hidden when it is not "shown", or when its own choice for search engines says so.
		return is_array( $page ) && ( ( isset( $page['show'] ) && ! $page['show'] ) || ( ! reach( $page, 'advanced.robotsMeta.default' ) && reach( $page, 'advanced.robotsMeta.noindex' ) ) );
	};
	$person = 'person' === reach( $look, 'global.schema.siteRepresents' );
	$name   = reach( $look, $person ? 'global.schema.personName' : 'global.schema.organizationName' );
	$ours   = array(
		'separator'          => html_entity_decode( (string) reach( $look, 'global.separator' ), ENT_QUOTES, 'UTF-8' ),
		'home_title'         => $text( 'home_title', reach( $look, 'global.siteTitle' ) ),
		'home_description'   => $text( 'home_description', reach( $look, 'global.metaDescription' ) ),
		'title_author'       => $text( 'title_author', reach( $look, 'archives.author.title' ) ),
		'description_author' => $text( 'description_author', reach( $look, 'archives.author.metaDescription' ) ),
		'noindex_author'     => null === reach( $look, 'archives.author' ) ? null : (int) $hidden( reach( $look, 'archives.author' ) ),
		'noindex_date'       => null === reach( $look, 'archives.date' ) ? null : (int) $hidden( reach( $look, 'archives.date' ) ),
		'noindex_types'      => array(),
		'noindex_taxes'      => defaults()['noindex_taxes'],
		'name'               => is_string( $name ) && false === strpos( $name, '#site_title' ) ? $name : '',
		'logo'               => reach( $look, $person ? 'global.schema.personLogo' : 'global.schema.organizationLogo' ),
		'entity'             => $person ? 'Person' : '',
		'phone'              => reach( $look, 'global.schema.phone' ),
		'email'              => reach( $look, 'global.schema.email' ),
		'image'              => reach( $all, 'social.facebook.general.defaultImagePosts' ),
		'google'             => reach( $all, 'webmasterTools.google' ),
		'bing'               => reach( $all, 'webmasterTools.bing' ),
		'yandex'             => reach( $all, 'webmasterTools.yandex' ),
		'pinterest'          => reach( $all, 'webmasterTools.pinterest' ),
		'profiles'           => array_merge( array_values( (array) reach( $all, 'social.profiles.urls' ) ), (array) preg_split( '/\s+/', is_string( reach( $all, 'social.profiles.additionalUrls' ) ) ? reach( $all, 'social.profiles.additionalUrls' ) : '' ) ),
	);
	if ( 'page' === get_option( 'show_on_front' ) ) {
		// A page chosen as home follows the pattern of the pages.
		$ours['home_title']       = $text( 'home_title', reach( $more, 'searchAppearance.postTypes.page.title' ) );
		$ours['home_description'] = $text( 'home_description', reach( $more, 'searchAppearance.postTypes.page.metaDescription' ) );
	}
	foreach ( post_types() as $type ) {
		foreach ( array( 'type_' => 'postTypes', 'archive_' => 'archives' ) as $key => $theirs ) {
			$page                                         = reach( $more, 'searchAppearance.' . $theirs . '.' . $type->name );
			$ours[ 'title_' . $key . $type->name ]       = $text( 'title_' . $key . $type->name, reach( $page, 'title' ) );
			$ours[ 'description_' . $key . $type->name ] = $text( 'description_' . $key . $type->name, reach( $page, 'metaDescription' ) );
			if ( 'type_' === $key && $hidden( $page ) ) {
				$ours['noindex_types'][] = $type->name;
			}
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$page                                         = reach( $more, 'searchAppearance.taxonomies.' . $taxonomy->name );
		$ours[ 'title_tax_' . $taxonomy->name ]       = $text( 'title_tax_' . $taxonomy->name, reach( $page, 'title' ) );
		$ours[ 'description_tax_' . $taxonomy->name ] = $text( 'description_tax_' . $taxonomy->name, reach( $page, 'metaDescription' ) );
		if ( $hidden( $page ) ) {
			$ours['noindex_taxes'][] = $taxonomy->name;
		}
	}
	return $ours;
}

/**
 * Settings of the fourth of others().
 *
 * @param array    $all  Its option.
 * @param callable $text Turns a pattern into ours.
 * @return array
 */
function from_seopress( array $all, $text ) {
	$get    = function ( $path ) use ( $all ) {
		return reach( $all, 'seopress_titles_' . $path );
	};
	$social = (array) get_option( 'seopress_social_option_name', array() );
	$codes  = (array) get_option( 'seopress_advanced_option_name', array() );
	$who    = function ( $name ) use ( $social ) {
		return reach( $social, 'seopress_social_' . $name );
	};
	$ours   = array(
		'separator'          => html_entity_decode( (string) $get( 'sep' ), ENT_QUOTES, 'UTF-8' ),
		'home_title'         => $text( 'home_title', $get( 'home_site_title' ) ),
		'home_description'   => $text( 'home_description', $get( 'home_site_desc' ) ),
		'title_author'       => $text( 'title_author', $get( 'archives_author_title' ) ),
		'description_author' => $text( 'description_author', $get( 'archives_author_desc' ) ),
		'noindex_author'     => $get( 'archives_author_noindex' ) || $get( 'archives_author_disable' ) ? 1 : 0,
		'noindex_date'       => $get( 'archives_date_noindex' ) || $get( 'archives_date_disable' ) ? 1 : 0,
		'noindex_types'      => array(),
		'noindex_taxes'      => defaults()['noindex_taxes'],
		'name'               => $who( 'knowledge_name' ),
		'logo'               => $who( 'knowledge_img' ),
		'entity'             => 'Person' === $who( 'knowledge_type' ) ? 'Person' : '',
		'phone'              => $who( 'knowledge_phone' ),
		'email'              => $who( 'knowledge_email' ),
		'street'             => $who( 'knowledge_street' ),
		'city'               => $who( 'knowledge_locality' ),
		'region'             => $who( 'knowledge_region' ),
		'postcode'           => $who( 'knowledge_postal_code' ),
		'country'            => $who( 'knowledge_country' ),
		'image'              => $who( 'facebook_img' ),
		'x_account'          => $who( 'accounts_twitter' ),
		'google'             => reach( $codes, 'seopress_advanced_advanced_google' ),
		'bing'               => reach( $codes, 'seopress_advanced_advanced_bing' ),
		'yandex'             => reach( $codes, 'seopress_advanced_advanced_yandex' ),
		'pinterest'          => reach( $codes, 'seopress_advanced_advanced_pinterest' ),
		'profiles'           => (array) preg_split( '/\s+/', (string) $who( 'accounts_extra' ) ),
	);
	foreach ( array( 'linkedin', 'youtube', 'instagram', 'pinterest', 'facebook' ) as $name ) {
		array_unshift( $ours['profiles'], $who( 'accounts_' . $name ) );
	}
	if ( 'page' === get_option( 'show_on_front' ) && '' === trim( str_replace( array( '{tagline}', '{sep}' ), array( get_bloginfo( 'description' ), '' ), $ours['home_description'] ) ) ) {
		// With nothing to say there, a page chosen as home is described as any other page.
		$page                     = $text( 'home_description', $get( 'single_titles.page.description' ) );
		$ours['home_description'] = '' !== $page ? $page : '{excerpt}';
	}
	foreach ( post_types() as $type ) {
		$name                                   = $type->name;
		$ours[ 'title_type_' . $name ]          = $text( 'title_type_' . $name, $get( 'single_titles.' . $name . '.title' ) );
		$ours[ 'description_type_' . $name ]    = $text( 'description_type_' . $name, $get( 'single_titles.' . $name . '.description' ) );
		$ours[ 'title_archive_' . $name ]       = $text( 'title_archive_' . $name, $get( 'archive_titles.' . $name . '.title' ) );
		$ours[ 'description_archive_' . $name ] = $text( 'description_archive_' . $name, $get( 'archive_titles.' . $name . '.description' ) );
		if ( $get( 'single_titles.' . $name . '.noindex' ) ) {
			$ours['noindex_types'][] = $name;
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$name                              = $taxonomy->name;
		$ours[ 'title_tax_' . $name ]       = $text( 'title_tax_' . $name, $get( 'tax_titles.' . $name . '.title' ) );
		$ours[ 'description_tax_' . $name ] = $text( 'description_tax_' . $name, $get( 'tax_titles.' . $name . '.description' ) );
		if ( $get( 'tax_titles.' . $name . '.noindex' ) ) {
			$ours['noindex_taxes'][] = $name;
		}
	}
	return $ours;
}

/**
 * Settings of the fifth of others(). It has no patterns: the name of the site goes before or after the title, or nowhere.
 *
 * @param array $all Its option.
 * @return array
 */
function from_framework( array $all ) {
	$signs = array(
		'hyphen' => '-',
		'pipe'   => '|',
		'ndash'  => '–',
		'mdash'  => '—',
		'bull'   => '•',
		'middot' => '·',
		'laquo'  => '«',
		'raquo'  => '»',
		'lt'     => '<',
		'gt'     => '>',
	);
	$sign  = (string) reach( $all, 'title_separator' );
	$own   = clean_text( (string) reach( $all, 'homepage_title' ) );
	$own   = '' !== $own ? $own : clean_text( (string) reach( $all, 'site_title' ) );
	$own   = '' !== $own ? $own : '{site}';
	$line  = clean_text( (string) reach( $all, 'homepage_title_tagline' ) );
	$line  = '' !== $line ? $line : '{tagline}';
	$ours  = array(
		'separator'        => isset( $signs[ $sign ] ) ? $signs[ $sign ] : html_entity_decode( '&' . $sign . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'home_title'       => ! reach( $all, 'homepage_tagline' ) ? $own : ( 'left' === reach( $all, 'home_title_location' ) ? $line . ' {sep} ' . $own : $own . ' {sep} ' . $line ),
		'home_description' => clean_text( (string) reach( $all, 'homepage_description' ) ),
		'noindex_author'   => isset( $all['author_noindex'] ) ? (int) (bool) $all['author_noindex'] : null,
		'noindex_date'     => isset( $all['date_noindex'] ) ? (int) (bool) $all['date_noindex'] : null,
		'noindex_types'    => array_values( array_intersect( array_keys( array_filter( (array) reach( $all, 'noindex_post_types' ) ) ), array_keys( post_types() ) ) ),
		'noindex_taxes'    => array_values( array_unique( array_merge( defaults()['noindex_taxes'], array_intersect( array_keys( array_filter( (array) reach( $all, 'noindex_taxonomies' ) ) ), array_keys( taxonomies() ) ) ) ) ),
		'name'             => reach( $all, 'knowledge_name' ),
		'logo'             => reach( $all, 'knowledge_logo_url' ),
		'entity'           => 'person' === reach( $all, 'knowledge_type' ) ? 'Person' : '',
		'image'            => reach( $all, 'social_image_fb_url' ),
		'x_account'        => reach( $all, 'twitter_site' ),
		'google'           => reach( $all, 'google_verification' ),
		'bing'             => reach( $all, 'bing_verification' ),
		'yandex'           => reach( $all, 'yandex_verification' ),
		'pinterest'        => reach( $all, 'pint_verification' ),
		'profiles'         => array(),
	);
	foreach ( array( 'facebook', 'twitter', 'instagram', 'youtube', 'linkedin', 'pinterest', 'tiktok', 'soundcloud', 'tumblr' ) as $name ) {
		$ours['profiles'][] = reach( $all, 'knowledge_' . $name );
	}
	if ( '' === $ours['home_description'] && 'page' === get_option( 'show_on_front' ) ) {
		$ours['home_description'] = '{excerpt}'; // A page chosen as home is described by its text.
	}
	$usual = framework_title( '{title}', $all );
	foreach ( '{title} {sep} {site}' === $usual ? array() : array_merge( preg_filter( '/^/', 'title_type_', array_keys( post_types() ) ), preg_filter( '/^/', 'title_tax_', array_keys( taxonomies() ) ), array( 'title_author' ) ) as $key ) {
		$ours[ $key ] = $usual;
	}
	if ( ! reach( $all, 'title_rem_prefixes' ) ) {
		// Lists say what they are, with the words of WordPress: "Category: Wines".
		// phpcs:disable WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment
		$prefixes = array(
			'title_tax_category' => _x( 'Category:', 'category archive title prefix', 'default' ),
			'title_tax_post_tag' => _x( 'Tag:', 'tag archive title prefix', 'default' ),
			'title_author'       => _x( 'Author:', 'author archive title prefix', 'default' ),
		);
		foreach ( taxonomies() as $taxonomy ) {
			$prefixes += array( 'title_tax_' . $taxonomy->name => sprintf( _x( '%s:', 'taxonomy term archive title prefix', 'default' ), $taxonomy->labels->singular_name ) );
		}
		foreach ( post_types() as $type ) {
			if ( $type->has_archive ) {
				$prefixes[ 'title_archive_' . $type->name ] = _x( 'Archives:', 'post type archive title prefix', 'default' );
			}
		}
		// phpcs:enable
		foreach ( $prefixes as $key => $prefix ) {
			$ours[ $key ] = framework_title( $prefix . ' {title}', $all );
		}
		unset( $ours['title_tax_post_format'] ); // The only one without.
	}
	return $ours;
}

/**
 * Adds the name of the site to a title, where the fifth of others() puts it.
 *
 * @param string     $title Title.
 * @param array|null $all   Its option, if already read.
 * @return string
 */
function framework_title( $title, $all = null ) {
	$all = null === $all ? get_option( 'autodescription-site-settings' ) : $all;
	if ( reach( $all, 'title_rem_additions' ) ) {
		return $title;
	}
	return 'left' === reach( $all, 'title_location' ) ? '{site} {sep} ' . $title : $title . ' {sep} {site}';
}

/**
 * Settings of the last of others().
 *
 * @param array    $all  Its option.
 * @param callable $text Turns a pattern into ours.
 * @return array
 */
function from_slim( array $all, $text ) {
	$ours  = array(
		'home_title'       => $text( 'home_title', reach( $all, 'home.title' ) ),
		'home_description' => $text( 'home_description', reach( $all, 'home.description' ) ),
		'noindex_author'   => reach( $all, 'author.noindex' ) ? 1 : 0,
		'noindex_types'    => array(),
		'noindex_taxes'    => defaults()['noindex_taxes'],
		'image'            => reach( $all, 'default_facebook_image' ),
		'x_account'        => reach( $all, 'twitter_site' ),
	);
	if ( 'page' === get_option( 'show_on_front' ) ) {
		// Those are only for a home page with the latest posts: a page chosen as home is described as any other page.
		$page                     = $text( 'home_description', reach( $all, 'page.description' ) );
		$ours['home_title']       = '';
		$ours['home_description'] = '' !== $page ? $page : '{excerpt}';
	}
	$pages = array( 'author' => 'author' );
	foreach ( post_types() as $type ) {
		$pages[ 'type_' . $type->name ]    = $type->name;
		$pages[ 'archive_' . $type->name ] = $type->name . '_archive';
		if ( reach( $all, $type->name . '.noindex' ) ) {
			$ours['noindex_types'][] = $type->name;
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$pages[ 'tax_' . $taxonomy->name ] = $taxonomy->name;
		if ( reach( $all, $taxonomy->name . '.noindex' ) ) {
			$ours['noindex_taxes'][] = $taxonomy->name;
		}
	}
	foreach ( $pages as $key => $theirs ) {
		$ours[ 'title_' . $key ]       = $text( 'title_' . $key, reach( $all, $theirs . '.title' ) );
		$ours[ 'description_' . $key ] = $text( 'description_' . $key, reach( $all, $theirs . '.description' ) );
	}
	if ( ! array_filter( array_intersect_key( $ours, array_flip( preg_grep( '/^(?:home_)?title/', array_keys( $ours ) ) ) ) ) ) {
		$ours['separator'] = '–'; // Without patterns the titles are those of WordPress, which writes it this way.
	}
	return $ours;
}

/**
 * What the page with the latest posts says in the other plugin, when it has no words of its own. Here such a page has
 * the usual title: where theirs is another one, it becomes its own.
 *
 * @param string $plugin ID, as in others().
 * @return array Field => text, in our words.
 */
function their_blog( $plugin ) {
	$theirs = their_settings( $plugin );
	$get    = function ( $what ) use ( $theirs ) {
		return isset( $theirs[ $what . '_type_page' ] ) ? $theirs[ $what . '_type_page' ] : '';
	};
	$found  = array(
		'title'       => $get( 'title' ),
		'description' => $get( 'description' ),
	);
	if ( 'seopress' === $plugin ) {
		// It leaves this page to WordPress, which has a sign of its own between the two names. And never hides it with the others.
		$sign  = apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The one of WordPress.
		$found = array(
			'title'   => '{title} ' . trim( html_entity_decode( wptexturize( ' ' . $sign . ' ' ), ENT_QUOTES, 'UTF-8' ) ) . ' {site}',
			'noindex' => 'index',
		);
	}
	$usual = array( '', '{title} {sep} {site}', '{title} ' . settings()->get( 'separator' ) . ' {site}', '{excerpt}' );
	return array_diff( $found, $usual );
}

/**
 * Copies the settings. Only where ours are still as they were at the start.
 *
 * @param string $plugin ID, as in others().
 * @param array  $lost   See their_settings().
 * @return int Settings copied.
 */
function import_settings( $plugin, array &$lost = array() ) {
	$new      = array();
	$missing  = array();
	$defaults = defaults();
	$theirs   = their_settings( $plugin, $missing );
	if ( isset( $theirs['separator'] ) && ! in_array( $theirs['separator'], SEPARATORS, true ) ) {
		if ( preg_match( '/^[^&;]{1,5}$/u', $theirs['separator'] ) ) {
			$missing[] = array( 'setting', 0, 'separator', $theirs['separator'], (string) settings()->get( 'separator' ) );
		}
		$theirs['separator'] = ''; // Better ours than none.
	}
	foreach ( $theirs as $key => $value ) {
		$start = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
		$now   = settings()->get( $key );
		$same  = (string) wp_json_encode( null === $now ? '' : $now ) === wp_json_encode( $start );
		$usual = 0 === strpos( $key, 'title_' ) || 0 === strpos( $key, 'description_' ) ? array( '{title} {sep} {site}', '{excerpt}' ) : array();
		if ( ! $same ) {
			$missing = array_filter(
				$missing,
				function ( $item ) use ( $key ) {
					return $item[2] !== $key; // Ours stays: nothing of theirs was to be copied.
				}
			);
		}
		if ( null === $value || '' === $value || array() === $value || $value === $start || in_array( $value, $usual, true ) || ! $same ) {
			continue;
		}
		$new[ $key ] = $value;
	}
	if ( $new ) {
		settings()->update( $new );
	}
	$lost = array_merge( $lost, array_values( $missing ) );
	return count( $new );
}
