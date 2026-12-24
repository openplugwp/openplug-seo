<?php
/**
 * The first steps: the texts of the plugin used before, who runs the site, and how the home page looks in Google.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the first steps. See Settings::render_setup().
 *
 * @return array
 */
function setup_steps() {
	$steps = array(
		'copy' => array(
			'short'  => __( 'Your texts', 'openplug-seo' ),
			'title'  => __( 'Bring your texts with you', 'openplug-seo' ),
			'text'   => esc_html__( 'This site had another SEO plugin. What you wrote there can come here, so that Google goes on reading what it reads today.', 'openplug-seo' ),
			'render' => function () {
				render_choice( others_here(), true );
			},
			'save'   => function () {
				copy_from_form();
				return array();
			},
			'button' => __( 'Copy and go on', 'openplug-seo' ),
			'skip'   => __( 'Start from nothing', 'openplug-seo' ),
		),
		'who'  => array(
			'short'  => __( 'Who you are', 'openplug-seo' ),
			'title'  => __( 'Who runs the site?', 'openplug-seo' ),
			'text'   => esc_html__( 'Search engines may show it next to your results. Visitors don\'t see it on the pages.', 'openplug-seo' ),
			'before' => __NAMESPACE__ . '\\render_copied',
			'fields' => array(
				'entity' => array( 'label' => __( 'The site belongs to', 'openplug-seo' ) ),
				'name'   => array( 'placeholder' => plain( get_bloginfo( 'name', 'display' ) ) ),
				'logo'   => array( 'help' => __( 'If you have one at hand.', 'openplug-seo' ) ),
			),
		),
		'home' => array(
			'short'  => __( 'Your home page', 'openplug-seo' ),
			'title'  => __( 'How your home page looks in Google', 'openplug-seo' ),
			'text'   => '<span class="hide-if-no-js">' . esc_html__( 'Click to add a piece, and write what you like around it. Say what you do and where: it is what people search for.', 'openplug-seo' ) . '</span>',
			'fields' => array(
				'home_title'       => array( 'label' => __( 'Title', 'openplug-seo' ) ),
				'home_description' => array( 'label' => __( 'Description', 'openplug-seo' ) ),
			),
			'done'   => other_plugin() ? __( 'Your choices are saved. One thing left, right below: another SEO plugin is still active, and until it is off OPSeo prints nothing.', 'openplug-seo' ) : __( 'Done. This page always says how your site stands, and what can be better when you have time.', 'openplug-seo' ),
		),
	);
	if ( ! in_setup() || ( ! others_here() && ! copy_state() ) ) {
		unset( $steps['copy'] );
	}
	return $steps;
}

/**
 * Whether this request is about our page or its steps. Elsewhere nobody needs to know which other plugins were here.
 *
 * @return bool
 */
function in_setup() {
	// phpcs:disable WordPress.Security.NonceVerification -- Only a name.
	$page   = isset( $_GET['page'] ) ? $_GET['page'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	$action = isset( $_POST['action'] ) ? $_POST['action'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	// phpcs:enable
	return 'openplug-seo' === $page || 'openplug-seo-setup' === $action;
}

/**
 * Says what the step before has copied.
 */
function render_copied() {
	$state = copy_state();
	if ( ! $state ) {
		return;
	}
	if ( ! $state['finished'] ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Your texts are being copied. It goes on by itself: you can go on too.', 'openplug-seo' ) . '</p></div>';
		return;
	}
	echo '<div class="notice notice-success inline"><p>' . esc_html( copy_words( $state ) );
	if ( $state['lost'] || $state['left'] ) {
		echo ' <a href="' . esc_url( settings()->url( 'overview', array( 'copy' => 1 ) ) ) . '">' . esc_html__( 'Some things need a look', 'openplug-seo' ) . '</a>. ' . esc_html__( 'You find them again on the first page of OPSeo.', 'openplug-seo' );
	}
	echo '</p></div>';
}
