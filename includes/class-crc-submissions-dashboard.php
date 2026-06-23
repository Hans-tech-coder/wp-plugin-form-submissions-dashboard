<?php
/**
 * Frontend dashboard shortcode rendering.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRC_Submissions_Dashboard {
	private $query;
	private $per_page = 20;

	public function __construct( CRC_Submissions_Query $query ) {
		$this->query = $query;
	}

	public function init() {
		add_shortcode( CRC_SUBMISSIONS_DASHBOARD_SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
	}

	public function maybe_enqueue_assets() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( $post && has_shortcode( $post->post_content, CRC_SUBMISSIONS_DASHBOARD_SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	public function render_shortcode() {
		if ( is_singular() ) {
			CRC_Submissions_Access::remember_dashboard_page( get_queried_object_id() );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $this->current_url() ) );
			exit;
		}

		$this->enqueue_assets();

		if ( did_action( 'wp_head' ) && ! wp_style_is( 'crc-submissions-dashboard', 'done' ) ) {
			wp_print_styles( array( 'crc-submissions-dashboard' ) );
		}

		if ( ! CRC_Submissions_Access::current_user_can_view() ) {
			return '<div class="crc-submissions-dashboard"><div class="crc-dashboard-shell"><div class="crc-notice crc-notice-error"><strong>' . esc_html__( 'Access denied', 'crc-form-submissions-dashboard' ) . '</strong><span>' . esc_html__( 'You do not have permission to view form submissions.', 'crc-form-submissions-dashboard' ) . '</span></div></div></div>';
		}

		ob_start();

		if ( ! $this->query->tables_exist() ) {
			?>
			<div class="crc-submissions-dashboard">
				<div class="crc-dashboard-shell">
					<div class="crc-empty-state crc-empty-state-card">
						<strong><?php esc_html_e( 'No Elementor submissions table found.', 'crc-form-submissions-dashboard' ); ?></strong>
						<span><?php esc_html_e( 'Please make sure Elementor Pro form submissions are enabled.', 'crc-form-submissions-dashboard' ); ?></span>
					</div>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		$filters       = $this->query->normalize_filters();
		$current_page  = $this->query->get_paged_from_request();
		$total         = $this->query->get_total_count( $filters );
		$total_pages   = max( 1, (int) ceil( $total / $this->per_page ) );
		$current_page  = min( $current_page, $total_pages );
		$submissions   = $this->query->get_submissions( $filters, $current_page, $this->per_page );
		$submission_ids = wp_list_pluck( $submissions, 'id' );
		$values_by_id  = $this->query->get_values_for_submissions( $submission_ids );
		$logs_by_id    = $this->query->get_action_logs_for_submissions( $submission_ids );
		$stats         = $this->query->get_stats();

		?>
		<div class="crc-submissions-dashboard">
			<div class="crc-dashboard-shell">
				<?php $this->render_header(); ?>
				<?php $this->render_stats( $stats ); ?>
				<?php $this->render_message(); ?>
				<?php $this->render_filter_card( $filters ); ?>
				<?php $this->render_table_section( $submissions, $values_by_id, $logs_by_id, $current_page, $total_pages, $total, $filters ); ?>
			</div>
		</div>
		<?php

		return ob_get_clean();
	}

	private function enqueue_assets() {
		wp_enqueue_style(
			'crc-submissions-dashboard',
			CRC_SUBMISSIONS_DASHBOARD_URL . 'assets/css/dashboard.css',
			array(),
			CRC_SUBMISSIONS_DASHBOARD_VERSION
		);

		wp_enqueue_script(
			'crc-submissions-dashboard',
			CRC_SUBMISSIONS_DASHBOARD_URL . 'assets/js/dashboard.js',
			array(),
			CRC_SUBMISSIONS_DASHBOARD_VERSION,
			true
		);
	}

	private function render_header() {
		?>
		<header class="crc-dashboard-header">
			<div class="crc-header-copy">
				<span class="crc-dashboard-kicker"><?php esc_html_e( 'CRC Submissions', 'crc-form-submissions-dashboard' ); ?></span>
				<h2><?php esc_html_e( 'Form Submissions Dashboard', 'crc-form-submissions-dashboard' ); ?></h2>
				<p><?php esc_html_e( 'View, filter, search, and export Elementor form submissions.', 'crc-form-submissions-dashboard' ); ?></p>
			</div>
			<div class="crc-header-actions">
				<a class="crc-button crc-export-button" href="<?php echo esc_url( $this->get_export_url() ); ?>">
					<?php esc_html_e( 'Export to CSV', 'crc-form-submissions-dashboard' ); ?>
				</a>
			</div>
		</header>
		<?php
	}

	private function render_stats( $stats ) {
		?>
		<div class="crc-stats-grid">
			<?php
			$this->render_stat_card( __( 'Total Submissions', 'crc-form-submissions-dashboard' ), $stats['total'], 'total' );
			$this->render_stat_card( __( 'Unread Submissions', 'crc-form-submissions-dashboard' ), $stats['unread'], 'unread' );
			$this->render_stat_card( __( 'Read Submissions', 'crc-form-submissions-dashboard' ), $stats['read'], 'read' );
			$this->render_stat_card( __( 'Failed Actions', 'crc-form-submissions-dashboard' ), $stats['failed'], 'failed' );
			?>
		</div>
		<?php
	}

	private function render_stat_card( $label, $value, $variant ) {
		?>
		<div class="<?php echo esc_attr( 'crc-stat-card crc-stat-' . $variant ); ?>">
			<span><?php echo esc_html( $label ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong>
		</div>
		<?php
	}

	private function render_message() {
		$message = isset( $_GET['crc_message'] ) ? sanitize_key( wp_unslash( $_GET['crc_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $message ) ) {
			return;
		}

		$messages = array(
			'marked_read'   => array( 'success', __( 'Marked as read successfully.', 'crc-form-submissions-dashboard' ) ),
			'marked_unread' => array( 'success', __( 'Marked as unread successfully.', 'crc-form-submissions-dashboard' ) ),
			'deleted'       => array( 'success', __( 'Submission deleted.', 'crc-form-submissions-dashboard' ) ),
			'bulk_done'     => array( 'success', __( 'Bulk action completed successfully.', 'crc-form-submissions-dashboard' ) ),
			'error'         => array( 'error', __( 'The requested action could not be completed.', 'crc-form-submissions-dashboard' ) ),
		);

		if ( ! isset( $messages[ $message ] ) ) {
			return;
		}

		$type = $messages[ $message ][0];
		$text = $messages[ $message ][1];
		?>
		<div class="<?php echo esc_attr( 'crc-notice crc-notice-' . $type ); ?>">
			<strong><?php echo esc_html( 'success' === $type ? __( 'Success', 'crc-form-submissions-dashboard' ) : __( 'Notice', 'crc-form-submissions-dashboard' ) ); ?></strong>
			<span><?php echo esc_html( $text ); ?></span>
		</div>
		<?php
	}

	private function render_filter_card( $filters ) {
		?>
		<section class="crc-filter-card" aria-label="<?php esc_attr_e( 'Submission filters', 'crc-form-submissions-dashboard' ); ?>">
			<div class="crc-filter-card-top">
				<?php $this->render_filter_tabs( $filters ); ?>
			</div>
			<?php $this->render_filter_form( $filters ); ?>
			<?php $this->render_bulk_form(); ?>
		</section>
		<?php
	}

	private function render_filter_tabs( $filters ) {
		$tabs = array(
			'all'    => __( 'All', 'crc-form-submissions-dashboard' ),
			'unread' => __( 'Unread', 'crc-form-submissions-dashboard' ),
			'read'   => __( 'Read', 'crc-form-submissions-dashboard' ),
		);
		?>
		<nav class="crc-filter-tabs" aria-label="<?php esc_attr_e( 'Read status', 'crc-form-submissions-dashboard' ); ?>">
			<?php foreach ( $tabs as $status => $label ) : ?>
				<a class="<?php echo esc_attr( 'crc-tab ' . ( $filters['status'] === $status ? 'is-active' : '' ) ); ?>" href="<?php echo esc_url( $this->filter_url( array( 'crc_status' => $status, 'crc_paged' => 1 ) ) ); ?>">
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	private function render_filter_form( $filters ) {
		$forms = $this->query->get_forms();
		$pages = $this->query->get_pages();
		?>
		<form class="crc-filter-form" method="get" action="<?php echo esc_url( $this->current_url_without_query() ); ?>">
			<input type="hidden" name="crc_status" value="<?php echo esc_attr( $filters['status'] ); ?>">

			<label class="crc-field crc-field-page">
				<span><?php esc_html_e( 'Page', 'crc-form-submissions-dashboard' ); ?></span>
				<select name="crc_page">
					<option value="0"><?php esc_html_e( 'All Pages', 'crc-form-submissions-dashboard' ); ?></option>
					<?php foreach ( $pages as $page ) : ?>
						<option value="<?php echo esc_attr( $page['id'] ); ?>" <?php selected( $filters['page'], $page['id'] ); ?>>
							<?php echo esc_html( $page['title'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="crc-field crc-field-form">
				<span><?php esc_html_e( 'Form', 'crc-form-submissions-dashboard' ); ?></span>
				<select name="crc_form">
					<option value=""><?php esc_html_e( 'All Forms', 'crc-form-submissions-dashboard' ); ?></option>
					<?php foreach ( $forms as $form ) : ?>
						<option value="<?php echo esc_attr( $form ); ?>" <?php selected( $filters['form'], $form ); ?>>
							<?php echo esc_html( $form ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="crc-field crc-field-date">
				<span><?php esc_html_e( 'Date', 'crc-form-submissions-dashboard' ); ?></span>
				<select name="crc_date">
					<?php foreach ( $this->date_options() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['date'], $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="crc-field crc-search-field">
				<span><?php esc_html_e( 'Search', 'crc-form-submissions-dashboard' ); ?></span>
				<input type="search" name="crc_search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search form, page, ID, or field value', 'crc-form-submissions-dashboard' ); ?>">
			</label>

			<input type="hidden" name="crc_paged" value="1">
			<div class="crc-filter-actions">
				<button class="crc-button crc-button-primary" type="submit"><?php esc_html_e( 'Apply', 'crc-form-submissions-dashboard' ); ?></button>
				<a class="crc-button crc-button-ghost" href="<?php echo esc_url( $this->current_url_without_query() ); ?>"><?php esc_html_e( 'Reset', 'crc-form-submissions-dashboard' ); ?></a>
			</div>
		</form>
		<?php
	}

	private function render_bulk_form() {
		?>
		<form id="crc-bulk-action-form" class="crc-bulk-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="crc_submissions_bulk_action">
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $this->current_url() ); ?>">
			<?php wp_nonce_field( 'crc_submissions_bulk_action', 'crc_submissions_nonce' ); ?>

			<div class="crc-bulk-bar">
				<div class="crc-bulk-copy">
					<strong><?php esc_html_e( 'Bulk actions', 'crc-form-submissions-dashboard' ); ?></strong>
					<span><?php esc_html_e( 'Select rows in the table, then apply an action.', 'crc-form-submissions-dashboard' ); ?></span>
				</div>
				<div class="crc-bulk-controls">
					<select name="crc_bulk_action" aria-label="<?php esc_attr_e( 'Bulk actions', 'crc-form-submissions-dashboard' ); ?>">
						<option value=""><?php esc_html_e( 'Choose action', 'crc-form-submissions-dashboard' ); ?></option>
						<option value="mark_read"><?php esc_html_e( 'Mark as Read', 'crc-form-submissions-dashboard' ); ?></option>
						<option value="mark_unread"><?php esc_html_e( 'Mark as Unread', 'crc-form-submissions-dashboard' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete', 'crc-form-submissions-dashboard' ); ?></option>
					</select>
					<button class="crc-button crc-button-secondary" type="submit"><?php esc_html_e( 'Apply', 'crc-form-submissions-dashboard' ); ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	private function render_table_section( $submissions, $values_by_id, $logs_by_id, $current_page, $total_pages, $total, $filters ) {
		?>
		<section class="crc-table-card">
			<div class="crc-table-card-header">
				<div>
					<h3><?php esc_html_e( 'Submissions', 'crc-form-submissions-dashboard' ); ?></h3>
					<p><?php esc_html_e( 'Latest matching Elementor form entries.', 'crc-form-submissions-dashboard' ); ?></p>
				</div>
				<span class="crc-table-count">
					<?php echo esc_html( sprintf( _n( '%s result', '%s results', $total, 'crc-form-submissions-dashboard' ), number_format_i18n( $total ) ) ); ?>
				</span>
			</div>

			<?php if ( empty( $submissions ) ) : ?>
				<div class="crc-empty-state">
					<strong><?php esc_html_e( 'No submissions found', 'crc-form-submissions-dashboard' ); ?></strong>
					<span><?php esc_html_e( 'Try adjusting the filters or search keyword.', 'crc-form-submissions-dashboard' ); ?></span>
				</div>
			<?php else : ?>
				<div class="crc-table-wrap">
					<table class="crc-submissions-table">
						<thead>
							<tr>
								<th class="crc-col-check"><input type="checkbox" class="crc-select-all" aria-label="<?php esc_attr_e( 'Select all submissions', 'crc-form-submissions-dashboard' ); ?>"></th>
								<th><?php esc_html_e( 'Main', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'Actions Status', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'Form', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'Page', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'ID', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'Submission Date', 'crc-form-submissions-dashboard' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'crc-form-submissions-dashboard' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $submissions as $submission ) : ?>
								<?php
								$submission_id = absint( $submission->id );
								$values = isset( $values_by_id[ $submission_id ] ) ? $values_by_id[ $submission_id ] : array();
								$logs = isset( $logs_by_id[ $submission_id ] ) ? $logs_by_id[ $submission_id ] : array();
								$this->render_table_row( $submission, $values, $logs );
								?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<?php $this->render_pagination( $current_page, $total_pages, $total, $filters ); ?>
		</section>
		<?php

		foreach ( $submissions as $submission ) {
			$submission_id = absint( $submission->id );
			$values = isset( $values_by_id[ $submission_id ] ) ? $values_by_id[ $submission_id ] : array();
			$logs = isset( $logs_by_id[ $submission_id ] ) ? $logs_by_id[ $submission_id ] : array();
			$this->render_modal( $submission, $values, $logs );
		}
	}

	private function render_table_row( $submission, $values, $logs ) {
		$submission_id = absint( $submission->id );
		$main = $this->query->get_main_display_value( $values );
		$action_status = $this->query->get_action_status( $logs );
		$page_title = $this->query->get_page_title_for_submission( $submission );
		$is_read = ! empty( $submission->is_read );
		?>
		<tr class="<?php echo esc_attr( $is_read ? 'is-read' : 'is-unread' ); ?>">
			<td class="crc-col-check">
				<input type="checkbox" form="crc-bulk-action-form" name="submission_ids[]" value="<?php echo esc_attr( $submission_id ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Select submission %d', 'crc-form-submissions-dashboard' ), $submission_id ) ); ?>">
			</td>
			<td class="crc-main-column">
				<div class="crc-main-cell">
					<strong><?php echo esc_html( $main ); ?></strong>
					<span class="<?php echo esc_attr( 'crc-badge crc-badge-soft ' . ( $is_read ? 'crc-badge-read' : 'crc-badge-unread' ) ); ?>">
						<?php echo esc_html( $is_read ? __( 'Read', 'crc-form-submissions-dashboard' ) : __( 'Unread', 'crc-form-submissions-dashboard' ) ); ?>
					</span>
				</div>
			</td>
			<td><?php $this->render_action_status_badge( $action_status ); ?></td>
			<td>
				<div class="crc-stacked-cell">
					<strong><?php echo esc_html( $submission->form_name ); ?></strong>
					<?php if ( ! empty( $submission->element_id ) ) : ?>
						<span><?php echo esc_html( sprintf( __( 'Element ID: %s', 'crc-form-submissions-dashboard' ), $submission->element_id ) ); ?></span>
					<?php endif; ?>
				</div>
			</td>
			<td class="crc-page-column">
				<?php if ( ! empty( $submission->referer ) ) : ?>
					<a class="crc-page-link" href="<?php echo esc_url( $submission->referer ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $page_title ); ?>"><?php echo esc_html( $page_title ); ?></a>
				<?php else : ?>
					<span class="crc-page-link" title="<?php echo esc_attr( $page_title ); ?>"><?php echo esc_html( $page_title ); ?></span>
				<?php endif; ?>
			</td>
			<td><span class="crc-id-chip"><?php echo esc_html( '#' . $submission_id ); ?></span></td>
			<td><time class="crc-date-text"><?php echo esc_html( $this->query->format_submission_date( $submission->created_at ) ); ?></time></td>
			<td class="crc-row-actions">
				<button class="crc-row-action-link crc-row-action-primary" type="button" data-crc-open-modal="crc-submission-modal-<?php echo esc_attr( $submission_id ); ?>">
					<?php esc_html_e( 'View Details', 'crc-form-submissions-dashboard' ); ?>
				</button>
				<?php $this->render_row_action_button( $submission_id, $is_read ? 'mark_unread' : 'mark_read', $is_read ? __( 'Mark Unread', 'crc-form-submissions-dashboard' ) : __( 'Mark Read', 'crc-form-submissions-dashboard' ) ); ?>
				<?php $this->render_row_action_button( $submission_id, 'delete', __( 'Delete', 'crc-form-submissions-dashboard' ), true ); ?>
			</td>
		</tr>
		<?php
	}

	private function render_row_action_button( $submission_id, $action, $label, $confirm = false ) {
		?>
		<form class="<?php echo esc_attr( 'crc-inline-form ' . ( $confirm ? 'crc-delete-form' : '' ) ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="crc_submission_row_action">
			<input type="hidden" name="crc_submission_action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="submission_id" value="<?php echo esc_attr( $submission_id ); ?>">
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $this->current_url() ); ?>">
			<?php wp_nonce_field( 'crc_submission_row_action_' . $submission_id, 'crc_submissions_nonce' ); ?>
			<button class="<?php echo esc_attr( 'crc-row-action-link ' . ( $confirm ? 'crc-row-action-danger' : 'crc-row-action-neutral' ) ); ?>" type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	private function render_modal( $submission, $values, $logs ) {
		$submission_id = absint( $submission->id );
		$page_title = $this->query->get_page_title_for_submission( $submission );
		$action_status = $this->query->get_action_status( $logs );
		$is_read = ! empty( $submission->is_read );
		?>
		<div class="crc-modal" id="crc-submission-modal-<?php echo esc_attr( $submission_id ); ?>" aria-hidden="true">
			<div class="crc-modal-backdrop" data-crc-close-modal></div>
			<div class="crc-modal-panel" role="dialog" aria-modal="true" aria-labelledby="crc-modal-title-<?php echo esc_attr( $submission_id ); ?>">
				<div class="crc-modal-header">
					<div>
						<span class="crc-modal-kicker"><?php esc_html_e( 'Submission Details', 'crc-form-submissions-dashboard' ); ?></span>
						<h3 id="crc-modal-title-<?php echo esc_attr( $submission_id ); ?>">
							<?php echo esc_html( sprintf( __( 'Submission #%d', 'crc-form-submissions-dashboard' ), $submission_id ) ); ?>
						</h3>
					</div>
					<button class="crc-modal-close" type="button" data-crc-close-modal aria-label="<?php esc_attr_e( 'Close modal', 'crc-form-submissions-dashboard' ); ?>">&times;</button>
				</div>

				<div class="crc-modal-body">
					<section class="crc-modal-section">
						<div class="crc-section-heading">
							<h4><?php esc_html_e( 'Submission Info', 'crc-form-submissions-dashboard' ); ?></h4>
							<?php $this->render_action_status_badge( $action_status ); ?>
						</div>
						<div class="crc-modal-grid">
							<?php
							$this->render_detail_item( __( 'Form name', 'crc-form-submissions-dashboard' ), $submission->form_name );
							$this->render_detail_item( __( 'Element ID', 'crc-form-submissions-dashboard' ), $submission->element_id );
							$this->render_detail_item( __( 'Page title', 'crc-form-submissions-dashboard' ), $page_title );
							$this->render_detail_item( __( 'Referer URL', 'crc-form-submissions-dashboard' ), $submission->referer );
							$this->render_detail_item( __( 'Submission date', 'crc-form-submissions-dashboard' ), $this->query->format_submission_date( $submission->created_at ) );
							$this->render_detail_item( __( 'Status', 'crc-form-submissions-dashboard' ), $submission->status );
							$this->render_detail_item( __( 'Read status', 'crc-form-submissions-dashboard' ), $is_read ? __( 'Read', 'crc-form-submissions-dashboard' ) : __( 'Unread', 'crc-form-submissions-dashboard' ) );
							?>
						</div>
					</section>

					<section class="crc-modal-section">
						<div class="crc-section-heading">
							<h4><?php esc_html_e( 'Visitor Info', 'crc-form-submissions-dashboard' ); ?></h4>
						</div>
						<div class="crc-modal-grid">
							<?php
							$this->render_detail_item( __( 'User IP', 'crc-form-submissions-dashboard' ), $submission->user_ip );
							$this->render_detail_item( __( 'User Agent', 'crc-form-submissions-dashboard' ), $submission->user_agent );
							?>
						</div>
					</section>

					<section class="crc-modal-section">
						<div class="crc-section-heading">
							<h4><?php esc_html_e( 'Action Logs', 'crc-form-submissions-dashboard' ); ?></h4>
						</div>
						<?php if ( empty( $logs ) ) : ?>
							<p class="crc-muted"><?php esc_html_e( 'No action logs found.', 'crc-form-submissions-dashboard' ); ?></p>
						<?php else : ?>
							<div class="crc-detail-table-wrap">
								<table class="crc-detail-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Label', 'crc-form-submissions-dashboard' ); ?></th>
											<th><?php esc_html_e( 'Name', 'crc-form-submissions-dashboard' ); ?></th>
											<th><?php esc_html_e( 'Status', 'crc-form-submissions-dashboard' ); ?></th>
											<th><?php esc_html_e( 'Log', 'crc-form-submissions-dashboard' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $logs as $log ) : ?>
											<tr>
												<td><?php echo esc_html( $log->action_label ); ?></td>
												<td><?php echo esc_html( $log->action_name ); ?></td>
												<td><?php echo esc_html( $log->status ); ?></td>
												<td><pre><?php echo esc_html( $log->log ); ?></pre></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</section>

					<section class="crc-modal-section">
						<div class="crc-section-heading">
							<h4><?php esc_html_e( 'Submitted Fields', 'crc-form-submissions-dashboard' ); ?></h4>
						</div>
						<?php if ( empty( $values ) ) : ?>
							<p class="crc-muted"><?php esc_html_e( 'No submitted fields found.', 'crc-form-submissions-dashboard' ); ?></p>
						<?php else : ?>
							<div class="crc-fields-list">
								<?php $labels = $this->query->get_form_field_labels( $submission->post_id, $submission->element_id ); ?>
								<?php foreach ( $values as $value ) : ?>
									<?php
									if ( '' === trim( (string) $value->value ) ) {
										continue;
									}
									$key = (string) $value->key;
									$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;

									if ( strpos( $label, 'field_' ) === 0 ) {
										continue;
									}
									?>
									<div class="crc-field-row">
										<span><?php echo esc_html( $label ); ?></span>
										<pre><?php echo esc_html( $value->value ); ?></pre>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</section>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_detail_item( $label, $value ) {
		?>
		<div class="crc-detail-item">
			<span><?php echo esc_html( $label ); ?></span>
			<strong><?php echo esc_html( '' !== (string) $value ? $value : __( '-', 'crc-form-submissions-dashboard' ) ); ?></strong>
		</div>
		<?php
	}

	private function render_action_status_badge( $status ) {
		$status = in_array( $status, array( 'success', 'failed', 'unknown' ), true ) ? $status : 'unknown';
		$labels = array(
			'success' => __( 'Success', 'crc-form-submissions-dashboard' ),
			'failed'  => __( 'Failed', 'crc-form-submissions-dashboard' ),
			'unknown' => __( 'Unknown', 'crc-form-submissions-dashboard' ),
		);
		?>
		<span class="<?php echo esc_attr( 'crc-badge crc-badge-' . $status ); ?>">
			<?php echo esc_html( $labels[ $status ] ); ?>
		</span>
		<?php
	}

	private function render_pagination( $current_page, $total_pages, $total, $filters ) {
		?>
		<footer class="crc-pagination">
			<span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: total count, 2: current page, 3: total pages */
						__( '%1$s submissions. Page %2$s of %3$s.', 'crc-form-submissions-dashboard' ),
						number_format_i18n( $total ),
						number_format_i18n( $current_page ),
						number_format_i18n( $total_pages )
					)
				);
				?>
			</span>
			<div class="crc-pagination-links">
				<a class="<?php echo esc_attr( $current_page <= 1 ? 'is-disabled' : '' ); ?>" href="<?php echo esc_url( $this->pagination_url( 1, $filters ) ); ?>"><?php esc_html_e( 'First', 'crc-form-submissions-dashboard' ); ?></a>
				<a class="<?php echo esc_attr( $current_page <= 1 ? 'is-disabled' : '' ); ?>" href="<?php echo esc_url( $this->pagination_url( max( 1, $current_page - 1 ), $filters ) ); ?>"><?php esc_html_e( 'Previous', 'crc-form-submissions-dashboard' ); ?></a>
				<a class="<?php echo esc_attr( $current_page >= $total_pages ? 'is-disabled' : '' ); ?>" href="<?php echo esc_url( $this->pagination_url( min( $total_pages, $current_page + 1 ), $filters ) ); ?>"><?php esc_html_e( 'Next', 'crc-form-submissions-dashboard' ); ?></a>
				<a class="<?php echo esc_attr( $current_page >= $total_pages ? 'is-disabled' : '' ); ?>" href="<?php echo esc_url( $this->pagination_url( $total_pages, $filters ) ); ?>"><?php esc_html_e( 'Last', 'crc-form-submissions-dashboard' ); ?></a>
			</div>
		</footer>
		<?php
	}

	private function date_options() {
		return array(
			'all'          => __( 'All Time', 'crc-form-submissions-dashboard' ),
			'today'        => __( 'Today', 'crc-form-submissions-dashboard' ),
			'yesterday'    => __( 'Yesterday', 'crc-form-submissions-dashboard' ),
			'last_7_days'  => __( 'Last 7 Days', 'crc-form-submissions-dashboard' ),
			'last_30_days' => __( 'Last 30 Days', 'crc-form-submissions-dashboard' ),
			'this_month'   => __( 'This Month', 'crc-form-submissions-dashboard' ),
			'last_month'   => __( 'Last Month', 'crc-form-submissions-dashboard' ),
		);
	}

	private function get_export_url() {
		$filters = $this->query->normalize_filters();
		$args = array(
			'action'           => 'crc_submissions_export',
			'crc_export_nonce' => wp_create_nonce( 'crc_submissions_export' ),
			'crc_status'       => $filters['status'],
			'crc_form'         => $filters['form'],
			'crc_page'         => $filters['page'],
			'crc_date'         => $filters['date'],
			'crc_search'       => $filters['search'],
		);

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	private function pagination_url( $page, $filters ) {
		return add_query_arg(
			array(
				'crc_status' => $filters['status'],
				'crc_form'   => $filters['form'],
				'crc_page'   => $filters['page'],
				'crc_date'   => $filters['date'],
				'crc_search' => $filters['search'],
				'crc_paged'  => max( 1, absint( $page ) ),
			),
			$this->current_url_without_query()
		);
	}

	private function filter_url( $overrides ) {
		$filters = $this->query->normalize_filters();
		$args = array(
			'crc_status' => $filters['status'],
			'crc_form'   => $filters['form'],
			'crc_page'   => $filters['page'],
			'crc_date'   => $filters['date'],
			'crc_search' => $filters['search'],
			'crc_paged'  => $this->query->get_paged_from_request(),
		);

		return add_query_arg( array_merge( $args, $overrides ), $this->current_url_without_query() );
	}

	private function current_url() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return home_url( $request_uri );
	}

	private function current_url_without_query() {
		return remove_query_arg(
			array( 'crc_status', 'crc_form', 'crc_page', 'crc_date', 'crc_search', 'crc_paged', 'crc_message' ),
			$this->current_url()
		);
	}
}
