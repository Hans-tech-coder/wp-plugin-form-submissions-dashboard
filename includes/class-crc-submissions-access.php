<?php
/**
 * Access control for the CRC submissions dashboard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRC_Submissions_Access {
	const ROLE_SLUG          = 'crc_submission_viewer';
	const CAPABILITY         = 'view_crc_submissions';
	const DASHBOARD_PAGE_OPT = 'crc_submissions_dashboard_page_id';

	public static function activate() {
		add_role(
			self::ROLE_SLUG,
			__( 'CRC Submission Viewer', 'crc-form-submissions-dashboard' ),
			array(
				'read'                 => true,
				self::CAPABILITY       => true,
			)
		);

		self::ensure_roles_and_caps();
	}

	public static function ensure_roles_and_caps() {
		if ( ! get_role( self::ROLE_SLUG ) ) {
			add_role(
				self::ROLE_SLUG,
				__( 'CRC Submission Viewer', 'crc-form-submissions-dashboard' ),
				array(
					'read'           => true,
					self::CAPABILITY => true,
				)
			);
		}

		$viewer_role = get_role( self::ROLE_SLUG );
		if ( $viewer_role ) {
			if ( ! $viewer_role->has_cap( 'read' ) ) {
				$viewer_role->add_cap( 'read' );
			}
			if ( ! $viewer_role->has_cap( self::CAPABILITY ) ) {
				$viewer_role->add_cap( self::CAPABILITY );
			}
		}

		$admin_role = get_role( 'administrator' );
		if ( $admin_role && ! $admin_role->has_cap( self::CAPABILITY ) ) {
			$admin_role->add_cap( self::CAPABILITY );
		}
	}

	public function init() {
		add_action( 'init', array( __CLASS__, 'ensure_roles_and_caps' ) );
		add_action( 'admin_init', array( $this, 'redirect_viewers_from_admin' ) );
		add_action( 'template_redirect', array( $this, 'redirect_guests_from_dashboard' ) );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
	}

	public static function current_user_can_view() {
		return current_user_can( self::CAPABILITY ) || current_user_can( 'manage_options' );
	}

	public static function remember_dashboard_page( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 && 'publish' === get_post_status( $post_id ) ) {
			update_option( self::DASHBOARD_PAGE_OPT, $post_id, false );
		}
	}

	public static function get_dashboard_url() {
		$page_id = absint( get_option( self::DASHBOARD_PAGE_OPT ) );
		if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
			$url = get_permalink( $page_id );
			if ( $url ) {
				return $url;
			}
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				's'              => '[' . CRC_SUBMISSIONS_DASHBOARD_SHORTCODE,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $pages ) ) {
			self::remember_dashboard_page( $pages[0] );
			$url = get_permalink( $pages[0] );
			if ( $url ) {
				return $url;
			}
		}

		return home_url( '/' );
	}

	public function redirect_viewers_from_admin() {
		if ( ! is_user_logged_in() || wp_doing_ajax() || current_user_can( 'manage_options' ) ) {
			return;
		}

		global $pagenow;
		if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
			return;
		}

		$user = wp_get_current_user();
		if ( in_array( self::ROLE_SLUG, (array) $user->roles, true ) ) {
			wp_safe_redirect( self::get_dashboard_url() );
			exit;
		}
	}

	public function redirect_guests_from_dashboard() {
		if ( ! is_singular() || is_user_logged_in() ) {
			return;
		}

		$post = get_post();
		if ( ! $post || ! has_shortcode( $post->post_content, CRC_SUBMISSIONS_DASHBOARD_SHORTCODE ) ) {
			return;
		}

		$redirect_url = get_permalink( $post );
		wp_safe_redirect( wp_login_url( $redirect_url ) );
		exit;
	}

	public function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! $user instanceof WP_User || is_wp_error( $user ) ) {
			return $redirect_to;
		}

		if ( user_can( $user, self::CAPABILITY ) && empty( $requested_redirect_to ) ) {
			return self::get_dashboard_url();
		}

		return $redirect_to;
	}
}
