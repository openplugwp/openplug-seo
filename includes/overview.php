<?php
/**
 * First tab: how the site is doing, and what to fix.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_seo_check', __NAMESPACE__ . '\\handle_check' );
add_action( 'wp_ajax_openplug_seo_step', __NAMESPACE__ . '\\ajax_step' );

/**
 * How the site is doing, for the top of the page and for Home.
 *
 * @return array state, title, text, number, label, todo. For the page also counts, running and state of the check.
 */
function overview() {
	$counts = count_checks(); // First: it makes the table again, if it was lost.
	$check  = check_state();
	$now    = array(
		'state'   => 'good',
		'title'   => __( 'Everything is in order', 'openplug-seo' ),
		'text'    => __( 'Titles and descriptions are all there, and each page has its own.', 'openplug-seo' ),
		'number'  => $counts['all'] ? number_format_i18n( $counts['all'] - $counts['problems'] ) : '',
		/* translators: %s: number of pages. */
		'label'   => sprintf( _n( 'of %s page in order', 'of %s pages in order', $counts['all'], 'openplug-seo' ), number_format_i18n( $counts['all'] ) ),
		'todo'    => array_merge( problems(), site_checks() ),
		'counts'  => $counts,
		'running' => $check && 'done' !== $check['step'],
		'check'   => $check,
	);
	if ( $now['todo'] && 'off' !== $now['todo'][0]['state'] ) {
		$now['state'] = $now['todo'][0]['state'];
		$now['title'] = $now['todo'][0]['title'];
		$now['text']  = $now['todo'][0]['text'];
	} elseif ( $now['running'] ) {
		$now['state'] = 'off';
		$now['title'] = __( 'Looking at your pages', 'openplug-seo' );
		$now['text']  = __( 'You can close this page: the check goes on by itself.', 'openplug-seo' );
	} elseif ( $counts['problems'] ) {
		$now['state'] = 'warning';
		/* translators: %s: number of pages. */
		$now['title'] = sprintf( _n( '%s page can be better', '%s pages can be better', $counts['problems'], 'openplug-seo' ), number_format_i18n( $counts['problems'] ) );
		$now['text']  = __( 'Below is what was found, from what to look at first. The list follows your changes by itself.', 'openplug-seo' );
	} elseif ( ! $counts['all'] ) {
		$now['title'] = __( 'No page to look at yet', 'openplug-seo' );
		$now['text']  = __( 'As soon as you publish something, it is checked here.', 'openplug-seo' );
		$now['state'] = 'off';
	}
	if ( ! other_plugin() ) {
		foreach ( wp_list_filter( checks(), array( 'fix' => true ) ) as $name => $item ) {
			if ( $counts[ $name ] ) {
				$now['todo'][] = array(
					'state'  => 'headings' === $name ? 'off' : 'warning',
					'title'  => $item['label'],
					'text'   => $item['help'],
					'url'    => check_url( $name ),
					/* translators: %s: number of pages. */
					'button' => sprintf( _n( 'See %s page', 'See %s pages', $counts[ $name ], 'openplug-seo' ), number_format_i18n( $counts[ $name ] ) ),
				);
			}
		}
	}
	if ( ! other_plugin() && $counts['low_score'] ) {
		$now['todo'][] = array(
			'state'  => 'warning',
			'title'  => checks()['low_score']['label'],
			'text'   => checks()['low_score']['help'],
			'url'    => check_url( 'low_score' ),
			/* translators: %s: number of pages. */
			'button' => sprintf( _n( 'See %s page', 'See %s pages', $counts['low_score'], 'openplug-seo' ), number_format_i18n( $counts['low_score'] ) ),
		);
	} elseif ( ! other_plugin() && $counts['no_words'] && ! $counts['scored'] ) {
		$now['todo'][] = array(
			'state'  => 'off',
			'title'  => __( 'Give your pages a score', 'openplug-seo' ),
			'text'   => __( 'For the pages that matter, write what people would type to find them. Each one then gets a score, with what to change, the most useful first.', 'openplug-seo' ),
			'url'    => check_url( 'no_words' ),
			'button' => __( 'Choose the pages', 'openplug-seo' ),
		);
	}
	$rank = array(
		'bad'     => 0,
		'warning' => 1,
		'off'     => 2,
	);
	$rows = array();
	foreach ( $now['todo'] as $place => $item ) {
		$rows[ $rank[ $item['state'] ] * 100 + $place ] = $item;
	}
	ksort( $rows );
	$now['todo'] = array_values( $rows );
	return $now;
}

/**
 * Prints the tab.
 */
function render_overview() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( isset( $_GET['copy'] ) ) {
		render_copy();
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( isset( $_GET['links'] ) ) {
		render_linking( absint( $_GET['links'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$now    = overview();
	$counts = $now['counts'];
	$check  = $now['check'];
	$first  = $now['todo'] && in_array( $now['state'], array( 'bad', 'warning' ), true ) ? $now['todo'][0] : null;
	settings()->status(
		$now['state'],
		$now['title'],
		esc_html( $now['text'] ),
		array(
			/* translators: 1: number from 0 to 100, 2: number of pages. */
			__( 'SEO score', 'openplug-seo' )  => $counts['scored'] ? sprintf( _n( '%1$s of 100, on %2$s page', '%1$s of 100, on %2$s pages', $counts['scored'], 'openplug-seo' ), number_format_i18n( $counts['score'] ), number_format_i18n( $counts['scored'] ) ) : __( 'None yet', 'openplug-seo' ),
			__( 'Pages', 'openplug-seo' )      => number_format_i18n( $counts['all'] ),
			__( 'To look at', 'openplug-seo' ) => number_format_i18n( $counts['problems'] ),
			__( 'Last check', 'openplug-seo' ) => $check && $check['finished'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $check['finished'] ) : __( 'Not finished yet', 'openplug-seo' ),
		),
		function () use ( $first, $now ) {
			if ( $first && ! empty( $first['url'] ) ) {
				echo '<a class="button button-primary" href="' . esc_url( $first['url'] ) . '">' . esc_html( $first['button'] ) . '</a> ';
			}
			if ( ! $now['running'] ) {
				settings()->open_form( 'openplug_seo_check' );
				submit_button( __( 'Check again', 'openplug-seo' ), $first ? 'secondary' : 'primary', 'submit', false );
				echo '</form>';
			}
		}
	);
	if ( $now['running'] ) {
		render_job( 'openplug_seo_step', $check['total'] ? min( 99, (int) round( 100 * $check['done'] / $check['total'] ) ) : 0, progress_text( $check ), settings()->url( 'overview' ), __( 'The server stopped answering. The check goes on in the background.', 'openplug-seo' ), __( 'Pages checked', 'openplug-seo' ) );
	}
	if ( ! other_plugin() && ! one_more() ) {
		render_twice();
	}
	// What the title already says, with its button, is not said twice.
	settings()->todo( $first && $first['title'] === $now['title'] ? array_slice( $now['todo'], 1 ) : $now['todo'] );
	if ( ! $counts['all'] || other_plugin() ) {
		return;
	}
	render_live();
	settings()->open_panel( __( 'What else was looked for', 'openplug-seo' ), __( 'What is in order, and what is only good to know.', 'openplug-seo' ), true );
	echo '<div class="openplug-body"><ul class="openplug-seo-checks">';
	foreach ( checks() as $name => $item ) {
		$count = $counts[ $name ];
		if ( $item['fix'] && $count ) {
			continue;
		}
		/* translators: %s: number of pages. */
		$text = $count ? sprintf( _n( 'See %s page', 'See %s pages', $count, 'openplug-seo' ), number_format_i18n( $count ) ) : __( 'None', 'openplug-seo' );
		printf(
			'<li><span class="dashicons dashicons-%1$s" aria-hidden="true"></span><span><strong>%2$s</strong> %3$s</span><span>%4$s</span></li>',
			$item['fix'] ? 'yes-alt' : 'info-outline',
			esc_html( $item['label'] ),
			$count ? esc_html( $item['help'] ) : '',
			$count ? '<a href="' . esc_url( check_url( $name ) ) . '">' . esc_html( $text ) . '<span class="screen-reader-text">: ' . esc_html( $item['label'] ) . '</span></a>' : esc_html( $text ) // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped here.
		);
	}
	echo '</ul><p class="description">' . esc_html__( 'The check reads what is written in WordPress. What a theme, a page builder or another plugin adds only when the page is shown is seen by the look at the real pages, above.', 'openplug-seo' ) . '</p></div>';
	settings()->close_panel( true );
}

/**
 * Prints the notice for a home page with two of something, closed. The browser reads the home page and opens it:
 * a theme, or a plugin nobody has thought of, may write the same things as OPSeo.
 */
function render_twice() {
	wp_enqueue_script( 'openplug-seo-twice', plugins_url( 'twice.js', __FILE__ ), array(), VERSION, true );
	echo '<div class="notice notice-warning inline" id="openplug-seo-twice" role="status" data-home="' . esc_url( home_url( '/' ) ) . '" hidden><p><strong>' . esc_html__( 'Something else writes the same things as OPSeo', 'openplug-seo' ) . '</strong><br>' . esc_html__( 'Your home page has two titles, two descriptions or two canonical addresses, and Google chooses by itself. It can be another plugin, or the theme: turn off there what is about SEO. If you have just done it, empty the page cache.', 'openplug-seo' ) . '</p><p><a class="button" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Open the Plugins page', 'openplug-seo' ) . '</a></p></div>';
}

/**
 * What keeps the plugin from doing its work.
 *
 * @return array[] As Settings::todo() wants them.
 */
function problems() {
	$found = array();
	$state = copy_state();
	$other = active_other();
	$ready = $state && $state['finished'] && $other && $state['plugin'] === $other[0];
	if ( $other ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Another SEO plugin is active', 'openplug-seo' ),
			'text'   => $ready ? __( 'Its texts are already here. Turn it off, and OPSeo takes its place. Until then OPSeo prints nothing, so your pages never have two titles.', 'openplug-seo' ) : __( 'So that your pages never have two titles, OPSeo prints nothing. Copy its texts and settings, then turn it off.', 'openplug-seo' ),
			'url'    => settings()->url( 'overview', array( 'copy' => 1 ) + ( $ready || ( $state && ! $state['finished'] ) ? array() : array( 'again' => 1 ) ) ),
			'button' => $ready ? __( 'Turn it off', 'openplug-seo' ) : __( 'Copy its texts', 'openplug-seo' ),
		);
	} elseif ( one_more() ) {
		$silent  = other_plugin();
		$found[] = array(
			'state'  => 'warning',
			'title'  => $silent ? __( 'Another SEO plugin is active', 'openplug-seo' ) : __( 'Two SEO plugins write on your pages', 'openplug-seo' ),
			'text'   => $silent ? __( 'So that your pages never have two titles, OPSeo prints nothing. Keep the one you prefer, and turn the other off.', 'openplug-seo' ) : __( 'Google finds the same things twice, such as two descriptions, and chooses by itself. Keep the one you prefer, and turn the other off.', 'openplug-seo' ),
			'url'    => admin_url( 'plugins.php' ),
			'button' => __( 'Open the Plugins page', 'openplug-seo' ),
		);
	}
	if ( ! $other && $state && ! $state['finished'] ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Copying your texts', 'openplug-seo' ),
			'text'   => __( 'It goes on by itself, also with this page closed.', 'openplug-seo' ),
			'url'    => settings()->url( 'overview', array( 'copy' => 1 ) ),
			'button' => __( 'See how far it is', 'openplug-seo' ),
		);
	}
	if ( ! get_option( 'blog_public' ) ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Search engines are asked to stay away', 'openplug-seo' ),
			'text'   => __( 'This is true for the whole site, whatever you choose here. Right for a site in the making: when it is ready, turn it off in the Reading settings.', 'openplug-seo' ),
			'url'    => admin_url( 'options-reading.php' ),
			'button' => __( 'Open the Reading settings', 'openplug-seo' ),
		);
	}
	if ( ! empty( count_checks()['lost'] ) ) {
		$found[] = array(
			'state' => 'warning',
			'title' => __( 'The list of your pages is missing', 'openplug-seo' ),
			'text'  => __( 'The database did not let OPSeo make its table: ask your host if its user can create tables. Titles, descriptions and the rest work all the same.', 'openplug-seo' ),
		);
	}
	$gone = $other || one_more() ? array() : gone();
	if ( $gone ) {
		$found[] = array(
			'state'  => 'bad',
			'title'  => gone_title( $gone ),
			'text'   => gone_names( $gone ),
			'url'    => settings()->url( 'overview' ) . '#openplug-seo-live',
			'button' => __( 'See why', 'openplug-seo' ),
		);
	}
	return $found;
}

/**
 * What can be better for the whole site. Shown only when it is.
 *
 * @return array[] As Settings::todo() wants them.
 */
function site_checks() {
	$found = array();
	// A page chosen as home is in the list of the pages. The one with the latest posts is not.
	if ( ! other_plugin() && 'page' !== get_option( 'show_on_front' ) && '' === fill_with( (string) settings()->get( 'home_description' ), site_values() ) ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Your home page has no description', 'openplug-seo' ),
			'text'   => __( 'Say in one or two sentences what you do and where: it is the first thing people read about you in Google.', 'openplug-seo' ),
			'url'    => settings()->url( 'settings' ) . '#openplug-home-description',
			'button' => __( 'Write it', 'openplug-seo' ),
		);
	}
	$counts = count_checks();
	if ( ! other_plugin() && ! empty( $counts['lonely'] ) ) {
		$found[] = array(
			'state'  => 'off',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( 'No other page links to %s page', 'No other page links to %s pages', $counts['lonely'], 'openplug-seo' ), number_format_i18n( $counts['lonely'] ) ),
			'text'   => __( 'A link from a page that talks about something close helps people and search engines find it. OPSeo looks for the places where it fits.', 'openplug-seo' ),
			'url'    => check_url( 'lonely' ),
			'button' => __( 'See which', 'openplug-seo' ),
		);
	}
	if ( 'LocalBusiness' === settings()->get( 'entity' ) && null === week() ) {
		$found[] = array(
			'state'  => 'off',
			'title'  => __( 'Say when you are open', 'openplug-seo' ),
			'text'   => __( 'People look for it before coming. You write it once, for search engines and for your pages.', 'openplug-seo' ),
			'url'    => settings()->url( 'settings' ) . '#openplug-group-hours',
			'button' => __( 'Write the hours', 'openplug-seo' ),
		);
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Addresses made of numbers', 'openplug-seo' ),
			'text'   => __( 'Addresses with words, such as /our-wines/, say what is on the page. Better to choose them while the site is new.', 'openplug-seo' ),
			'url'    => admin_url( 'options-permalink.php' ),
			'button' => __( 'Choose the addresses', 'openplug-seo' ),
		);
	}
	if ( in_array( get_option( 'blogdescription' ), array( 'Just another WordPress site', __( 'Just another WordPress site' ) ), true ) ) { // phpcs:ignore WordPress.WP.I18n -- The text of WordPress.
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'The tagline is still the one of WordPress', 'openplug-seo' ),
			'text'   => __( 'Say in a few words what the site is about.', 'openplug-seo' ),
			'url'    => admin_url( 'options-general.php' ),
			'button' => __( 'Write the tagline', 'openplug-seo' ),
		);
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( settings()->get( 'robots' ) && file_exists( get_home_path() . 'robots.txt' ) ) {
		$found[] = array(
			'state'  => 'warning',
			'title'  => __( 'Your lines for robots.txt are not used', 'openplug-seo' ),
			'text'   => __( 'There is a file with that name in the folder of the site, and it comes first. Add your lines there, or delete it.', 'openplug-seo' ),
			'url'    => home_url( '/robots.txt' ),
			'button' => __( 'See the file', 'openplug-seo' ),
		);
	}
	$copy = copy_state();
	if ( $copy && $copy['finished'] && empty( $copy['seen'] ) && ( $copy['lost'] || $copy['left'] ) ) {
		$found[] = array(
			'state'  => 'off',
			'title'  => __( 'Not everything could be copied', 'openplug-seo' ),
			'text'   => __( 'A few texts of the other SEO plugin need a look.', 'openplug-seo' ),
			'url'    => settings()->url( 'overview', array( 'copy' => 1 ) ),
			'button' => __( 'See which', 'openplug-seo' ),
		);
	}
	$others = other_plugin() ? array() : others_here();
	if ( $others && null !== settings()->get( '_setup' ) && ! $copy ) {
		$found[] = array(
			'state'  => 'off',
			'title'  => __( 'Another SEO plugin left its texts here', 'openplug-seo' ),
			'text'   => __( 'Titles and descriptions written with it are still in the database.', 'openplug-seo' ),
			'url'    => settings()->url( 'overview', array( 'copy' => 1 ) ),
			'button' => __( 'Copy its texts', 'openplug-seo' ),
		);
	} elseif ( $others && settings()->get( 'sitemap' ) && ! settings()->get( 'sitemap_old' ) ) {
		$found[] = array(
			'state'  => 'off',
			'title'  => __( 'The old address of the sitemap gives an error', 'openplug-seo' ),
			'text'   => __( 'You used another SEO plugin before, and Google may still look for the list of your pages where it was. OPSeo can lead it to the new one.', 'openplug-seo' ),
			'url'    => wp_nonce_url( admin_url( 'admin-post.php?action=openplug_seo_sitemap' ), 'openplug_seo_sitemap' ),
			'button' => __( 'Lead it to the new one', 'openplug-seo' ),
		);
	}
	if ( ! other_plugin() && get_option( 'blog_public' ) && '' === google()['account'] ) {
		$found[] = array(
			'state'  => 'off',
			'title'  => __( 'See what people type to find you', 'openplug-seo' ),
			'text'   => __( 'Connect Search Console: clicks, place and searches appear beside your pages.', 'openplug-seo' ),
			'url'    => settings()->url( 'google' ),
			'button' => __( 'How to connect it', 'openplug-seo' ),
		);
	}
	return $found;
}

/**
 * How far the check is, in words.
 *
 * @param array $state From check_state().
 * @return string
 */
function progress_text( array $state ) {
	/* translators: 1: pages checked, 2: all pages. */
	return sprintf( __( '%1$s of %2$s pages', 'openplug-seo' ), number_format_i18n( min( $state['done'], $state['total'] ) ), number_format_i18n( $state['total'] ) );
}

/**
 * Starts the check again.
 */
function handle_check() {
	settings()->verify( 'openplug_seo_check' );
	start_check();
	settings()->finish( 'overview' );
}

/**
 * Goes on with the check while the page is open.
 */
function ajax_step() {
	check_ajax_referer( 'openplug_seo_step' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error(
			array(
				'done'     => false,
				'progress' => 0,
				'message'  => __( 'You are not allowed to do this.', 'openplug-seo' ),
			),
			403
		);
	}
	$state = check_pages( 2 );
	wp_send_json_success(
		array(
			'done'     => ! $state || 'done' === $state['step'],
			'progress' => $state && $state['total'] ? min( 100, (int) round( 100 * $state['done'] / $state['total'] ) ) : 100,
			'message'  => $state ? progress_text( $state ) : '',
		)
	);
}
