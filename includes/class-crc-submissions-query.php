<?php
/**
 * Database queries for Elementor Pro submissions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRC_Submissions_Query {
	public $submissions_table;
	public $values_table;
	public $actions_table;

	public function __construct() {
		global $wpdb;

		$this->submissions_table = $wpdb->prefix . 'e_submissions';
		$this->values_table      = $wpdb->prefix . 'e_submissions_values';
		$this->actions_table     = $wpdb->prefix . 'e_submissions_actions_log';
	}

	public function tables_exist() {
		global $wpdb;

		foreach ( array( $this->submissions_table, $this->values_table, $this->actions_table ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				return false;
			}
		}

		return true;
	}

	public function normalize_filters( $source = null ) {
		$source = is_array( $source ) ? $source : $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$status = isset( $source['crc_status'] ) ? sanitize_key( wp_unslash( $source['crc_status'] ) ) : 'all';
		if ( ! in_array( $status, array( 'all', 'unread', 'read' ), true ) ) {
			$status = 'all';
		}

		$date = isset( $source['crc_date'] ) ? sanitize_key( wp_unslash( $source['crc_date'] ) ) : 'all';
		if ( ! in_array( $date, array( 'all', 'today', 'yesterday', 'last_7_days', 'last_30_days', 'this_month', 'last_month' ), true ) ) {
			$date = 'all';
		}

		return array(
			'status' => $status,
			'form'   => isset( $source['crc_form'] ) ? sanitize_text_field( wp_unslash( $source['crc_form'] ) ) : '',
			'page'   => isset( $source['crc_page'] ) ? absint( $source['crc_page'] ) : 0,
			'date'   => $date,
			'search' => isset( $source['crc_search'] ) ? sanitize_text_field( wp_unslash( $source['crc_search'] ) ) : '',
		);
	}

	public function get_paged_from_request() {
		return max( 1, isset( $_GET['crc_paged'] ) ? absint( $_GET['crc_paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public function get_submissions( $filters, $page = 1, $per_page = 20 ) {
		global $wpdb;

		$where = $this->build_where_clause( $filters );
		$params = $where['params'];
		$sql = "SELECT s.* FROM {$this->submissions_table} s {$where['sql']} ORDER BY s.created_at DESC, s.id DESC";

		if ( $per_page > 0 ) {
			$offset = max( 0, ( max( 1, absint( $page ) ) - 1 ) * absint( $per_page ) );
			$sql .= ' LIMIT %d OFFSET %d';
			$params[] = absint( $per_page );
			$params[] = $offset;
		}

		return $wpdb->get_results( $this->prepare_sql( $sql, $params ) );
	}

	public function get_total_count( $filters ) {
		global $wpdb;

		$where = $this->build_where_clause( $filters );
		$sql = "SELECT COUNT(DISTINCT s.id) FROM {$this->submissions_table} s {$where['sql']}";

		return absint( $wpdb->get_var( $this->prepare_sql( $sql, $where['params'] ) ) );
	}

	public function get_stats() {
		global $wpdb;

		return array(
			'total'  => absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$this->submissions_table}" ) ),
			'unread' => absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$this->submissions_table} WHERE is_read = 0" ) ),
			'read'   => absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$this->submissions_table} WHERE is_read = 1" ) ),
			'failed' => absint( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->actions_table} WHERE status = %s", 'failed' ) ) ),
		);
	}

	public function get_forms() {
		global $wpdb;

		return $wpdb->get_col( "SELECT DISTINCT form_name FROM {$this->submissions_table} WHERE form_name <> '' ORDER BY form_name ASC" );
	}

	public function get_pages() {
		global $wpdb;

		$rows = $wpdb->get_results(
			"SELECT DISTINCT post_id, referer_title, referer
			FROM {$this->submissions_table}
			WHERE post_id > 0
			ORDER BY referer_title ASC, post_id ASC"
		);

		$pages = array();
		foreach ( $rows as $row ) {
			$post_id = absint( $row->post_id );
			if ( isset( $pages[ $post_id ] ) ) {
				continue;
			}

			$title = $row->referer_title ? $row->referer_title : get_the_title( $post_id );
			if ( ! $title ) {
				$title = sprintf( __( 'Page #%d', 'crc-form-submissions-dashboard' ), $post_id );
			}

			$pages[ $post_id ] = array(
				'id'    => $post_id,
				'title' => $title,
			);
		}

		return $pages;
	}

	public function get_values_by_submission_id( $submission_id ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `key`, value FROM {$this->values_table} WHERE submission_id = %d ORDER BY id ASC",
				absint( $submission_id )
			)
		);
	}

	public function get_action_logs_by_submission_id( $submission_id ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_name, action_label, status, log, created_at FROM {$this->actions_table} WHERE submission_id = %d ORDER BY id ASC",
				absint( $submission_id )
			)
		);
	}

	public function get_values_for_submissions( $submission_ids ) {
		global $wpdb;

		$ids = $this->sanitize_ids( $submission_ids );
		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT submission_id, `key`, value FROM {$this->values_table} WHERE submission_id IN ($placeholders) ORDER BY id ASC",
				$ids
			)
		);

		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ absint( $row->submission_id ) ][] = $row;
		}

		return $grouped;
	}

	public function get_action_logs_for_submissions( $submission_ids ) {
		global $wpdb;

		$ids = $this->sanitize_ids( $submission_ids );
		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT submission_id, action_name, action_label, status, log, created_at FROM {$this->actions_table} WHERE submission_id IN ($placeholders) ORDER BY id ASC",
				$ids
			)
		);

		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ absint( $row->submission_id ) ][] = $row;
		}

		return $grouped;
	}

	public function get_page_title_for_submission( $submission ) {
		if ( ! empty( $submission->referer_title ) ) {
			return $submission->referer_title;
		}

		$post_id = absint( $submission->post_id );
		if ( $post_id > 0 ) {
			$title = get_the_title( $post_id );
			return $title ? $title : __( 'Page not found', 'crc-form-submissions-dashboard' );
		}

		return __( 'Page not found', 'crc-form-submissions-dashboard' );
	}

	public function format_submission_date( $date_string ) {
		if ( empty( $date_string ) ) {
			return '';
		}

		$timestamp = strtotime( $date_string );
		if ( ! $timestamp ) {
			return $date_string;
		}

		return wp_date( 'F j, Y g:i a', $timestamp, wp_timezone() );
	}

	public function values_to_map( $values ) {
		$map = array();
		foreach ( (array) $values as $value ) {
			if ( ! isset( $value->key ) ) {
				continue;
			}
			$map[ (string) $value->key ] = isset( $value->value ) ? (string) $value->value : '';
		}

		return $map;
	}

	public function get_main_display_value( $values ) {
		$fields = $this->values_to_map( $values );
		if ( empty( $fields ) ) {
			return __( '(No data)', 'crc-form-submissions-dashboard' );
		}

		foreach ( $fields as $key => $value ) {
			if ( 'name' === strtolower( trim( $key ) ) && '' !== trim( $value ) ) {
				return $value;
			}
		}

		foreach ( array( 'full_name', 'fullname' ) as $needle ) {
			foreach ( $fields as $key => $value ) {
				if ( false !== strpos( strtolower( $key ), $needle ) && '' !== trim( $value ) ) {
					return $value;
				}
			}
		}

		$first_name = '';
		$last_name  = '';
		foreach ( $fields as $key => $value ) {
			$key = strtolower( $key );
			if ( false !== strpos( $key, 'first_name' ) && '' !== trim( $value ) ) {
				$first_name = trim( $value );
			}
			if ( false !== strpos( $key, 'last_name' ) && '' !== trim( $value ) ) {
				$last_name = trim( $value );
			}
		}
		if ( $first_name && $last_name ) {
			return trim( $first_name . ' ' . $last_name );
		}

		foreach ( $fields as $key => $value ) {
			if ( false !== strpos( strtolower( $key ), 'email' ) && '' !== trim( $value ) ) {
				return $value;
			}
		}

		foreach ( $fields as $value ) {
			if ( '' !== trim( $value ) ) {
				return $value;
			}
		}

		return __( '(No data)', 'crc-form-submissions-dashboard' );
	}

	public function get_action_status( $logs ) {
		$logs = (array) $logs;
		if ( empty( $logs ) ) {
			return 'unknown';
		}

		$all_success = true;
		foreach ( $logs as $log ) {
			$status = isset( $log->status ) ? strtolower( trim( $log->status ) ) : '';
			if ( 'failed' === $status ) {
				return 'failed';
			}
			if ( 'success' !== $status ) {
				$all_success = false;
			}
		}

		return $all_success ? 'success' : 'unknown';
	}

	public function get_action_logs_summary( $logs ) {
		$parts = array();
		foreach ( (array) $logs as $log ) {
			$label = ! empty( $log->action_label ) ? $log->action_label : $log->action_name;
			$parts[] = sprintf(
				'%s (%s): %s',
				$label ? $label : __( 'Action', 'crc-form-submissions-dashboard' ),
				isset( $log->status ) ? $log->status : __( 'unknown', 'crc-form-submissions-dashboard' ),
				isset( $log->log ) ? wp_strip_all_tags( $log->log ) : ''
			);
		}

		return implode( ' | ', $parts );
	}

	private function build_where_clause( $filters ) {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( 'unread' === $filters['status'] ) {
			$where[] = 's.is_read = 0';
		} elseif ( 'read' === $filters['status'] ) {
			$where[] = 's.is_read = 1';
		}

		if ( ! empty( $filters['form'] ) ) {
			$where[]  = 's.form_name = %s';
			$params[] = $filters['form'];
		}

		if ( ! empty( $filters['page'] ) ) {
			$where[]  = 's.post_id = %d';
			$params[] = absint( $filters['page'] );
		}

		$date_range = $this->get_date_range( $filters['date'] );
		if ( $date_range ) {
			$where[]  = 's.created_at >= %s';
			$params[] = $date_range['start'];
			$where[]  = 's.created_at <= %s';
			$params[] = $date_range['end'];
		}

		if ( ! empty( $filters['search'] ) ) {
			$like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[] = "(s.form_name LIKE %s OR s.referer_title LIKE %s OR s.referer LIKE %s OR CAST(s.id AS CHAR) LIKE %s OR EXISTS (SELECT 1 FROM {$this->values_table} v WHERE v.submission_id = s.id AND v.value LIKE %s))";
			array_push( $params, $like, $like, $like, $like, $like );
		}

		return array(
			'sql'    => 'WHERE ' . implode( ' AND ', $where ),
			'params' => $params,
		);
	}

	private function get_date_range( $date_filter ) {
		if ( 'all' === $date_filter ) {
			return null;
		}

		$timezone = wp_timezone();
		$today    = new DateTimeImmutable( 'today', $timezone );

		switch ( $date_filter ) {
			case 'today':
				$start = $today;
				$end   = $today->setTime( 23, 59, 59 );
				break;
			case 'yesterday':
				$start = $today->modify( '-1 day' );
				$end   = $start->setTime( 23, 59, 59 );
				break;
			case 'last_7_days':
				$start = $today->modify( '-6 days' );
				$end   = $today->setTime( 23, 59, 59 );
				break;
			case 'last_30_days':
				$start = $today->modify( '-29 days' );
				$end   = $today->setTime( 23, 59, 59 );
				break;
			case 'this_month':
				$start = $today->modify( 'first day of this month' );
				$end   = $today->modify( 'last day of this month' )->setTime( 23, 59, 59 );
				break;
			case 'last_month':
				$start = $today->modify( 'first day of last month' );
				$end   = $today->modify( 'last day of last month' )->setTime( 23, 59, 59 );
				break;
			default:
				return null;
		}

		return array(
			'start' => $start->format( 'Y-m-d H:i:s' ),
			'end'   => $end->format( 'Y-m-d H:i:s' ),
		);
	}

	private function sanitize_ids( $submission_ids ) {
		$ids = array_unique( array_filter( array_map( 'absint', (array) $submission_ids ) ) );
		return array_values( $ids );
	}

	private function prepare_sql( $sql, $params ) {
		global $wpdb;

		if ( empty( $params ) ) {
			return $sql;
		}

		return $wpdb->prepare( $sql, $params );
	}

	public function get_form_field_labels( $post_id, $element_id ) {
		static $cache = array();
		$cache_key = $post_id . '_' . $element_id;

		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}

		$labels = array();

		if ( class_exists( '\Elementor\Plugin' ) ) {
			$document = \Elementor\Plugin::$instance->documents->get( $post_id );
			if ( $document && $document->is_built_with_elementor() ) {
				$elements = $document->get_elements_data();
				$widget = $this->find_element_by_id( $elements, $element_id );
				if ( $widget && isset( $widget['settings']['form_fields'] ) ) {
					foreach ( $widget['settings']['form_fields'] as $field ) {
						$id = isset( $field['_id'] ) ? $field['_id'] : '';
						$custom_id = isset( $field['custom_id'] ) ? $field['custom_id'] : '';
						$label = isset( $field['field_label'] ) ? $field['field_label'] : '';

						if ( $label ) {
							if ( $custom_id ) {
								$labels[ $custom_id ] = $label;
							}
							if ( $id ) {
								$labels[ 'field_' . $id ] = $label;
								$labels[ $id ] = $label;
							}
						}
					}
				}
			}
		}

		if ( empty( $labels ) ) {
			$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
			if ( $elementor_data ) {
				$elements = is_array( $elementor_data ) ? $elementor_data : json_decode( $elementor_data, true );
				if ( is_array( $elements ) ) {
					$widget = $this->find_element_by_id( $elements, $element_id );
					if ( $widget && isset( $widget['settings']['form_fields'] ) ) {
						foreach ( $widget['settings']['form_fields'] as $field ) {
							$id = isset( $field['_id'] ) ? $field['_id'] : '';
							$custom_id = isset( $field['custom_id'] ) ? $field['custom_id'] : '';
							$label = isset( $field['field_label'] ) ? $field['field_label'] : '';

							if ( $label ) {
								if ( $custom_id ) {
									$labels[ $custom_id ] = $label;
								}
								if ( $id ) {
									$labels[ 'field_' . $id ] = $label;
									$labels[ $id ] = $label;
								}
							}
						}
					}
				}
			}
		}

		$cache[ $cache_key ] = $labels;
		return $labels;
	}

	private function find_element_by_id( $elements, $element_id ) {
		foreach ( $elements as $element ) {
			if ( isset( $element['id'] ) && $element['id'] === $element_id ) {
				return $element;
			}
			if ( ! empty( $element['elements'] ) ) {
				$found = $this->find_element_by_id( $element['elements'], $element_id );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}
}
