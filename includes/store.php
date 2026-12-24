<?php
/**
 * Cleans and saves the fields of posts and terms, wherever they come from.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

// Fields written by hand. They are saved as metadata, with META before the name.
const FIELDS = array( 'title', 'description', 'social_title', 'social_description', 'image', 'canonical', 'noindex', 'words', 'main_category', 'about' ); // The last three only for posts.

// What "noindex" says, besides 1: this page is shown even if all those of its kind are hidden.
const SHOWN = 'shown';

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_field' );

/**
 * Text on one line, without tags. What WordPress does for this also eats a percentage followed
 * by letters or numbers, as in "50%de", and changes a "<" that is not of a tag.
 *
 * @param string $text Text.
 * @return string
 */
function clean_text( $text ) {
	$text = preg_replace( '/[\x00-\x1F\x7F ]+/', ' ', wp_check_invalid_utf8( (string) $text ) );
	$text = wp_strip_all_tags( preg_replace( '/<(?=[^<>]*(?:<|$))/', "\x02", $text ) );
	return trim( str_replace( "\x02", '<', $text ) );
}

/**
 * Cleans the fields given. Those that are missing stay out, and are not touched.
 *
 * @param array $input Name => value.
 * @return array
 */
function clean_fields( array $input ) {
	$values = array();
	foreach ( FIELDS as $key ) {
		if ( 'about' === $key && isset( $input['about'] ) ) {
			$values['about'] = clean_about( $input['about'] );
			continue;
		}
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
			continue;
		}
		$value = trim( (string) $input[ $key ] );
		if ( 'noindex' === $key ) {
			$values[ $key ] = in_array( $value, array( '1', SHOWN ), true ) ? $value : '';
		} elseif ( 'image' === $key || 'canonical' === $key ) {
			$values[ $key ] = absolute( esc_url_raw( $value ) );
		} elseif ( 'main_category' === $key ) {
			$values[ $key ] = absint( $value ) ? (string) absint( $value ) : '';
		} else {
			$values[ $key ] = clean_text( $value ); // On one line, as they are shown.
		}
	}
	return $values;
}

/**
 * Saves clean fields. An empty one is deleted.
 *
 * @param string $kind   post or term.
 * @param int    $id     Its ID.
 * @param array  $values From clean_fields().
 */
function store( $kind, $id, array $values ) {
	if ( 'term' === $kind ) {
		unset( $values['words'], $values['main_category'], $values['about'] );
	}
	if ( isset( $values['image'] ) ) {
		// The file it is in the Media Library, for its size and alternative text.
		$file               = '' === $values['image'] ? 0 : attachment_url_to_postid( $values['image'] );
		$values['image_id'] = $file ? (string) $file : '';
	}
	remember_fields( $kind, $id, $values );
	foreach ( $values as $key => $value ) {
		if ( '' === $value ) {
			delete_metadata( $kind, $id, META . $key );
		} else {
			update_metadata( $kind, $id, META . $key, wp_slash( $value ) );
		}
	}
}

/**
 * Gives the fields to the block editor, only to who can edit the post.
 */
function register_field() {
	$properties = array_fill_keys( FIELDS, array( 'type' => 'string' ) );
	// Worked out by WordPress, for the preview.
	$properties['text'] = array(
		'type'     => 'string',
		'readonly' => true,
	);
	register_rest_field(
		array_keys( post_types() ),
		'openplug_seo',
		array(
			'schema'          => array(
				'description' => __( 'Texts for search engines and social networks.', 'openplug-seo' ),
				'type'        => 'object',
				'context'     => array( 'edit' ),
				'properties'  => $properties,
			),
			'get_callback'    => function ( $post, $name, $request ) {
				if ( 'edit' !== $request['context'] || ! current_user_can( 'edit_post', $post['id'] ) ) {
					return null;
				}
				$values = array();
				foreach ( FIELDS as $key ) {
					$values[ $key ] = (string) get_post_meta( $post['id'], META . $key, true );
				}
				$values['text'] = shorten( post_text( get_post( $post['id'] ) ) );
				return $values;
			},
			'update_callback' => function ( $values, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new \WP_Error( 'rest_cannot_edit', __( 'You are not allowed to do this.', 'openplug-seo' ), array( 'status' => 403 ) );
				}
				if ( is_array( $values ) ) {
					store( 'post', $post->ID, clean_fields( $values ) );
					note_fields( 'post', $post->ID );
				}
				return true;
			},
		)
	);
}

/**
 * Tells the history how to go back.
 *
 * @param string $kind   post or term.
 * @param int    $id     Its ID.
 * @param array  $values Those that are about to be saved.
 */
function remember_fields( $kind, $id, array $values ) {
	$names = array(
		'title'              => __( 'Title', 'openplug-seo' ),
		'description'        => __( 'Description', 'openplug-seo' ),
		'words'              => __( 'Be found for', 'openplug-seo' ),
		'social_title'       => __( 'Title for social networks', 'openplug-seo' ),
		'social_description' => __( 'Description for social networks', 'openplug-seo' ),
		'image'              => __( 'Picture for social networks', 'openplug-seo' ),
		'canonical'          => __( 'Main address', 'openplug-seo' ),
		'noindex'            => __( 'Hidden from search engines', 'openplug-seo' ),
		'main_category'      => __( 'Main category', 'openplug-seo' ),
		'about'              => __( 'What the page is about', 'openplug-seo' ),
	);
	$words = static function ( $key, $value ) {
		if ( 'noindex' === $key && '' !== $value ) {
			return '1' === $value ? __( 'Yes', 'openplug-seo' ) : __( 'No', 'openplug-seo' );
		}
		if ( 'main_category' === $key ) {
			$term = $value ? get_term( (int) $value ) : null;
			return $term instanceof \WP_Term ? $term->name : '';
		}
		$about = 'about' === $key ? json_decode( $value, true ) : null;
		return $about ? implode( ', ', array_filter( $about, 'is_scalar' ) ) : $value;
	};
	$object = 'term' === $kind ? get_term( $id ) : get_post( $id );
	$page   = 'term' === $kind ? ( $object instanceof \WP_Term ? $object->name : '' ) : ( $object ? $object->post_title : '' );
	$was    = array();
	$lines  = array();
	foreach ( $values as $key => $value ) {
		$old = (string) get_metadata( $kind, $id, META . $key, true );
		if ( $old === (string) $value ) {
			continue;
		}
		$was[ $key ] = $old;
		if ( isset( $names[ $key ] ) ) {
			$lines[] = array( $names[ $key ], $words( $key, $old ), $words( $key, (string) $value ), $page );
		}
	}
	if ( $was ) {
		History::way( 'openplug-seo/put-fields', array( 'rows' => array( array( $kind, (int) $id, $was ) ) ), $lines, array( $kind . '-' . $id => $page ) );
	}
}

/**
 * Writes in the history the fields saved with a page.
 *
 * @param string $kind post or term.
 * @param int    $id   Its ID.
 */
function note_fields( $kind, $id ) {
	$url = 'term' === $kind ? get_edit_term_link( $id ) : get_edit_post_link( $id, 'raw' );
	History::note_message( __( 'Texts for search engines changed', 'openplug-seo' ), (string) $url );
}

/**
 * Puts back the fields of before.
 *
 * @param array $input rows: post or term, its ID, and the fields.
 * @return array|\WP_Error
 */
function put_fields( array $input ) {
	foreach ( $input['rows'] as $row ) {
		if ( ! current_user_can( 'term' === $row[0] ? 'edit_term' : 'edit_post', $row[1] ) ) {
			return new \WP_Error( 'openplug_not_allowed', __( 'The page is not there any more, or you are not allowed to change it. Nothing has changed.', 'openplug-seo' ), array( 'status' => 403 ) );
		}
	}
	foreach ( array_reverse( $input['rows'] ) as $row ) {
		store( $row[0], $row[1], $row[2] );
	}
	return array( 'done' => true );
}
