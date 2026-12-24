<?php
/**
 * Prints the tags in the head of the page.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', __NAMESPACE__ . '\\start' );
add_filter( 'robots_txt', __NAMESPACE__ . '\\robots_txt', 20 );

/**
 * Hooks into the page, unless another SEO plugin is doing the same job.
 */
function start() {
	if ( other_plugin() || is_feed() || is_embed() ) {
		return;
	}
	remove_action( 'wp_head', 'rel_canonical' );
	add_filter( 'pre_get_document_title', __NAMESPACE__ . '\\document_title', 20 );
	add_filter( 'wp_robots', __NAMESPACE__ . '\\robots' );
	add_action( 'wp_head', __NAMESPACE__ . '\\print_tags', 2 );
	if ( ! current_theme_supports( 'title-tag' ) ) {
		add_filter( 'template_include', __NAMESPACE__ . '\\write_title', PHP_INT_MAX );
	}
}

/**
 * Puts the title in the page of an old theme, which writes it by itself and often adds the name of the site.
 *
 * @param string $template File of the theme.
 * @return string The same.
 */
function write_title( $template ) {
	$ours = document_title( '' );
	'' !== $ours && ob_start(
		static function ( $html ) use ( $ours ) {
			$start = stripos( $html, '<title' );
			$head  = stripos( $html, '</head' );
			$end   = false === $start ? false : stripos( $html, '</title', $start );
			return false === $end || false === $head || $head < $end ? $html : substr( $html, 0, $start ) . '<title>' . $ours . substr( $html, $end );
		}
	);
	return $template;
}

/**
 * Title tag.
 *
 * @param string $title Title set by someone else.
 * @return string
 */
function document_title( $title ) {
	$ours = title();
	return '' !== $ours ? esc_html( $ours ) : $title;
}

/**
 * Robots tag.
 *
 * @param array $robots Directives.
 * @return array
 */
function robots( $robots ) {
	if ( is_hidden() ) {
		unset( $robots['max-image-preview'] );
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
}

/**
 * Description, canonical address, social preview, verification codes and structured data.
 */
function print_tags() {
	$description = description();
	$canonical   = canonical();
	$tag         = function ( $attribute, $name, $content ) {
		if ( '' !== (string) $content ) {
			printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $attribute ), esc_attr( $name ), esc_attr( $content ) );
		}
	};

	$tag( 'name', 'description', $description );
	if ( $canonical ) {
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canonical ) );
	}
	if ( settings()->get( 'social' ) && ! is_404() ) {
		$image   = image();
		$account = ltrim( (string) settings()->get( 'x_account' ), '@' );
		$tag( 'property', 'og:locale', implode( '_', array_slice( explode( '_', get_locale() ), 0, 2 ) ) ); // Not de_DE_formal.
		$tag( 'property', 'og:type', is_singular( 'post' ) ? 'article' : 'website' );
		$tag( 'property', 'og:title', social_title() );
		$tag( 'property', 'og:description', social_description() );
		$tag( 'property', 'og:url', $canonical );
		$tag( 'property', 'og:site_name', get_bloginfo( 'name', 'display' ) );
		if ( $image ) {
			$tag( 'property', 'og:image', $image['url'] );
			$tag( 'property', 'og:image:width', $image['width'] ? $image['width'] : '' );
			$tag( 'property', 'og:image:height', $image['height'] ? $image['height'] : '' );
			$tag( 'property', 'og:image:alt', $image['alt'] );
		}
		if ( is_singular( 'post' ) ) {
			$tag( 'property', 'article:published_time', get_the_date( 'c', get_queried_object_id() ) );
			$tag( 'property', 'article:modified_time', get_the_modified_date( 'c', get_queried_object_id() ) );
		}
		$tag( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' );
		$tag( 'name', 'twitter:site', $account ? '@' . $account : '' );
	}
	if ( is_front_page() ) {
		$tag( 'name', 'google-site-verification', settings()->get( 'google' ) );
		$tag( 'name', 'msvalidate.01', settings()->get( 'bing' ) );
		$tag( 'name', 'p:domain_verify', settings()->get( 'pinterest' ) );
		$tag( 'name', 'yandex-verification', settings()->get( 'yandex' ) );
	}
	$graph = settings()->get( 'schema' ) && ! is_404() && ! is_search() ? graph( $canonical, $description ) : array();
	if ( $graph ) {
		// WordPress gives titles ready for HTML, with entities. Here they are plain text.
		array_walk_recursive(
			$graph,
			function ( &$value ) {
				$value = is_string( $value ) ? html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) : $value;
			}
		);
		// JSON_HEX_TAG keeps a title with "</script>" from closing the tag.
		echo '<script type="application/ld+json">' . wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

/**
 * Adds the lines from the settings to robots.txt.
 *
 * @param string $text Current content.
 * @return string
 */
function robots_txt( $text ) {
	$extra = trim( (string) settings()->get( 'robots' ) );
	return '' === $extra ? $text : rtrim( $text ) . "\n\n" . $extra . "\n";
}
