<?php
/**
 * Removes settings, lists and the fields of posts and terms.
 *
 * @package OpenPlug\Seo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	global $wpdb;
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		delete_option( 'openplug_seo' );
		delete_option( 'openplug_seo_check' );
		delete_option( 'openplug_seo_copy' );
		delete_option( 'openplug_seo_visit' );
		delete_option( 'openplug_seo_visited' );
		delete_option( 'openplug_seo_google' );
		// phpcs:disable WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_seo_pages" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_seo_pictures" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_seo_links" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_seo_searches" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_openplug\_seo\_%' OR option_name LIKE '\_transient\_timeout\_openplug\_seo\_%' OR option_name LIKE 'openplug\_seo\_pictures%'" );
		// phpcs:enable
		foreach ( array( 'title', 'description', 'social_title', 'social_description', 'image', 'image_id', 'canonical', 'noindex', 'words', 'main_category', 'about', 'decoration' ) as $key ) {
			delete_metadata( 'post', 0, '_openplug_seo_' . $key, '', true );
			delete_metadata( 'term', 0, '_openplug_seo_' . $key, '', true );
		}
		foreach ( array( 'openplug_seo_check', 'openplug_seo_copy', 'openplug_seo_pictures', 'openplug_seo_visit', 'openplug_seo_watch', 'openplug_seo_google' ) as $job ) {
			wp_clear_scheduled_hook( $job );
		}
		$site && restore_current_blog();
	}
} )();
