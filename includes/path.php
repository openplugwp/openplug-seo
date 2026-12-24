<?php
/**
 * The way from the home page to a page: the same one for search engines, for the Breadcrumbs block of WordPress, for
 * WooCommerce and for the shortcode. For a page in more than one category, it goes through the main one.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_shortcode( 'openplug_breadcrumbs', __NAMESPACE__ . '\\breadcrumbs_shortcode' );
add_filter( 'block_core_breadcrumbs_post_type_settings', __NAMESPACE__ . '\\block_path', 10, 3 );
add_filter( 'block_core_breadcrumbs_items', __NAMESPACE__ . '\\block_items' );
add_filter( 'woocommerce_breadcrumb_main_term', __NAMESPACE__ . '\\shop_path', 10, 2 );
add_filter( 'post_link_category', __NAMESPACE__ . '\\address_category', 10, 3 );
add_filter( 'wc_product_post_type_link_product_cat', __NAMESPACE__ . '\\address_category', 10, 3 );

/**
 * What works as the categories of a kind of content.
 *
 * @param string $type Post type.
 * @return string Taxonomy, or empty when there is none.
 */
function main_taxonomy( $type ) {
	$usual = 'product' === $type ? 'product_cat' : 'category'; // Before others, such as the brands of a shop.
	if ( taxonomy_exists( $usual ) && is_object_in_taxonomy( $type, $usual ) ) {
		return $usual;
	}
	$found = '';
	foreach ( get_object_taxonomies( $type, 'objects' ) as $name => $taxonomy ) {
		if ( $taxonomy->public && $taxonomy->hierarchical ) {
			return $name;
		}
		if ( $taxonomy->public && '' === $found ) {
			$found = $name;
		}
	}
	return $found;
}

/**
 * Categories of a post, the main one first.
 *
 * @param \WP_Post $post Post.
 * @return \WP_Term[]
 */
function categories_of( $post ) {
	$taxonomy = main_taxonomy( $post->post_type );
	$terms    = '' !== $taxonomy ? get_the_terms( $post, $taxonomy ) : false;
	if ( ! is_array( $terms ) ) {
		return array();
	}
	$chosen = chosen_category( $post, $terms );
	return $chosen ? array_merge( array( $chosen ), array_values( wp_list_filter( $terms, array( 'term_id' => $chosen->term_id ), 'NOT' ) ) ) : array_values( $terms );
}

/**
 * The category chosen as the main one, if the post still has it.
 *
 * @param \WP_Post   $post  Post.
 * @param \WP_Term[] $terms Its categories.
 * @return \WP_Term|null
 */
function chosen_category( $post, array $terms ) {
	$chosen = (int) get_post_meta( $post->ID, META . 'main_category', true );
	foreach ( $chosen ? $terms : array() as $term ) {
		if ( $term instanceof \WP_Term && $term->term_id === $chosen ) {
			return $term;
		}
	}
	return null;
}

/**
 * Steps from the home page to the page being shown.
 *
 * @param string $url Address of the page.
 * @return array[] Name and address of each. Empty on the home page.
 */
function path( $url ) {
	if ( is_front_page() ) {
		return array();
	}
	$steps = array( array( __( 'Home' ), front_url() ) ); // phpcs:ignore WordPress.WP.I18n -- The word of WordPress, which is in every language.
	$post  = is_singular() ? get_queried_object() : null;
	$term  = null;
	if ( $post instanceof \WP_Post ) {
		$list = archive_of( $post->post_type );
		if ( $list ) {
			$steps[] = $list;
		}
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				// The name of a private page is private too.
				if ( 'publish' === get_post_status( $id ) ) {
					$steps[] = array( wp_strip_all_tags( get_the_title( $id ) ), get_permalink( $id ) );
				}
			}
		} else {
			$terms = categories_of( $post );
			$term  = $terms ? $terms[0] : null;
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
	}
	if ( $term instanceof \WP_Term ) {
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$above = get_term( $id );
			if ( $above instanceof \WP_Term ) {
				$steps[] = array( $above->name, get_term_link( $above ) );
			}
		}
		if ( $post ) {
			$steps[] = array( $term->name, get_term_link( $term ) );
		}
	}
	$steps[] = array( plain_title(), $url );

	/**
	 * Filters the path from the home page to this one, for search engines and for the shortcode.
	 *
	 * @param array[] $steps Name and address of each step, from the home page.
	 */
	return array_values( (array) apply_filters( 'openplug_seo_path', $steps ) );
}

/**
 * The list of all the content of a kind, when it has a page of its own.
 *
 * @param string $type Post type.
 * @return array{0:string,1:string}|null Name and address.
 */
function archive_of( $type ) {
	$url = get_post_type_archive_link( $type );
	if ( ! $url || untrailingslashit( $url ) === untrailingslashit( home_url() ) ) {
		return null;
	}
	$name = 'post' === $type ? wp_strip_all_tags( get_the_title( (int) get_option( 'page_for_posts' ) ) ) : archive_name( $type );
	return '' === $name ? null : array( $name, $url );
}

/**
 * The path as search engines want it.
 *
 * @param string $url Address of the page.
 * @return array[]
 */
function breadcrumbs( $url ) {
	$items = array();
	foreach ( path( $url ) as $index => $step ) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $index + 1,
			'name'     => $step[0],
			'item'     => $step[1],
		);
	}
	return $items;
}

/**
 * Prints the path in the page: for classic themes, and for WordPress before 7.0. Later ones have a block for it.
 *
 * @param array|string $attributes separator: the sign between two steps.
 * @return string HTML.
 */
function breadcrumbs_shortcode( $attributes ) {
	$attributes = shortcode_atts( array( 'separator' => '/' ), $attributes, 'openplug_breadcrumbs' );
	$steps      = path( '' );
	if ( ! $steps ) {
		return '';
	}
	$items = array();
	$last  = count( $steps ) - 1;
	foreach ( $steps as $place => $step ) {
		$name    = esc_html( plain( $step[0] ) );
		$items[] = '<li style="display:inline">' . ( $place ? '<span aria-hidden="true"> ' . esc_html( $attributes['separator'] ) . ' </span>' : '' ) . ( $place < $last && is_string( $step[1] ) ? '<a href="' . esc_url( $step[1] ) . '">' . $name . '</a>' : '<span aria-current="page">' . $name . '</span>' ) . '</li>';
	}
	return '<nav class="openplug-breadcrumbs" aria-label="' . esc_attr_x( 'Breadcrumbs', 'aria label' ) . '"><ol style="list-style:none;margin:0;padding:0">' . implode( '', $items ) . '</ol></nav>'; // phpcs:ignore WordPress.WP.I18n -- The word of WordPress.
}

/**
 * Tells the Breadcrumbs block of WordPress which category to go through.
 *
 * @param array  $settings taxonomy and term.
 * @param string $type     Post type.
 * @param int    $id       Post ID.
 * @return array
 */
function block_path( $settings, $type, $id = 0 ) {
	$post  = $id ? get_post( $id ) : null;
	$terms = $post && ! other_plugin() ? categories_of( $post ) : array();
	return $terms ? array(
		'taxonomy' => $terms[0]->taxonomy,
		'term'     => $terms[0]->slug,
	) + (array) $settings : $settings;
}

/**
 * Makes the block say the same names as search engines read, and leaves out the pages above that are private.
 *
 * @param array[] $items Steps of the block: label, url, allow_html.
 * @return array[]
 */
function block_items( $items ) {
	$post = is_singular() ? get_queried_object() : null;
	if ( ! $post instanceof \WP_Post || other_plugin() || ! is_array( $items ) ) {
		return $items;
	}
	$list    = archive_of( $post->post_type );
	$private = array();
	foreach ( get_post_ancestors( $post ) as $id ) {
		if ( 'publish' !== get_post_status( $id ) ) {
			$private[] = get_permalink( $id );
		}
	}
	foreach ( $items as $place => $item ) {
		if ( empty( $item['url'] ) ) {
			continue;
		}
		if ( $list && $item['url'] === $list[1] ) {
			$items[ $place ]['label']      = plain( $list[0] );
			$items[ $place ]['allow_html'] = false;
		} elseif ( in_array( $item['url'], $private, true ) ) {
			unset( $items[ $place ] );
		}
	}
	return array_values( $items );
}

/**
 * Tells WooCommerce which category to go through.
 *
 * @param \WP_Term   $term  The one it would use.
 * @param \WP_Term[] $terms All those of the product.
 * @return \WP_Term
 */
function shop_path( $term, $terms = array() ) {
	$post   = get_post();
	$chosen = $post && ! other_plugin() ? chosen_category( $post, (array) $terms ) : null;
	return $chosen ? $chosen : $term;
}

/**
 * The category in the address of a post, where addresses have one: only if somebody chose it.
 *
 * @param \WP_Term   $term  The one WordPress would use.
 * @param \WP_Term[] $terms All those of the post.
 * @param \WP_Post   $post  Post.
 * @return \WP_Term
 */
function address_category( $term, $terms, $post = null ) {
	$post   = get_post( $post );
	$chosen = $post && ! other_plugin() ? chosen_category( $post, (array) $terms ) : null;
	return $chosen ? $chosen : $term;
}
