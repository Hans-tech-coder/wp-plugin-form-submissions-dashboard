<?php
/**
 * Plugin Name: CRC Form Submissions Dashboard
 * Description: Secure frontend dashboard for viewing, filtering, reading, and exporting Elementor Pro form submissions.
 * Version: 1.0.1
 * Author: HansTech
 * Text Domain: crc-form-submissions-dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRC_SUBMISSIONS_DASHBOARD_VERSION', '1.0.1' );
define( 'CRC_SUBMISSIONS_DASHBOARD_FILE', __FILE__ );
define( 'CRC_SUBMISSIONS_DASHBOARD_PATH', plugin_dir_path( __FILE__ ) );
define( 'CRC_SUBMISSIONS_DASHBOARD_URL', plugin_dir_url( __FILE__ ) );
define( 'CRC_SUBMISSIONS_DASHBOARD_SHORTCODE', 'crc_form_submissions_dashboard' );

require_once CRC_SUBMISSIONS_DASHBOARD_PATH . 'includes/class-crc-submissions-access.php';
require_once CRC_SUBMISSIONS_DASHBOARD_PATH . 'includes/class-crc-submissions-query.php';
require_once CRC_SUBMISSIONS_DASHBOARD_PATH . 'includes/class-crc-submissions-dashboard.php';
require_once CRC_SUBMISSIONS_DASHBOARD_PATH . 'includes/class-crc-submissions-export.php';
require_once CRC_SUBMISSIONS_DASHBOARD_PATH . 'includes/class-crc-submissions-actions.php';

register_activation_hook( __FILE__, array( 'CRC_Submissions_Access', 'activate' ) );

function crc_form_submissions_dashboard_bootstrap() {
	$access = new CRC_Submissions_Access();
	$query  = new CRC_Submissions_Query();

	$access->init();

	$dashboard = new CRC_Submissions_Dashboard( $query );
	$dashboard->init();

	$export = new CRC_Submissions_Export( $query );
	$export->init();

	$actions = new CRC_Submissions_Actions( $query );
	$actions->init();
}
add_action( 'plugins_loaded', 'crc_form_submissions_dashboard_bootstrap' );

function crc_form_submissions_dashboard_admin_menu() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	add_management_page(
		__( 'CRC Submissions Dashboard', 'crc-form-submissions-dashboard' ),
		__( 'CRC Submissions Dashboard', 'crc-form-submissions-dashboard' ),
		'manage_options',
		'crc-submissions-dashboard',
		'crc_form_submissions_dashboard_admin_page'
	);
}
add_action( 'admin_menu', 'crc_form_submissions_dashboard_admin_menu' );

function crc_form_submissions_dashboard_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'CRC Form Submissions Dashboard', 'crc-form-submissions-dashboard' ); ?></h1>
		<p><?php esc_html_e( 'CRC Form Submissions Dashboard is active.', 'crc-form-submissions-dashboard' ); ?></p>
		<p>
			<?php esc_html_e( 'Use this shortcode on any page:', 'crc-form-submissions-dashboard' ); ?>
			<code>[crc_form_submissions_dashboard]</code>
		</p>
		<p>
			<?php esc_html_e( 'To give frontend-only access, create a user with the role:', 'crc-form-submissions-dashboard' ); ?>
			<strong><?php esc_html_e( 'CRC Submission Viewer', 'crc-form-submissions-dashboard' ); ?></strong>
		</p>
	</div>
	<?php
}
