<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Texts and settings of the SEO plugin at work, or of the one that was.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	$found = others_here();
	$state = copy_state();
	$moves = array();
	$from  = $state && isset( $found[ $state['plugin'] ] ) ? $state['plugin'] : (string) array_key_first( $found ); // Only one wrote what Google reads.
	foreach ( $found as $id => $name ) {
		$move = array(
			'name'  => $name,
			'files' => others()[ $id ]['files'],
			'after' => static function () {
				delete_transient( 'openplug_seo_repaired' ); // See repair_addresses().
				start_check();
			},
		);
		if ( $id === $from ) {
			$mine  = $state && $id === $state['plugin'] ? $state : null;
			$lost  = $mine ? array_intersect_key( left_words(), $mine['left'] ) : array();
			if ( function_exists( '\\OpenPlug\\Forward\\settings' ) ) {
				unset( $lost['redirects'] ); // They go there.
			}
			$move += array(
				'what'     => __( 'Titles, descriptions and settings for search engines', 'openplug-seo' ),
				'left'     => $mine && $mine['finished'] ? 0 : 1,
				'progress' => $mine && ! $mine['finished'] ? copy_progress( $mine ) : null,
				'said'     => $mine ? copy_words( $mine ) : __( 'What you already wrote in OPSeo stays as it is. The old address of the sitemap leads to the new one.', 'openplug-seo' ),
				'url'      => $mine ? settings()->url( 'overview' ) : '',
				'lost'     => array_values( $lost ),
				'copy'     => static function () use ( $id ) {
					$state = copy_state();
					if ( ! $state || $id !== $state['plugin'] ) {
						start_copy( $id, true );
					}
					$state = run_copy( 4 );
					if ( ! $state || ! $state['finished'] ) {
						usleep( 200000 ); // Somebody else may be at it.
						return false;
					}
					return true;
				},
			);
		}
		$moves[ $id ] = $move;
	}
	return $moves;
}
