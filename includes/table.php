<?php
/**
 * List of rows from one of the plugin's tables, drawn by WP_List_Table.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/shared/table.php, not the copies.
 * Load it only inside the admin page that prints the list.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Seo;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Sortable, searchable, paginated list with bulk actions.
 */
final class Table extends \WP_List_Table {

	/**
	 * Settings of this list: table, columns, sortable, search, order, cell, bulk, where, empty, url.
	 *
	 * @var array
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param array $config See $config.
	 */
	public function __construct( array $config ) {
		$this->config = array_merge(
			array(
				'sortable' => array(),
				'search'   => array(),
				'views'    => '',
				'order'    => 'id',
				'bulk'     => array(),
				'where'    => '1=1',
				'empty'    => __( 'Nothing here yet.', 'openplug-seo' ),
			),
			$config
		);
		parent::__construct(
			array(
				'singular' => 'item',
				'plural'   => 'items',
				'ajax'     => false,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), key( $this->config['columns'] ) );
	}

	/**
	 * Selected rows of a verified bulk action, or null when none was sent.
	 *
	 * @param string $capability Capability needed.
	 * @return array{0:string,1:int[]}|null Action and row IDs.
	 */
	public static function bulk_request( $capability = 'manage_options' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below, before use.
		$action = '';
		foreach ( array( 'action', 'action2' ) as $name ) {
			if ( isset( $_REQUEST[ $name ] ) && '-1' !== $_REQUEST[ $name ] && '' === $action ) {
				$action = sanitize_key( $_REQUEST[ $name ] );
			}
		}
		if ( '' === $action || empty( $_REQUEST['item'] ) ) {
			return null;
		}
		check_admin_referer( 'bulk-items' );
		if ( ! current_user_can( $capability ) ) {
			return null;
		}
		return array( $action, array_filter( array_map( 'absint', (array) $_REQUEST['item'] ) ) );
		// phpcs:enable
	}

	/**
	 * Address that runs one bulk action on one row.
	 *
	 * @param string $url    Address of the page.
	 * @param string $action Action name.
	 * @param int    $id     Row ID.
	 * @return string
	 */
	public static function action_url( $url, $action, $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => $action,
					'item'   => $id,
				),
				$url
			),
			'bulk-items'
		);
	}

	/**
	 * Column titles.
	 *
	 * @return array
	 */
	public function get_columns() {
		return ( $this->config['bulk'] ? array( 'cb' => '<input type="checkbox">' ) : array() ) + $this->config['columns'];
	}

	/**
	 * Columns that can be sorted.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		$sortable = array();
		foreach ( $this->config['sortable'] as $column ) {
			$sortable[ $column ] = array( $column, false );
		}
		return $sortable;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return $this->config['bulk'];
	}

	/**
	 * Reads the rows of the current page.
	 */
	public function prepare_items() {
		global $wpdb;
		$per_page = 20;
		$where    = $this->config['where']; // Written by the plugin, already prepared.

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.DB -- Reading a list; names come from the plugin, values are prepared.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		if ( '' !== $search && $this->config['search'] ) {
			$parts = array();
			foreach ( $this->config['search'] as $column ) {
				$parts[] = $wpdb->prepare( '%i LIKE %s', $column, '%' . $wpdb->esc_like( $search ) . '%' );
			}
			$where .= ' AND (' . implode( ' OR ', $parts ) . ')';
		}
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( $_REQUEST['orderby'] ) : '';
		$orderby = in_array( $orderby, $this->config['sortable'], true ) ? $orderby : $this->config['order'];
		$order   = isset( $_REQUEST['order'] ) && 'asc' === strtolower( sanitize_key( $_REQUEST['order'] ) ) ? 'ASC' : 'DESC';
		$offset  = ( $this->get_pagenum() - 1 ) * $per_page;
		$table   = $this->config['table'];

		$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $where ORDER BY %i $order, id DESC LIMIT %d OFFSET %d", $table, $orderby, $per_page, $offset ) );
		$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $table ) );
		// phpcs:enable

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox of a row.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<label class="screen-reader-text" for="item-' . (int) $item->id . '">' . esc_html__( 'Select row', 'openplug-seo' ) . '</label><input type="checkbox" id="item-' . (int) $item->id . '" name="item[]" value="' . (int) $item->id . '">';
	}

	/**
	 * Content of a cell. The callback returns escaped HTML and, for the first column, row actions.
	 *
	 * @param object $item   Row.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		$cell = call_user_func( $this->config['cell'], $item, $column );
		if ( is_array( $cell ) ) {
			return $cell[0] . $this->row_actions( $cell[1] );
		}
		return null === $cell ? esc_html( isset( $item->$column ) ? $item->$column : '' ) : $cell;
	}

	/**
	 * The primary column already carries its own actions.
	 *
	 * @param object $item    Row.
	 * @param string $column  Column name.
	 * @param string $primary Primary column name.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column, $primary ) {
		return $column === $primary ? '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'openplug-seo' ) . '</span></button>' : '';
	}

	/**
	 * Text of an empty list.
	 */
	public function no_items() {
		echo esc_html( $this->config['empty'] );
	}

	/**
	 * What to do with the rows chosen, and the pages of the list: both below it, and only when they are of use.
	 *
	 * @param string $which top or bottom.
	 */
	protected function display_tablenav( $which ) {
		if ( 'top' === $which ) {
			wp_nonce_field( 'bulk-' . $this->_args['plural'] );
			return;
		}
		if ( $this->has_items() && $this->get_bulk_actions() ) {
			echo '<div class="openplug-save is-needed openplug-chosen-rows"><div class="bulkactions">';
			$this->bulk_actions();
			echo '</div></div>';
		}
		if ( $this->get_pagination_arg( 'total_pages' ) > 1 ) {
			echo '<div class="tablenav bottom">';
			$this->pagination( 'bottom' );
			echo '</div>';
		}
	}

	/**
	 * Prints what to show and the search on one line, then the list, in one form.
	 */
	public function show() {
		$this->prepare_items();
		$query = array();
		wp_parse_str( (string) wp_parse_url( $this->config['url'], PHP_URL_QUERY ), $query );
		echo '<form method="get" class="openplug-list" action="' . esc_url( strtok( $this->config['url'], '?' ) ) . '">';
		foreach ( $query as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		echo '<div class="openplug-filters">' . $this->config['views']; // phpcs:ignore WordPress.Security.EscapeOutput -- Written and escaped by the plugin.
		if ( $this->config['search'] ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only what is shown.
			foreach ( array( 'orderby', 'order' ) as $name ) {
				if ( ! empty( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ) {
					printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( sanitize_key( $_REQUEST[ $name ] ) ) );
				}
			}
			// phpcs:enable
			printf( '<p class="openplug-search"><label class="screen-reader-text" for="openplug-search-input">%1$s</label><input type="search" id="openplug-search-input" name="s" value="%2$s" placeholder="%1$s"><button type="submit" class="button hide-if-js" id="search-submit">%1$s</button></p>', esc_html__( 'Search', 'openplug-seo' ), esc_attr( isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only what is shown.
		}
		echo '</div>';
		$this->display();
		echo '</form>';
	}
}

/**
 * Date and time of a UTC database value, in the site's time zone and format.
 *
 * @param string $utc Value such as 2026-01-31 10:00:00.
 * @return string
 */
function local_time( $utc ) {
	return $utc && '0000-00-00 00:00:00' !== $utc ? get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '&mdash;';
}
