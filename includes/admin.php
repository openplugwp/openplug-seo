<?php
/**
 * Settings page.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

add_filter( 'pre_update_option_openplug_seo', __NAMESPACE__ . '\\find_image' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\show_tab', 20 );

/**
 * On a phone the tabs are wider than the screen: brings in sight the one that is open, without moving the page.
 */
function show_tab() {
	wp_add_inline_script( 'openplug-seo-settings', "( () => { const tab = document.querySelector( '.openplug .nav-tab-active' ), row = tab?.parentElement; if ( row ) { const a = tab.getBoundingClientRect(), b = row.getBoundingClientRect(); if ( a.left < b.left || a.right > b.right ) { row.scrollLeft += a.left + a.width / 2 - b.left - b.width / 2; } } } )();" );
}

/**
 * Remembers which file of the Media Library the default picture is, for its size and
 * alternative text. Looking for it on every page would be slow.
 *
 * @param mixed $values Settings about to be saved.
 * @return mixed
 */
function find_image( $values ) {
	if ( is_array( $values ) ) {
		$values['image_id'] = empty( $values['image'] ) ? 0 : attachment_url_to_postid( $values['image'] );
		foreach ( isset( $values['_lang'] ) && is_array( $values['_lang'] ) ? $values['_lang'] : array() as $language => $texts ) {
			$values['_lang'][ $language ]['image_id'] = empty( $texts['image'] ) ? 0 : attachment_url_to_postid( $texts['image'] );
		}
	}
	return $values;
}

/**
 * Describes the settings page.
 *
 * @return array
 */
function settings_page() {
	$local   = array( 'local' => true ); // Not for another site.
	$each    = array( 'translate' => true ); // On a site with more languages, a text for each.
	$types   = array();
	$taxes   = array();
	$content = array();
	$pieces  = '<span class="hide-if-js">' . __( 'Write your own text, and pieces that change with the page: <code>{title}</code> <code>{site}</code> <code>{tagline}</code> <code>{sep}</code> <code>{category}</code> <code>{categories}</code> <code>{author}</code> <code>{date}</code> <code>{year}</code> <code>{excerpt}</code>', 'openplug-seo' ) . '</span><span class="hide-if-no-js">' . esc_html__( 'Click to add a piece, and write what you like around it. Below is how it looks in Google.', 'openplug-seo' ) . '</span>';
	$pair    = function ( $key, $name ) use ( $each ) {
		return array(
			'title_' . $key       => array(
				'type'        => 'text',
				/* translators: %s: content type, such as Posts. */
				'label'       => sprintf( __( '%s: title', 'openplug-seo' ), $name ),
				'placeholder' => '{title} {sep} {site}',
			) + $each,
			'description_' . $key => array(
				'type'        => 'text',
				/* translators: %s: content type, such as Posts. */
				'label'       => sprintf( __( '%s: description', 'openplug-seo' ), $name ),
				'placeholder' => '{excerpt}',
			) + $each,
		);
	};
	$archives = array();
	foreach ( post_types() as $type ) {
		$types[ $type->name ] = $type->labels->name;
		$content             += $pair( 'type_' . $type->name, $type->labels->name );
		if ( $type->has_archive ) {
			/* translators: %s: content type, such as Products. */
			$archives += $pair( 'archive_' . $type->name, sprintf( __( '%s, the whole list', 'openplug-seo' ), $type->labels->name ) );
		}
	}
	foreach ( taxonomies() as $taxonomy ) {
		$taxes[ $taxonomy->name ] = $taxonomy->labels->name;
		$archives                += $pair( 'tax_' . $taxonomy->name, $taxonomy->labels->name );
	}
	$archives += $pair( 'author', __( 'Author pages', 'openplug-seo' ) );

	$text  = function ( $label, $help = '', $type = 'text' ) {
		return array_filter(
			array(
				'type'  => $type,
				'label' => $label,
				'help'  => $help,
			)
		);
	};

	// People often paste the whole tag: the code is in its "content".
	$verification = array(
		'sanitize' => function ( $value ) {
			$value = is_string( $value ) ? $value : '';
			return sanitize_text_field( preg_match( '/content\s*=\s*["\']([^"\']+)/i', $value, $match ) ? $match[1] : $value );
		},
	);

	return array(
		'name'     => 'OPSeo',
		'title'    => __( 'SEO', 'openplug-seo' ),
		'menu'     => __( 'SEO', 'openplug-seo' ),
		'main'     => array( 28, 'M8 2a6 6 0 1 0 3.600 10.800l4.300 4.300a1 1 0 0 0 1.400-1.400l-4.300-4.300A6 6 0 0 0 8 2zm0 2a4 4 0 1 1 0 8 4 4 0 0 1 0-8zM5.800 8.500h1.200v1.500H5.800zM7.600 7h1.200v3H7.600zM9.400 5.500h1.200V10H9.400z' ),
		'overview' => __NAMESPACE__ . '\\overview',
		'setup'    => setup_steps(),
		'intro'    => esc_html__( 'What search engines and social networks read about your pages.', 'openplug-seo' ),
		'tabs'     => array(
			'overview' => array(
				'title'  => __( 'Overview', 'openplug-seo' ),
				'render' => __NAMESPACE__ . '\\render_overview',
			),
			'pages'    => array(
				'title'  => __( 'Titles and descriptions', 'openplug-seo' ),
				'render' => __NAMESPACE__ . '\\render_texts',
			),
			'pictures' => array(
				'title'  => __( 'Pictures', 'openplug-seo' ),
				'render' => __NAMESPACE__ . '\\render_gallery',
			),
			'google'   => array(
				'title'  => __( 'Google', 'openplug-seo' ),
				'render' => __NAMESPACE__ . '\\render_google',
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-seo' ),
				'sections' => array(
					array(
						'title'  => __( 'Home page', 'openplug-seo' ),
						'text'   => $pieces,
						'fields' => array(
							'home_title'       => $local + $each + $text( __( 'Home page title', 'openplug-seo' ) ),
							'home_description' => $local + $each + $text( __( 'Home page description', 'openplug-seo' ), __( 'One or two sentences: it is the text under the title in the results.', 'openplug-seo' ) ),
							'separator'        => array(
								'type'    => 'select',
								'label'   => __( 'Separator', 'openplug-seo' ),
								'options' => array_combine( SEPARATORS, SEPARATORS ),
								'help'    => __( 'The sign between two pieces, on every page.', 'openplug-seo' ),
							),
						),
					),
					array(
						'title'  => __( 'Posts and pages', 'openplug-seo' ),
						'text'   => __( 'For those without their own title and description.', 'openplug-seo' ),
						'fields' => $content,
					),
					array(
						'title'  => __( 'Categories and other archives', 'openplug-seo' ),
						'text'   => __( 'The pages that list your content.', 'openplug-seo' ),
						'closed' => true,
						'fields' => $archives,
					),
					array(
						'title'  => __( 'Who runs the site', 'openplug-seo' ),
						'text'   => __( 'Search engines may show it next to your results. Visitors don\'t see it on the pages. Empty fields are left out.', 'openplug-seo' ),
						'fields' => array(
							'schema'   => array(
								'type'  => 'checkbox',
								'label' => __( 'Structured data', 'openplug-seo' ),
								'text'  => __( 'Tell search engines who runs the site and what each page is', 'openplug-seo' ),
							),
							'entity'   => array(
								'type'    => 'radio',
								'label'   => __( 'The site belongs to', 'openplug-seo' ),
								'options' => array(
									'Organization'  => __( 'An organization or company', 'openplug-seo' ),
									'LocalBusiness' => __( 'A business with a place to visit', 'openplug-seo' ),
									'Person'        => __( 'A person', 'openplug-seo' ),
								),
							),
							'business' => array(
								'type'    => 'select',
								'label'   => __( 'Kind of business', 'openplug-seo' ),
								'options' => businesses(),
								'help'    => __( 'The more precise, the better search engines know when to show you.', 'openplug-seo' ),
								'when'    => array( 'entity' => array( 'LocalBusiness' ) ),
							),
							'name'     => $local + $each + $text( __( 'Name', 'openplug-seo' ), __( 'Empty: the name of the site.', 'openplug-seo' ) ),
							'logo'     => $local + $text( __( 'Logo or portrait', 'openplug-seo' ), '', 'url' ),
							'profiles' => $local + $text( __( 'Social profiles', 'openplug-seo' ), __( 'One address per line.', 'openplug-seo' ), 'lines' ),
						),
					),
					array(
						'title'  => __( 'Contacts', 'openplug-seo' ),
						'text'   => __( 'Only what you want everybody to know.', 'openplug-seo' ),
						'closed' => true,
						'fields' => array(
							'phone'    => $local + $text( __( 'Phone', 'openplug-seo' ) ),
							'email'    => $local + $text( __( 'Email', 'openplug-seo' ), '', 'email' ),
							'street'   => $local + $text( __( 'Street and number', 'openplug-seo' ) ),
							'postcode' => $local + $text( __( 'Postcode', 'openplug-seo' ) ),
							'city'     => $local + $text( __( 'City', 'openplug-seo' ) ),
							'region'   => $local + $text( __( 'Region or state', 'openplug-seo' ) ),
							'country'  => $local + $text( __( 'Country', 'openplug-seo' ), __( 'Two letters, such as IT or US.', 'openplug-seo' ) ),
						),
					),
					array(
						'id'     => 'hours',
						'title'  => __( 'Opening hours', 'openplug-seo' ),
						'text'   => 'LocalBusiness' === settings()->get( 'entity' ) ? __( 'For search engines and maps. To show them to visitors too, with your contacts, add the block "Hours and contacts" to a page, or write <code>[openplug_business]</code>.', 'openplug-seo' ) : __( 'For a business with a place to visit: choose it above, in Who runs the site.', 'openplug-seo' ),
						'closed' => 'LocalBusiness' !== settings()->get( 'entity' ),
						'fields' => business_fields(),
					),
					array(
						'title'  => __( 'Previews on social networks', 'openplug-seo' ),
						'text'   => __( 'The box with title, text and picture that appears when someone shares a page.', 'openplug-seo' ),
						'fields' => array(
							'social'    => array(
								'type'  => 'checkbox',
								'label' => __( 'Previews', 'openplug-seo' ),
								'text'  => __( 'Give social networks and chats a title, a text and a picture', 'openplug-seo' ),
							),
							'image'     => $local + $each + array( 'when' => array( 'social' => array( 1 ) ) ) + $text( __( 'Default picture', 'openplug-seo' ), __( '1200 by 630 pixels. Used when a page has no picture of its own.', 'openplug-seo' ), 'url' ),
							'x_account' => $local + array( 'when' => array( 'social' => array( 1 ) ) ) + $text( __( 'X account', 'openplug-seo' ), __( 'Such as @example.', 'openplug-seo' ) ),
						),
					),
					array(
						'id'     => 'hide',
						'title'  => __( 'Hide from search engines', 'openplug-seo' ),
						'text'   => __( 'What you choose here disappears from the results. To hide a single page, or to show one of a kind you hide, click its state in the list of pages.', 'openplug-seo' ),
						'fields' => array(
							'noindex_types'  => array(
								'type'    => 'checks',
								'label'   => __( 'Content to hide', 'openplug-seo' ),
								'options' => $types,
							),
							'noindex_taxes'  => array(
								'type'    => 'checks',
								'label'   => __( 'Archives to hide', 'openplug-seo' ),
								'options' => $taxes,
							),
							'noindex_author' => array(
								'type'  => 'checkbox',
								'label' => __( 'Author pages', 'openplug-seo' ),
								'text'  => __( 'Hide the lists of what each author wrote', 'openplug-seo' ),
								'help'  => __( 'On a site with one author, they repeat the blog.', 'openplug-seo' ),
							),
							'noindex_date'   => array(
								'type'  => 'checkbox',
								'label' => __( 'Date archives', 'openplug-seo' ),
								'text'  => __( 'Hide the lists by year, month and day', 'openplug-seo' ),
							),
							'watch'          => array(
								'type'  => 'checkbox',
								'label' => __( 'Pages that disappear', 'openplug-seo' ),
								'text'  => __( 'Open some of my pages every week, and warn me if one is out of the results without my knowing', 'openplug-seo' ),
								'help'  => __( 'A plugin, the theme or the server can hide a page. It opens the home page and those changed lately, one at a time, slowly.', 'openplug-seo' ),
							),
						),
					),
					array(
						'title'  => __( 'Sitemap', 'openplug-seo' ),
						'text'   => __( 'The list of your pages, so that search engines find them all.', 'openplug-seo' ),
						'fields' => array(
							'sitemap'       => array(
								'type'  => 'checkbox',
								'label' => __( 'Sitemap', 'openplug-seo' ),
								'text'  => __( 'Offer a sitemap to search engines', 'openplug-seo' ),
								'help'  => '<a href="' . esc_url( home_url( '/wp-sitemap.xml' ) ) . '">' . esc_html( home_url( '/wp-sitemap.xml' ) ) . '</a>',
							),
							'sitemap_old'   => array(
								'type'  => 'checkbox',
								'label' => __( 'Old address', 'openplug-seo' ),
								'text'  => __( 'Lead the address used by another SEO plugin to this one', 'openplug-seo' ),
								'help'  => __( 'Such as /sitemap_index.xml. For who has used another plugin before: Google still knows it.', 'openplug-seo' ),
								'when'  => array( 'sitemap' => array( 1 ) ),
							),
							'sitemap_users' => array(
								'type'  => 'checkbox',
								'label' => __( 'Authors in the sitemap', 'openplug-seo' ),
								'text'  => __( 'List author pages too', 'openplug-seo' ),
								'when'  => array(
									'sitemap'        => array( 1 ),
									'noindex_author' => array( 0 ),
								),
							),
						),
					),
					array(
						'title'  => __( 'Prove that the site is yours', 'openplug-seo' ),
						'text'   => __( 'Search engines ask for it before showing you their reports. Paste the code, or the whole tag they give you.', 'openplug-seo' ),
						'closed' => true,
						'fields' => array(
							'google'    => $local + $verification + $text( __( 'Google code', 'openplug-seo' ) ),
							'bing'      => $local + $verification + $text( __( 'Bing code', 'openplug-seo' ) ),
							'pinterest' => $local + $verification + $text( __( 'Pinterest code', 'openplug-seo' ) ),
							'yandex'    => $local + $verification + $text( __( 'Yandex code', 'openplug-seo' ) ),
						),
					),
					array(
						'title'  => __( 'Advanced', 'openplug-seo' ),
						'text'   => __( 'Lines to add to robots.txt.', 'openplug-seo' ),
						'closed' => true,
						'fields' => array(
							'robots' => $local + $text( __( 'Lines for robots.txt', 'openplug-seo' ), '<a href="' . esc_url( home_url( '/robots.txt' ) ) . '">' . esc_html( home_url( '/robots.txt' ) ) . '</a>', 'textarea' ) + array( 'sanitize' => __NAMESPACE__ . '\\clean_robots' ),
						),
					),
				),
				'render'   => __NAMESPACE__ . '\\render_after',
			),
		),
	);
}

/**
 * Cleans the lines for robots.txt. What WordPress does for a text deletes what follows a %, so
 * "Disallow: /%C3%A9/" would hide the whole site.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function clean_robots( $value ) {
	$text = is_string( $value ) ? wp_strip_all_tags( wp_check_invalid_utf8( str_replace( array( "\r\n", "\r" ), "\n", $value ) ) ) : '';
	return trim( preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]+/', ' ', $text ) );
}

/**
 * Prints what comes after the settings: the way to the texts of another plugin, and what the title builder needs.
 */
function render_after() {
	settings()->open_panel( __( 'Copy from another SEO plugin', 'openplug-seo' ), __( 'If you used one before, its texts and settings are still in the database.', 'openplug-seo' ), true, 'openplug-group-copy' );
	echo '<div class="openplug-body"><p>' . esc_html__( 'Titles, descriptions, social texts and pictures, canonical addresses, what is hidden, the patterns and who runs the site. What you already wrote here stays as it is.', 'openplug-seo' ) . '</p><p><a class="button" href="' . esc_url( settings()->url( 'overview', array( 'copy' => 1 ) ) ) . '">' . esc_html__( 'See what there is to copy', 'openplug-seo' ) . '</a></p></div>';
	settings()->close_panel( true );
}
