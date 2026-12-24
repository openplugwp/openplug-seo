<?php
/**
 * Structured data (schema.org) for the current page.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the page says about itself.
 *
 * @param string $url         Address of the page.
 * @param string $description Description of the page.
 * @return array[]
 */
function graph( $url, $description ) {
	$home  = home_url( '/' );
	$speak = implode( '-', array_slice( explode( '-', get_bloginfo( 'language' ) ), 0, 2 ) ); // Not de-DE-formal.
	$graph = array(
		publisher(),
		clean(
			array(
				'@type'       => 'WebSite',
				'@id'         => $home . '#website',
				'url'         => $home,
				'name'        => get_bloginfo( 'name', 'display' ),
				'description' => get_bloginfo( 'description', 'display' ),
				'inLanguage'  => $speak,
				'publisher'   => array( '@id' => $home . '#owner' ),
			)
		),
	);
	if ( $url ) {
		$crumbs  = breadcrumbs( $url );
		$graph[] = clean(
			array(
				'@type'       => is_singular() || is_front_page() ? 'WebPage' : 'CollectionPage',
				'@id'         => $url,
				'url'         => $url,
				'name'        => title(),
				'description' => $description,
				'inLanguage'  => $speak,
				'isPartOf'    => array( '@id' => $home . '#website' ),
				'breadcrumb'  => $crumbs ? array( '@id' => $url . '#breadcrumb' ) : null,
			)
		);
		if ( $crumbs ) {
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $crumbs,
			);
		}
		if ( is_singular( 'post' ) ) {
			$post    = get_queried_object();
			$image   = image();
			$graph[] = clean(
				array(
					'@type'            => 'Article',
					'@id'              => $url . '#article',
					'headline'         => plain_title(),
					'description'      => $description,
					'datePublished'    => get_the_date( 'c', $post ),
					'dateModified'     => get_the_modified_date( 'c', $post ),
					'image'            => $image ? $image['url'] : null,
					'mainEntityOfPage' => array( '@id' => $url ),
					'publisher'        => array( '@id' => $home . '#owner' ),
					'author'           => clean(
						array(
							'@type' => 'Person',
							'name'  => get_the_author_meta( 'display_name', $post->post_author ),
							'url'   => settings()->get( 'noindex_author' ) ? null : get_author_posts_url( $post->post_author ),
						)
					),
				)
			);
		}
		$about = is_singular() ? about_schema( get_queried_object(), $url, $description ) : null;
		if ( $about ) {
			$graph[] = $about;
		}
	}

	/**
	 * Filters the structured data, for example to add products or courses.
	 *
	 * @param array[] $graph Items.
	 */
	return array_values( (array) apply_filters( 'openplug_seo_schema', $graph ) );
}

/**
 * Who runs the site.
 *
 * @return array
 */
function publisher() {
	$get     = array( settings(), 'get' );
	$address = clean(
		array(
			'streetAddress'   => $get( 'street' ),
			'addressLocality' => $get( 'city' ),
			'addressRegion'   => $get( 'region' ),
			'postalCode'      => $get( 'postcode' ),
			'addressCountry'  => $get( 'country' ),
		)
	);
	return clean(
		array(
			'@type'     => entity_type(),
			'@id'       => home_url( '/' ) . '#owner',
			'name'      => owner_name(),
			'url'       => home_url( '/' ),
			'logo'      => 'Person' === $get( 'entity' ) ? null : $get( 'logo' ),
			'image'     => 'Organization' === $get( 'entity' ) ? null : $get( 'logo' ),
			'telephone' => $get( 'phone' ),
			'email'     => $get( 'email' ),
			'address'   => $address ? array( '@type' => 'PostalAddress' ) + $address : null,
			'sameAs'    => array_values( array_filter( array_map( 'esc_url_raw', (array) $get( 'profiles' ) ) ) ),
		) + business_schema()
	);
}

/**
 * Name of who runs the site, in the language of the page.
 *
 * @return string
 */
function owner_name() {
	$name = settings()->text( 'name' );
	return '' !== $name ? $name : get_bloginfo( 'name', 'display' );
}

/**
 * Drops empty values.
 *
 * @param array $data Data.
 * @return array
 */
function clean( array $data ) {
	return array_filter(
		$data,
		function ( $value ) {
			return null !== $value && '' !== $value && array() !== $value;
		}
	);
}
