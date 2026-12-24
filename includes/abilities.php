<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Seo
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

/** Pages changed by one request at most. */
const AT_ONCE = 200;

/**
 * The actions of this plugin, besides those every plugin has.
 *
 * @return array[]
 */
function actions() {
	$id = array(
		'type'        => 'string',
		'pattern'     => '^(post|term)-[0-9]+$',
		'description' => 'The id given by list-pages: post-12 for a post, page or product, term-5 for a category or tag.',
	);
	return array(
		'list-pages'        => array(
			'label'       => __( 'Pages, with their titles and descriptions', 'openplug-seo' ),
			'description' => 'Lists the published pages with the title and description search engines read, and what can be better on each. Use "show" to find what to work on, such as no_description or same_title.',
			'input'       => array(
				'show'   => array(
					'type'        => 'string',
					'enum'        => array_merge( array( 'all' ), array_keys( checks() ) ),
					'description' => 'Only the pages where a check found something. ' . implode( ' ', array_map( static function ( $name, $check ) { return $name . ': ' . $check['label'] . '.'; }, array_keys( checks() ), checks() ) ),
				),
				'type'   => array(
					'type'        => 'string',
					'enum'        => array_merge( array( 'all' ), array_keys( kinds() ) ),
					'description' => 'Only one kind of page.',
				),
				'language' => array(
					'type'        => 'string',
					'description' => 'Code of a language of the site, such as it, on a site with more than one.',
				),
				'search' => array(
					'type'        => 'string',
					'description' => 'Words in the name, title or description.',
				),
				'page'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Which piece of the list, from 1.',
				),
				'size'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 100,
					'description' => 'Pages in each piece. 50 if you do not say.',
				),
			),
			'returns'     => 'total, page, more (whether there is another piece), checking (true while the site is still being read, so the list is not complete), site_score (average, null when no page has one), and pages: id, name, type, language, address, words (what the page wants to be found for), score (0 to 100, null without words), title and description as search engines read them, written (which of the two are written by hand; the others are made automatically), problems, hidden.',
			'example'     => array( 'show' => 'no_description' ),
			'run'         => __NAMESPACE__ . '\\list_pages',
		),
		'get-page'          => array(
			'label'       => __( 'One page, with its text', 'openplug-seo' ),
			'description' => 'Everything about one page: the texts written by hand, the automatic ones, what search engines and social networks read, and the beginning of the text of the page. Read it before writing a title or a description, so that they say what the page says.',
			'input'       => array(
				'id'      => $id,
				'address' => array(
					'type'        => 'string',
					'description' => 'Its address, instead of the id.',
				),
			),
			'returns'     => 'id, name, address, language, words (what it wants to be found for), score (0 to 100, or null without words), to_do (what can be better, the most useful first, with the points it gives back), own (written by hand, empty when there is none), automatic, shown, search_engines (automatic, hide or show), hidden, text; for a post also categories (id, name, main: the one in its path), about (what describe-page has written, or null) with about_state in words, and linked_from (how many pages link to it).',
			'run'         => __NAMESPACE__ . '\\read_one_page',
		),
		'google-searches'   => array(
			'label'       => __( 'What people type in Google to find the site', 'openplug-seo' ),
			'description' => 'The numbers of Search Console of the last four weeks: how the whole site does, the pages, and the words people typed. "near" gives the searches where the site is shown just below the first results: improving those pages brings the most. Use the words of a page to choose its "words" in write-pages. If it is not connected, the person connects it on the page given: the key is theirs, do not ask for it.',
			'input'       => array(
				'show' => array(
					'type'        => 'string',
					'enum'        => array( 'near', 'pages', 'searches' ),
					'description' => 'near (if you do not say); pages: the pages with more clicks; searches: all the words, the ones with more clicks first.',
				),
				'id'   => array( 'description' => 'Only the words of one page: post-12.' ) + $id,
				'size' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => '50 if you do not say.',
				),
			),
			'returns'     => 'connected, page (where the person connects it), error (of the last reading, or empty), from, to, total and before (clicks, shown, place), and rows: address, words (empty for a whole page), clicks, clicks_before (only for a whole page), shown (times in the results), place (average, 1 is the first).',
			'run'         => __NAMESPACE__ . '\\google_searches',
		),
		'write-pages'       => array(
			'label'       => __( 'Write titles and descriptions', 'openplug-seo' ),
			'told'        => __( 'Titles and descriptions written', 'openplug-seo' ),
			'description' => 'Writes the texts of one or many pages. Send only what changes; an empty text goes back to the automatic one. Good titles are under about 60 characters, descriptions under about 155, in the language of the page, each different from the others and true to what the page says. "words" is the search the page should be found with: it gives the page its score, which get-page explains. Never repeat words only to raise the score: the text must read well. Pieces that change with the page can be used: {title} {site} {tagline} {sep} {category} {author} {date} {year} {excerpt}.',
			'kind'        => 'change',
			'input'       => array(
				'pages'   => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => AT_ONCE,
					'description' => 'Pages to change.',
					'items'       => array(
						'type'                 => 'object',
						'required'             => array( 'id' ),
						'additionalProperties' => false,
						'properties'           => array(
							'id'                 => $id,
							'words'              => array(
								'type'        => 'string',
								'description' => 'Only for posts, pages and products: what a person would type in a search engine to find this page, two to five words, a different search for each page. Visitors do not see it. Empty: no score.',
							),
							'title'              => array(
								'type'        => 'string',
								'description' => 'Title in the results.',
							),
							'description'        => array(
								'type'        => 'string',
								'description' => 'Description in the results.',
							),
							'social_title'       => array(
								'type'        => 'string',
								'description' => 'Title when the page is shared. Empty: the title above.',
							),
							'social_description' => array(
								'type'        => 'string',
								'description' => 'Text when the page is shared. Empty: the description above.',
							),
							'image'              => array(
								'type'        => 'string',
								'description' => 'Address of the picture when the page is shared. Empty: the featured image.',
							),
							'canonical'          => array(
								'type'        => 'string',
								'description' => 'Address that counts instead of this page. Leave it alone unless the person asked for it: a wrong one takes the page out of the results.',
							),
							'main_category'      => array(
								'type'        => 'string',
								'pattern'     => '^[0-9]*$',
								'description' => 'ID of the category in the path from the home page, from "categories" of get-page. It must be one the page already has. Where addresses contain the category, the address of the page changes and the old one leads to it. Empty: the first one.',
							),
							'search_engines'     => array(
								'type'        => 'string',
								'enum'        => array( 'automatic', 'hide', 'show' ),
								'description' => 'automatic: as all the pages of its kind; hide: out of the results; show: in the results even if its kind is hidden.',
							),
						),
					),
				),
				'preview' => array(
					'type'        => 'boolean',
					'description' => 'true: says what would change, and changes nothing.',
				),
			),
			'required'    => array( 'pages' ),
			'returns'     => 'done, changed (id, name, field, before, after, note when the text would be cut in the results), skipped (id and why), and undo.',
			'example'     => array(
				'pages' => array(
					array(
						'id'          => 'post-12',
						'description' => 'Handmade oak tables, made to measure in our workshop. See the finished ones and ask for a quote.',
					),
				),
			),
			'run'         => __NAMESPACE__ . '\\write_pages',
		),
		'list-pictures'     => array(
			'label'       => __( 'Pictures without a text', 'openplug-seo' ),
			'description' => 'Lists the pictures on the pages that have no alternative text. Look at each picture, at its address, before writing what it shows.',
			'input'       => array(
				'show' => array(
					'type'        => 'string',
					'enum'        => array( 'without_text', 'decoration', 'by_hand' ),
					'description' => 'without_text: to write, the first choice; decoration: those marked as decoration; by_hand: those inside something this plugin can not write in, to change on the page.',
				),
				'page' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Which piece of the list, from 1. Each one has 20.',
				),
			),
			'returns'     => 'total, page, more, and pictures: picture (its id here), address, on (a page it is on: name and address), pages (how many), idea (a text taken from its file, or empty).',
			'run'         => __NAMESPACE__ . '\\list_pictures',
		),
		'put-fields' => array(
			'label'       => __( 'Put back what there was', 'openplug-seo' ),
			'description' => '',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'inner'       => true,
			'run'         => __NAMESPACE__ . '\\put_fields',
		),
		'write-pictures'    => array(
			'label'       => __( 'Write the texts of the pictures', 'openplug-seo' ),
			'told'        => __( 'Texts of the pictures written', 'openplug-seo' ),
			'description' => 'Writes what pictures show, on every page they are on. One short sentence, in the language of the page, without "picture of". A picture that says nothing, such as a line or a background, is a decoration.',
			'kind'        => 'change',
			'input'       => array(
				'pictures' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 100,
					'description' => 'Pictures to write about.',
					'items'       => array(
						'type'                 => 'object',
						'required'             => array( 'picture' ),
						'additionalProperties' => false,
						'properties'           => array(
							'picture'    => array(
								'type'        => 'string',
								'pattern'     => '^(b[0-9]{20}|a[0-9a-f]{32})$',
								'description' => 'The id given by list-pictures.',
							),
							'text'       => array(
								'type'        => 'string',
								'description' => 'What it shows.',
							),
							'decoration' => array(
								'type'        => 'boolean',
								'description' => 'true: only decoration, instead of a text. false: takes it back among those without a text.',
							),
						),
					),
				),
			),
			'required'    => array( 'pictures' ),
			'returns'     => 'done, texts, decorations, back (how many of each), pages (changed now), going_on (true when the other pages are being changed in the background), busy (pages somebody is writing on, left as they were). Each page keeps a revision of before.',
			'run'         => __NAMESPACE__ . '\\write_pictures',
		),
		'describe-page'     => array(
			'label'       => __( 'Say what a page is: event, recipe, video, job', 'openplug-seo' ),
			'told'        => __( 'What a page is about changed', 'openplug-seo' ),
			'description' => 'Tells search engines that a page is an event, a recipe, a video or a job offer, with its details, so that they can show it in a special way. Read the page with get-page first, and write only what is on it: never invent a date, a price or an ingredient. Until "missing" is empty, nothing is told to search engines. It replaces what was written before: send every field. An ordinary page needs none of this.',
			'kind'        => 'change',
			'input'       => array(
				'id'     => $id,
				'about'  => array(
					'type'        => 'string',
					'enum'        => array_merge( array( 'nothing' ), array_keys( about_kinds() ) ),
					'description' => 'What the page is. nothing: a page like the others, and what was written is taken away. ' . about_help(),
				),
				'fields' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => about_inputs(),
					'description'          => 'The details. Only those of the kind chosen count.',
				),
			),
			'required'    => array( 'id', 'about' ),
			'returns'     => 'done, about (as it is saved), missing (names of the fields still needed), state in words, not_understood (fields whose value was not accepted), and undo.',
			'example'     => array(
				'id'     => 'post-12',
				'about'  => 'Event',
				'fields' => array(
					'start'   => '2027-05-14T19:30',
					'place'   => 'Cantina Rossi',
					'city'    => 'Alba',
					'country' => 'IT',
				),
			),
			'run'         => __NAMESPACE__ . '\\describe_page',
		),
		'suggest-links'     => array(
			'label'       => __( 'Links that fit between the pages', 'openplug-seo' ),
			'description' => 'Finds where a link between two pages of the site fits, because the text of one names the other and does not link to it. "from": what this page could link to. "to": which pages could link to this one, useful for those listed by list-pages with show = lonely. It only compares words: read the text around, and propose only links that help who reads.',
			'input'       => array(
				'id'        => $id,
				'direction' => array(
					'type'        => 'string',
					'enum'        => array( 'from', 'to' ),
					'description' => 'from (if you do not say) or to.',
				),
			),
			'required'    => array( 'id' ),
			'returns'     => 'linked_from (how many pages link to it now), and links, ready for add-links: page (the one to change), to, words, with name (the other page) and around (the text where the words are).',
			'example'     => array(
				'id'        => 'post-12',
				'direction' => 'to',
			),
			'run'         => __NAMESPACE__ . '\\suggest_links',
		),
		'add-links'         => array(
			'label'       => __( 'Add links between the pages', 'openplug-seo' ),
			'told'        => __( 'Links between the pages changed', 'openplug-seo' ),
			'description' => 'Turns words that are already in the text of a page into a link to another page of the site. It changes no word. The words must be in the text exactly like that, and not in a title, a button or another link. Each page keeps its version of before among its revisions. With "remove", it takes such a link away and leaves the words.',
			'kind'        => 'change',
			'input'       => array(
				'links' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 50,
					'description' => 'Links to add or take away.',
					'items'       => array(
						'type'                 => 'object',
						'required'             => array( 'page', 'to', 'words' ),
						'additionalProperties' => false,
						'properties'           => array(
							'page'   => array( 'description' => 'The page to change: post-12.' ) + $id,
							'to'     => array( 'description' => 'The page the link leads to: post-34.' ) + $id,
							'words'  => array(
								'type'        => 'string',
								'minLength'   => 2,
								'description' => 'Words of the text that become the link, copied exactly.',
							),
							'remove' => array(
								'type'        => 'boolean',
								'description' => 'true: takes this link away.',
							),
						),
					),
				),
			),
			'required'    => array( 'links' ),
			'returns'     => 'done, links (page, to, words, answer in words, ok), and undo.',
			'run'         => __NAMESPACE__ . '\\write_links',
		),
		'check-real-pages'  => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Look at the pages as visitors see them', 'openplug-seo' ),
			'description' => 'Opens the pages of the site one at a time and reads them whole, with what the theme, page builders and other plugins add: pages out of the results by mistake, errors, two titles, no main heading, pictures that are gone, broken structured data, languages that do not match. It reads some pages each time: repeat it while state is "running". Without "again", it gives the last result if there is one.',
			'kind'        => 'change',
			'input'       => array(
				'again' => array(
					'type'        => 'boolean',
					'description' => 'true: starts a new look. Do not send it when you repeat the action to go on.',
				),
				'seen'  => array(
					'type'        => 'boolean',
					'description' => 'true: the person has looked at the pages in "gone" and it is right so. Takes the warning away. Only if the person says it.',
				),
			),
			'returns'     => 'state (running, done, stopped or blocked), read, total, why (when blocked: tell it to the person), looked (when), problems (what, what_to_do, pages: id, name, address, detail), and gone (pages that have left the results without a choice made in this plugin).',
			'run'         => __NAMESPACE__ . '\\check_real_pages',
		),
		'read-site-again'   => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Check every page again', 'openplug-seo' ),
			'description' => 'Starts a new check of the whole site, in the background. It is rarely needed: pages that change are checked by themselves.',
			'kind'        => 'change',
			'returns'     => 'done, and pages (how many will be read).',
			'run'         => static function () {
				start_check();
				$state = check_state();
				return array(
					'done'  => (bool) $state,
					'pages' => $state ? (int) $state['total'] : 0,
				);
			},
		),
	);
}

/**
 * Address of a page.
 *
 * @param string            $kind   post or term.
 * @param \WP_Post|\WP_Term $object Post or term.
 * @return string
 */
function address_of( $kind, $object ) {
	$url = 'post' === $kind ? get_permalink( $object ) : get_term_link( $object );
	return is_string( $url ) ? $url : '';
}

/**
 * Action: pages with their texts.
 *
 * @param array $input Input.
 * @return array
 */
function list_pages( array $input ) {
	global $wpdb;
	prepare_check();
	$checks = checks();
	$show   = isset( $input['show'] ) && 'all' !== $input['show'] ? $input['show'] : '';
	$size   = isset( $input['size'] ) ? $input['size'] : 50;
	$page   = isset( $input['page'] ) ? $input['page'] : 1;
	$where  = wanted_where(
		array(
			'show' => $show,
			'type'     => isset( $input['type'] ) && 'all' !== $input['type'] ? $input['type'] : '',
			'language' => isset( $input['language'] ) ? $input['language'] : '',
		)
	);
	foreach ( isset( $input['search'] ) ? array_slice( preg_split( '/\s+/', $input['search'], -1, PREG_SPLIT_NO_EMPTY ), 0, 10 ) : array() as $word ) {
		$like   = '%' . $wpdb->esc_like( $word ) . '%';
		$where .= $wpdb->prepare( ' AND (name LIKE %s OR words LIKE %s OR title LIKE %s OR description LIKE %s)', $like, $like, $like, $like );
	}
	$order = isset( $checks[ $show ]['order'] ) ? $checks[ $show ]['order'] : 'changed DESC';
	// phpcs:disable WordPress.DB -- Prepared above; the rest is written here.
	$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . table() . " WHERE $where" );
	$rows  = $wpdb->get_results( 'SELECT * FROM ' . table() . " WHERE $where ORDER BY $order, id " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $size, ( $page - 1 ) * $size ) );
	$wrong  = array();
	$grades = grades_of( array_column( $rows, 'id' ) );
	if ( $rows ) {
		$ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
		foreach ( wp_list_filter( $checks, array( 'fix' => true ) ) as $name => $check ) {
			foreach ( $wpdb->get_col( 'SELECT id FROM ' . table() . " WHERE id IN ($ids) AND ({$check['where']})" ) as $id ) {
				$wrong[ (int) $id ][] = $name;
			}
		}
	}
	// phpcs:enable
	$state = check_state();
	$pages = array();
	foreach ( $rows as $row ) {
		$object = 'post' === $row->kind ? get_post( $row->object ) : get_term( (int) $row->object );
		$here   = $object instanceof \WP_Post || $object instanceof \WP_Term;
		$texts  = $here ? texts( $row->kind, $object ) : null;
		$pages[] = array(
			'id'          => $row->kind . '-' . (int) $row->object,
			'name'        => $row->name,
			'type'        => $row->type,
			'language'    => $row->lang,
			'address'     => $here ? address_of( $row->kind, $object ) : '',
			'words'       => $row->words,
			'score'       => isset( $grades[ (int) $row->id ] ) ? $grades[ (int) $row->id ] : null,
			'title'       => $texts ? $texts['shown']['title'] : $row->title,
			'description' => $texts ? $texts['shown']['description'] : $row->description,
			'written'     => $texts ? array_keys( array_filter( $texts['own'], 'strlen' ) ) : array(),
			'problems'    => isset( $wrong[ (int) $row->id ] ) ? $wrong[ (int) $row->id ] : array(),
			'hidden'      => (bool) $row->hidden,
		);
	}
	return array(
		'total'    => $total,
		'page'     => $page,
		'more'     => $page * $size < $total,
		'checking' => $state && 'done' !== $state['step'],
		'site_score' => count_checks()['scored'] ? count_checks()['score'] : null,
		'pages'    => $pages,
	);
}

/**
 * Action: numbers of Search Console.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function google_searches( array $input ) {
	global $wpdb;
	$state  = google();
	$answer = array(
		'connected' => '' !== $state['account'],
		'page'      => settings()->url( 'google' ),
		'error'     => $state['error'],
		'from'      => $state['from'],
		'to'        => $state['to'],
		'rows'      => array(),
	);
	foreach ( array( 'total', 'before' ) as $name ) {
		$answer[ $name ] = array_combine( array( 'clicks', 'shown', 'place' ), $state[ $name ] );
	}
	if ( ! has_google() ) {
		return $answer;
	}
	$size = isset( $input['size'] ) ? $input['size'] : 50;
	$show = isset( $input['show'] ) ? $input['show'] : 'near';
	if ( isset( $input['id'] ) ) {
		$page = find_page( $input['id'] );
		if ( ! $page ) {
			return no_page();
		}
		$url = address_of( $page[0], $page[1] );
		foreach ( words_of( $url, $size ) as $row ) {
			$answer['rows'][] = array( 'address' => $url ) + $row;
		}
		return $answer;
	}
	$rows = 'near' === $show ? near_searches( $size ) : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . ( 'pages' === $show ? "words = ''" : "words <> ''" ) . ' ORDER BY clicks DESC, shown DESC LIMIT %d', searches_table(), $size ) ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $row ) {
		$answer['rows'][] = array( 'address' => $row->url ) + search_row( $row ) + ( 'pages' === $show ? array( 'clicks_before' => (int) $row->clicks_before ) : array() );
	}
	return $answer;
}

/**
 * Says that a page was not found.
 *
 * @return \WP_Error
 */
function no_page() {
	return new \WP_Error( 'openplug_no_page', 'There is no public page with this id or address that the person signed in may change. Use list-pages to find it.', array( 'status' => 404 ) );
}

/**
 * Action: one page.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function read_one_page( array $input ) {
	$key = isset( $input['id'] ) ? $input['id'] : '';
	if ( '' === $key && ! empty( $input['address'] ) ) {
		$id  = untrailingslashit( $input['address'] ) === untrailingslashit( home_url() ) ? (int) get_option( 'page_on_front' ) : url_to_postid( $input['address'] );
		$key = 'post-' . $id;
	}
	$page = find_page( $key );
	if ( ! $page ) {
		return no_page();
	}
	list( $kind, $object ) = $page;
	$id    = 'post' === $kind ? $object->ID : $object->term_id;
	$texts = texts( $kind, $object );
	$own   = array();
	foreach ( array_diff( FIELDS, array( 'words', 'noindex', 'main_category', 'about' ) ) as $field ) {
		$own[ $field ] = (string) get_metadata( $kind, $id, META . $field, true );
	}
	$noindex = (string) get_metadata( $kind, $id, META . 'noindex', true );
	$more    = array();
	if ( 'post' === $kind ) {
		$about      = about_of( $id );
		$categories = array();
		foreach ( categories_of( $object ) as $place => $term ) {
			$categories[] = array(
				'id'   => $term->term_id,
				'name' => plain( $term->name ),
				'main' => 0 === $place,
			);
		}
		$grade = grade( $object );
		$more  = array(
			'words'       => $grade['words'],
			'score'       => $grade['grade'],
			'to_do'       => array_map(
				static function ( $thing ) {
					return array(
						'what'   => $thing['text'],
						'points' => $thing['gain'],
					);
				},
				$grade['things']
			),
			'categories'  => $categories,
			'about'       => $about ? $about : null,
			'about_state' => about_words( $object, $about ),
			'linked_from' => 'publish' === $object->post_status ? links_to( $object ) : 0,
		);
	}
	return $more + array(
		'id'             => $key,
		'name'           => plain( 'post' === $kind ? $object->post_title : $object->name ),
		'address'        => address_of( $kind, $object ),
		'language'       => language( $kind, $object ),
		'own'            => $own,
		'automatic'      => $texts['automatic'],
		'shown'          => $texts['shown'],
		'search_engines' => SHOWN === $noindex ? 'show' : ( '1' === $noindex ? 'hide' : 'automatic' ),
		'hidden'         => '1' === $noindex || ( SHOWN !== $noindex && kind_hidden( $kind, $object ) ),
		'text'           => mb_substr( 'post' === $kind ? ( '' !== $object->post_password ? '' : post_text( $object ) ) : plain( $object->description ), 0, 6000 ),
	);
}

/**
 * Action: writes the texts of some pages.
 *
 * @param array $input Input.
 * @return array
 */
function write_pages( array $input ) {
	$marks   = array(
		'automatic' => '',
		'hide'      => '1',
		'show'      => SHOWN,
	);
	$rooms   = array(
		'title'       => array( 20, TITLE_ROOM ),
		'description' => array( 14, DESCRIPTION_ROOM ),
	);
	$changed = array();
	$skipped = array();
	$undo    = array();
	foreach ( $input['pages'] as $wanted ) {
		$page = find_page( $wanted['id'] );
		if ( ! $page ) {
			$skipped[] = array(
				'id'  => $wanted['id'],
				'why' => no_page()->get_error_message(),
			);
			continue;
		}
		list( $kind, $object ) = $page;
		$id     = 'post' === $kind ? $object->ID : $object->term_id;
		$fields = array_intersect_key( $wanted, array_flip( FIELDS ) );
		if ( isset( $wanted['search_engines'] ) ) {
			$fields['noindex'] = $marks[ $wanted['search_engines'] ];
		}
		if ( 'post' !== $kind ) {
			unset( $fields['words'] );
		}
		if ( ! empty( $fields['main_category'] ) && ( 'post' !== $kind || ! in_array( (int) $fields['main_category'], array_map( 'intval', wp_list_pluck( categories_of( $object ), 'term_id' ) ), true ) ) ) {
			$skipped[] = array(
				'id'  => $wanted['id'],
				'why' => 'main_category is not one of the categories of this page, which are in get-page. The other texts sent for it were not written either.',
			);
			continue;
		}
		$new  = array();
		$back = array( 'id' => $wanted['id'] );
		foreach ( clean_fields( $fields ) as $name => $value ) {
			$now = (string) get_metadata( $kind, $id, META . $name, true );
			if ( $now === $value ) {
				continue;
			}
			$mark         = 'noindex' === $name;
			$outside      = $mark ? 'search_engines' : $name;
			$before       = $mark ? array_search( $now, $marks, true ) : $now;
			$new[ $name ] = $value;
			$item         = array(
				'id'     => $wanted['id'],
				'name'   => plain( 'post' === $kind ? $object->post_title : $object->name ),
				'field'  => $outside,
				'before' => false === $before ? 'automatic' : $before,
				'after'  => $mark ? $wanted['search_engines'] : $value,
			);
			if ( isset( $rooms[ $name ] ) && text_width( fill_with( $value, values_of( $kind, $object ) ), $rooms[ $name ][0] ) > $rooms[ $name ][1] ) {
				$item['note'] = 'Search engines will cut it: it is wider than the space it has.';
			}
			$changed[]        = $item;
			$back[ $outside ] = $item['before'];
		}
		if ( $new ) {
			$undo[] = $back;
			if ( empty( $input['preview'] ) ) {
				store( $kind, $id, $new );
			}
		}
	}
	$done = $undo && empty( $input['preview'] );
	return array(
		'done'    => $done,
		'changed' => $changed,
		'skipped' => $skipped,
		'undo'    => $done ? array(
			'action' => 'openplug-seo/write-pages',
			'input'  => array( 'pages' => $undo ),
		) : null,
	);
}

/**
 * Action: pictures of a list.
 *
 * @param array $input Input.
 * @return array
 */
function list_pictures( array $input ) {
	prepare_check();
	$states = array(
		'without_text' => TO_WRITE,
		'decoration'   => DECORATION,
		'by_hand'      => BY_HAND,
	);
	$state  = $states[ isset( $input['show'] ) ? $input['show'] : 'without_text' ];
	$page   = isset( $input['page'] ) ? $input['page'] : 1;
	$total  = count_pictures()[ $state ];
	$list   = array();
	foreach ( some_pictures( $state, $page ) as $row ) {
		$post   = get_post( $row->object );
		$list[] = array(
			'picture' => $row->picture,
			'address' => $row->attachment ? (string) wp_get_attachment_url( $row->attachment ) : absolute( $row->src ),
			'on'      => $post ? array(
				'name'    => plain( $post->post_title ),
				'address' => address_of( 'post', $post ),
			) : null,
			'pages'   => (int) $row->total,
			'idea'    => suggestion( $row->attachment, $row->src ),
		);
	}
	return array(
		'total'    => $total,
		'page'     => $page,
		'more'     => $page * PICTURES_SHOWN < $total,
		'pictures' => $list,
	);
}

/**
 * Action: writes the texts of some pictures.
 *
 * @param array $input Input.
 * @return array
 */
function write_pictures( array $input ) {
	$texts = array();
	$back  = 0;
	foreach ( $input['pictures'] as $item ) {
		$text = isset( $item['text'] ) ? clean_text( $item['text'] ) : '';
		if ( '' !== $text ) {
			$texts[ $item['picture'] ] = $text;
		} elseif ( ! empty( $item['decoration'] ) ) {
			$texts[ $item['picture'] ] = '';
		} elseif ( isset( $item['decoration'] ) ) {
			undecorate( $item['picture'] );
			++$back;
		}
	}
	$done    = $texts ? save_texts_of( $texts ) : array(
		'pages' => 0,
		'busy'  => 0,
		'left'  => false,
	);
	$written = count( array_filter( $texts, 'strlen' ) );
	return array(
		'done'        => $texts || $back,
		'texts'       => $written,
		'decorations' => count( $texts ) - $written,
		'back'        => $back,
		'pages'       => (int) $done['pages'],
		'going_on'    => (bool) $done['left'],
		'busy'        => (int) $done['busy'],
	);
}

/**
 * What each kind needs, for the description of the action.
 *
 * @return string
 */
function about_help() {
	$help = array();
	foreach ( about_kinds() as $kind => $about ) {
		$needs = array();
		foreach ( $about['fields'] as $name => $field ) {
			if ( $field['need'] ) {
				$needs[] = $name . ( is_array( $field['need'] ) ? ' (when ' . $field['need'][0] . ' is ' . implode( ' or ', array_map( static function ( $value ) { return '' === $value ? 'empty' : $value; }, $field['need'][1] ) ) . ')' : '' );
			}
		}
		$help[] = $kind . ': ' . plain( $about['label'] ) . ', needs ' . implode( ', ', $needs ) . ( in_array( $kind, array( 'Recipe', 'VideoObject' ), true ) ? ' and a featured or social image' : '' ) . '.';
	}
	return implode( ' ', $help );
}

/**
 * The fields of every kind together, as the action accepts them.
 *
 * @return array[]
 */
function about_inputs() {
	$formats = array(
		'datetime' => 'Date and hour of the site: 2027-05-14T19:30.',
		'date'     => 'Date: 2027-05-14.',
		'length'   => 'Minutes and seconds: 3:25.',
		'country'  => 'Two letters: IT.',
		'currency' => 'Three letters: EUR.',
	);
	$inputs  = array();
	foreach ( about_kinds() as $kind => $about ) {
		foreach ( $about['fields'] as $name => $field ) {
			$choices = array();
			foreach ( $field['options'] as $option => $label ) {
				$choices[] = ( '' === $option ? '(empty)' : $option ) . ' = ' . $label;
			}
			$told = $kind . ': ' . trim( $field['label'] . '. ' . ( isset( $formats[ $field['type'] ] ) ? $formats[ $field['type'] ] : $field['help'] ) . ( $choices ? ' ' . implode( '; ', $choices ) . '.' : '' ) );
			if ( isset( $inputs[ $name ] ) ) {
				$inputs[ $name ]['description'] .= ' ' . $told;
				continue;
			}
			$inputs[ $name ] = array( 'description' => $told ) + ( 'lines' === $field['type'] ? array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			) : array( 'type' => 'checkbox' === $field['type'] ? 'boolean' : ( 'number' === $field['type'] ? 'number' : 'string' ) ) );
		}
	}
	return $inputs;
}

/**
 * Action: says what a page is about.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function describe_page( array $input ) {
	$page = find_page( $input['id'] );
	if ( ! $page || 'post' !== $page[0] ) {
		return no_page();
	}
	$post   = $page[1];
	$before = about_of( $post->ID );
	$given  = isset( $input['fields'] ) ? $input['fields'] : array();
	$json   = 'nothing' === $input['about'] ? '' : clean_about( array( 'type' => $input['about'] ) + $given );
	$about  = '' === $json ? array() : json_decode( $json, true );
	store( 'post', $post->ID, array( 'about' => $json ) );
	$wrong = array();
	foreach ( $about ? $given : array() as $name => $value ) {
		if ( ! isset( $about[ $name ] ) && ! in_array( $value, array( '', false, array() ), true ) ) {
			$wrong[] = $name;
		}
	}
	$old = array_diff_key( $before, array( 'type' => '' ) );
	foreach ( $before ? about_kinds()[ $before['type'] ]['fields'] : array() as $name => $field ) {
		if ( isset( $old[ $name ] ) && 'number' === $field['type'] ) {
			$old[ $name ] = (float) $old[ $name ];
		} elseif ( isset( $old[ $name ] ) && 'checkbox' === $field['type'] ) {
			$old[ $name ] = true;
		}
	}
	return array(
		'done'           => true,
		'about'          => $about ? $about : null,
		'missing'        => array_keys( about_missing( $post, $about ) ),
		'state'          => about_words( $post, $about ),
		'not_understood' => $wrong,
		'undo'           => array(
			'action' => 'openplug-seo/describe-page',
			'input'  => array(
				'id'    => $input['id'],
				'about' => $before ? $before['type'] : 'nothing',
			) + ( $old ? array( 'fields' => $old ) : array() ),
		),
	);
}

/**
 * Action: links that fit.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function suggest_links( array $input ) {
	prepare_check();
	$page = find_page( $input['id'] );
	if ( ! $page || 'post' !== $page[0] ) {
		return no_page();
	}
	$post  = $page[1];
	$to    = isset( $input['direction'] ) && 'to' === $input['direction'];
	$links = array();
	foreach ( $to ? suggest_to( $post, 20 ) : suggest_from( $post, null, 20 ) as $one ) {
		$other   = 'post-' . $one['id'];
		$links[] = array(
			'page'   => $to ? $other : $input['id'],
			'to'     => $to ? $input['id'] : $other,
			'words'  => $one['words'],
			'name'   => $one['name'],
			'around' => $one['around'],
		);
	}
	return array(
		'linked_from' => 'publish' === $post->post_status ? links_to( $post ) : 0,
		'links'       => $links,
	);
}

/**
 * Action: adds links, or takes them away.
 *
 * @param array $input Input.
 * @return array
 */
function write_links( array $input ) {
	$said  = link_answers();
	$links = array();
	$undo  = array();
	foreach ( $input['links'] as $one ) {
		$page   = find_page( $one['page'] );
		$to     = preg_match( '/^post-(\d+)$/', $one['to'], $found ) ? get_post( (int) $found[1] ) : null;
		$away   = ! empty( $one['remove'] );
		$answer = $page && 'post' === $page[0] && $to && isset( post_types()[ $to->post_type ] ) ? add_link( $page[1], $to, $one['words'], $away ) : 'refused';
		$ok     = 'done' === $answer;
		$item   = array(
			'page'  => $one['page'],
			'to'    => $one['to'],
			'words' => $one['words'],
		);
		$links[] = $item + array(
			'ok'     => $ok,
			'answer' => $ok && $away ? 'The link was taken away.' : $said[ $answer ],
		);
		if ( $ok ) {
			array_unshift( $undo, $item + ( $away ? array() : array( 'remove' => true ) ) );
		}
	}
	return array(
		'done'  => (bool) $undo,
		'links' => $links,
		'undo'  => $undo ? array(
			'action' => 'openplug-seo/add-links',
			'input'  => array( 'links' => $undo ),
		) : null,
	);
}

/**
 * Action: looks at the real pages, some each time.
 *
 * @param array $input Input.
 * @return array
 */
function check_real_pages( array $input ) {
	if ( ! empty( $input['seen'] ) ) {
		forget_gone();
	}
	prepare_check();
	$work = visitor()->work();
	if ( 'running' !== $work['state'] && ( ! empty( $input['again'] ) || ! visited()['time'] ) ) {
		visitor()->start();
		$work = visitor()->work();
	}
	$end = time() + 20;
	while ( 'running' === $work['state'] && time() < $end ) {
		$seen = $work['touched'];
		$work = visitor()->step();
		if ( $seen === $work['touched'] && 'running' === $work['state'] ) {
			sleep( 1 ); // Another request is reading a page now.
		}
	}
	$last = visited();
	if ( 'running' === $work['state'] ) {
		return array(
			'state' => 'running',
			'read'  => (int) $work['read'],
			'total' => (int) $work['total'],
		);
	}
	$tell     = static function ( $url, $page ) {
		return array(
			'id'      => $page['id'] ? 'post-' . $page['id'] : '',
			'name'    => $page['name'],
			'address' => $url,
		);
	};
	$problems = array();
	foreach ( live_words() as $code => $words ) {
		$pages = array();
		foreach ( array_filter( $last['pages'], __NAMESPACE__ . '\\still_there' ) as $url => $page ) {
			if ( isset( $page['found'][ $code ] ) ) {
				$pages[] = $tell( $url, $page ) + array( 'detail' => $page['found'][ $code ] );
			}
		}
		if ( $pages ) {
			$problems[] = array(
				'what'       => $words[0],
				'what_to_do' => $words[1],
				'pages'      => $pages,
			);
		}
	}
	$gone = array();
	foreach ( gone() as $url => $page ) {
		$gone[] = $tell( $url, $page ) + array( 'why' => live_words()[ isset( live_words()[ $page['why'] ] ) ? $page['why'] : 'noindex' ][0] );
	}
	return array(
		'state'    => $last['state'],
		'read'     => (int) $last['read'],
		'total'    => (int) $last['all'],
		'why'      => $last['why'],
		'looked'   => $last['time'] ? wp_date( 'c', $last['time'] ) : '',
		'problems' => $problems,
		'gone'     => $gone,
	);
}
