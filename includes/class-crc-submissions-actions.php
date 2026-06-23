<?php
/**
 * Row and bulk action handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRC_Submissions_Actions {
	private $query;

	public function __construct( CRC_Submissions_Query $query ) {
		$this->query = $query;
	}

	public function init() {
		add_action( 'admin_post_crc_submission_row_action', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_crc_submissions_bulk_action', array( $this, 'handle_bulk_action' ) );
	}

	public function handle_row_action() {
		if ( ! CRC_Submissions_Access::current_user_can_view() ) {
			wp_die(
				esc_html__( 'You do not have permission to modify submissions.', 'crc-form-submissions-dashboard' ),
				esc_html__( 'Forbidden', 'crc-form-submissions-dashboard' ),
				array( 'response' => 403 )
			);
		}

		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		if ( $submission_id <= 0 ) {
			$this->redirect_with_message( 'error' );
		}

		check_admin_referer( 'crc_submission_row_action_' . $submission_id, 'crc_submissions_nonce' );

		$action = isset( $_POST['crc_submission_action'] ) ? sanitize_key( wp_unslash( $_POST['crc_submission_action'] ) ) : '';
		$message = $this->perform_action( $action, array( $submission_id ) );

		$this->redirect_with_message( $message );
	}

	public function handle_bulk_action() {
		if ( ! CRC_Submissions_Access::current_user_can_view() ) {
			wp_die(
				esc_html__( 'You do not have permission to modify submissions.', 'crc-form-submissions-dashboard' ),
				esc_html__( 'Forbidden', 'crc-form-submissions-dashboard' ),
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'crc_submissions_bulk_action', 'crc_submissions_nonce' );

		$action = isset( $_POST['crc_bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['crc_bulk_action'] ) ) : '';
		$ids = isset( $_POST['submission_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['submission_ids'] ) ) : array();
		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( empty( $ids ) ) {
			$this->redirect_with_message( 'error' );
		}

		$message = $this->perform_action( $action, $ids );
		$this->redirect_with_message( 'error' === $message ? 'error' : 'bulk_done' );
	}

	private function perform_action( $action, $ids ) {
		if ( ! $this->query->tables_exist() ) {
			return 'error';
		}

		switch ( $action ) {
			case 'mark_read':
				$this->set_read_state( $ids, 1 );
				return 'marked_read';
			case 'mark_unread':
				$this->set_read_state( $ids, 0 );
				return 'marked_unread';
			case 'delete':
				$this->delete_submissions( $ids );
				return 'deleted';
			default:
				return 'error';
		}
	}

	private function set_read_state( $ids, $state ) {
		global $wpdb;

		foreach ( $ids as $id ) {
			$wpdb->update(
				$this->query->submissions_table,
				array(
					'is_read'    => absint( $state ),
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => absint( $id ) ),
				array( '%d', '%s' ),
				array( '%d' )
			);
		}
	}

	private function delete_submissions( $ids ) {
		global $wpdb;

		foreach ( $ids as $id ) {
			$id = absint( $id );
			$wpdb->delete( $this->query->actions_table, array( 'submission_id' => $id ), array( '%d' ) );
			$wpdb->delete( $this->query->values_table, array( 'submission_id' => $id ), array( '%d' ) );
			$wpdb->delete( $this->query->submissions_table, array( 'id' => $id ), array( '%d' ) );
		}
	}

	private function redirect_with_message( $message ) {
		$redirect_to = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : CRC_Submissions_Access::get_dashboard_url();
		$redirect_to = wp_validate_redirect( $redirect_to, CRC_Submissions_Access::get_dashboard_url() );
		$redirect_to = remove_query_arg( 'crc_message', $redirect_to );
		wp_safe_redirect( add_query_arg( 'crc_message', sanitize_key( $message ), $redirect_to ), 302, 'CRC Form Submissions Dashboard' );
		exit;
	}
}
