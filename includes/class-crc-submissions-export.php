<?php
/**
 * CSV export handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRC_Submissions_Export {
	private $query;

	public function __construct( CRC_Submissions_Query $query ) {
		$this->query = $query;
	}

	public function init() {
		add_action( 'admin_post_crc_submissions_export', array( $this, 'handle_export' ) );
	}

	public function handle_export() {
		if ( ! CRC_Submissions_Access::current_user_can_view() ) {
			wp_die(
				esc_html__( 'You do not have permission to export submissions.', 'crc-form-submissions-dashboard' ),
				esc_html__( 'Forbidden', 'crc-form-submissions-dashboard' ),
				array( 'response' => 403 )
			);
		}

		$nonce = isset( $_GET['crc_export_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['crc_export_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'crc_submissions_export' ) ) {
			wp_die(
				esc_html__( 'Invalid export request.', 'crc-form-submissions-dashboard' ),
				esc_html__( 'Forbidden', 'crc-form-submissions-dashboard' ),
				array( 'response' => 403 )
			);
		}

		if ( ! $this->query->tables_exist() ) {
			wp_die(
				esc_html__( 'No Elementor submissions table found.', 'crc-form-submissions-dashboard' ),
				esc_html__( 'Not Found', 'crc-form-submissions-dashboard' ),
				array( 'response' => 404 )
			);
		}

		$filters = $this->query->normalize_filters( $_GET );
		$submissions = $this->query->get_submissions( $filters, 1, 0 );
		$submission_ids = wp_list_pluck( $submissions, 'id' );
		$values_by_id = $this->query->get_values_for_submissions( $submission_ids );
		$logs_by_id = $this->query->get_action_logs_for_submissions( $submission_ids );
		
		$field_data = $this->collect_field_keys_and_labels( $submissions, $values_by_id );
		$field_keys = $field_data['keys'];
		$labels_map = $field_data['labels'];

		$filename = 'crc-form-submissions-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}

		$headers = array(
			'Submission ID',
			'Submission Date',
			'Form Name',
			'Element ID',
			'Page Title',
			'Referer URL',
			'Main',
			'Read Status',
			'Submission Status',
			'Action Status',
			'Action Logs',
			'User IP',
			'User Agent',
		);

		$field_headers = array();
		foreach ( $field_keys as $key ) {
			$field_headers[] = isset( $labels_map[ $key ] ) ? $labels_map[ $key ] : $key;
		}

		$this->put_csv_row( $output, array_merge( $headers, $field_headers ) );

		foreach ( $submissions as $submission ) {
			$submission_id = absint( $submission->id );
			$values = isset( $values_by_id[ $submission_id ] ) ? $values_by_id[ $submission_id ] : array();
			$logs = isset( $logs_by_id[ $submission_id ] ) ? $logs_by_id[ $submission_id ] : array();
			$fields = $this->query->values_to_map( $values );
			$action_status = $this->query->get_action_status( $logs );

			$row = array(
				$submission_id,
				$this->query->format_submission_date( $submission->created_at ),
				$submission->form_name,
				$submission->element_id,
				$this->query->get_page_title_for_submission( $submission ),
				$submission->referer,
				$this->query->get_main_display_value( $values ),
				! empty( $submission->is_read ) ? 'Read' : 'Unread',
				$submission->status,
				ucfirst( $action_status ),
				$this->query->get_action_logs_summary( $logs ),
				$submission->user_ip,
				$submission->user_agent,
			);

			foreach ( $field_keys as $key ) {
				$row[] = isset( $fields[ $key ] ) ? $fields[ $key ] : '';
			}

			$this->put_csv_row( $output, $row );
		}

		fclose( $output );
		exit;
	}

	private function collect_field_keys_and_labels( $submissions, $values_by_id ) {
		$keys = array();
		$labels_map = array();

		foreach ( $submissions as $submission ) {
			$submission_id = absint( $submission->id );
			$labels = $this->query->get_form_field_labels( $submission->post_id, $submission->element_id );
			$values = isset( $values_by_id[ $submission_id ] ) ? $values_by_id[ $submission_id ] : array();

			foreach ( $values as $value ) {
				if ( isset( $value->key ) && '' !== (string) $value->key ) {
					if ( '' === trim( (string) $value->value ) ) {
						continue;
					}
					$key = (string) $value->key;
					$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;

					if ( strpos( $label, 'field_' ) === 0 ) {
						continue;
					}

					if ( ! in_array( $key, $keys, true ) ) {
						$keys[] = $key;
					}
					if ( ! isset( $labels_map[ $key ] ) && isset( $labels[ $key ] ) ) {
						$labels_map[ $key ] = $labels[ $key ];
					}
				}
			}
		}

		natcasesort( $keys );
		return array(
			'keys'   => array_values( $keys ),
			'labels' => $labels_map,
		);
	}

	private function put_csv_row( $output, $row ) {
		fputcsv( $output, array_map( array( $this, 'sanitize_csv_cell' ), $row ) );
	}

	private function sanitize_csv_cell( $value ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}

		if ( null === $value ) {
			return '';
		}

		$value = (string) $value;
		$trimmed = ltrim( $value );

		if ( '' !== $trimmed && preg_match( '/^[=\-+@\t\r\n]/', $trimmed ) ) {
			return "'" . $value;
		}

		return $value;
	}
}
