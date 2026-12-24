<?php
/**
 * What a plugin needs to know about the languages of the site, whoever manages them.
 *
 * OPTranslations answers through the filters below. Without it, the two most used plugins for
 * languages are asked. On a site with one language every answer is empty.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/language.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Languages of the site, the main one first.
 *
 * @return array Code => name, such as it => Italiano. Empty when there is only one.
 */
function languages() {
	/**
	 * Filters the languages of the site. Null lets the next one answer.
	 *
	 * @param array|null $languages Code => name, the main one first.
	 */
	$all = apply_filters( 'openplug_languages', null );
	if ( null === $all && function_exists( 'pll_languages_list' ) && function_exists( 'pll_default_language' ) ) {
		$all   = array_combine( (array) pll_languages_list(), (array) pll_languages_list( array( 'fields' => 'name' ) ) );
		$first = (string) pll_default_language();
	} elseif ( null === $all && defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$all   = array_map(
			static function ( $language ) {
				return isset( $language['native_name'] ) ? $language['native_name'] : '';
			},
			// phpcs:ignore WordPress.NamingConventions -- Filters of the plugin that manages the languages.
			(array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) )
		);
		$first = (string) apply_filters( 'wpml_default_language', '' ); // phpcs:ignore WordPress.NamingConventions
	}
	if ( ! is_array( $all ) || count( $all ) < 2 ) {
		return array();
	}
	return isset( $first, $all[ $first ] ) ? array( $first => $all[ $first ] ) + $all : $all;
}

/**
 * Language of the page being shown.
 *
 * @return string Code, or empty when the site has one language.
 */
function current_language() {
	$language = apply_filters( 'openplug_current_language', null );
	if ( null === $language && function_exists( 'pll_current_language' ) ) {
		$language = pll_current_language();
	} elseif ( null === $language && defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$language = apply_filters( 'wpml_current_language', '' ); // phpcs:ignore WordPress.NamingConventions
	}
	return is_string( $language ) ? $language : '';
}

/**
 * Language of a post or a term.
 *
 * @param int    $id   Its ID.
 * @param string $kind post or term.
 * @param string $type Post type or taxonomy, when it is known.
 * @return string Code, or empty when nobody knows.
 */
function language_of( $id, $kind = 'post', $type = '' ) {
	$language = apply_filters( 'openplug_language_of', null, $id, $kind );
	if ( null === $language && function_exists( 'pll_get_post_language' ) && function_exists( 'pll_get_term_language' ) ) {
		$language = 'post' === $kind ? pll_get_post_language( $id ) : pll_get_term_language( $id );
	} elseif ( null === $language && defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$type     = '' !== $type ? $type : ( 'post' === $kind ? get_post_type( $id ) : ( get_term( $id ) instanceof \WP_Term ? get_term( $id )->taxonomy : '' ) );
		$language = apply_filters( // phpcs:ignore WordPress.NamingConventions
			'wpml_element_language_code',
			null,
			array(
				'element_id'   => 'post' === $kind ? $id : (int) get_term_field( 'term_taxonomy_id', $id, $type ),
				'element_type' => $type,
			)
		);
	}
	return is_string( $language ) ? $language : '';
}

/**
 * The same post or term in every language it has, itself included.
 *
 * @param int    $id   Its ID.
 * @param string $kind post or term.
 * @return int[] Code => ID. Empty when there is no other.
 */
function translations_of( $id, $kind = 'post' ) {
	$all = apply_filters( 'openplug_translations_of', null, $id, $kind );
	if ( null === $all && function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_get_term_translations' ) ) {
		$all = 'post' === $kind ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
	} elseif ( null === $all && defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$type = 'post' === $kind ? get_post_type( $id ) : ( get_term( $id ) instanceof \WP_Term ? get_term( $id )->taxonomy : '' );
		$all  = array();
		foreach ( array_keys( languages() ) as $language ) {
			$other = apply_filters( 'wpml_object_id', $id, $type, false, $language ); // phpcs:ignore WordPress.NamingConventions
			if ( $other ) {
				$all[ $language ] = $other;
			}
		}
	}
	$all = is_array( $all ) ? array_filter( array_map( 'intval', $all ) ) : array();
	return count( $all ) > 1 ? $all : array();
}
