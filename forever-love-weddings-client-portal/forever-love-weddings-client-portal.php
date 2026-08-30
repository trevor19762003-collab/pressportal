<?php
/**
 * Plugin Name: Forever Love Weddings Client Portal
 * Plugin URI:  https://foreverlove-wedding.com
 * Description: A secure, elegant front-end client portal for Forever Love Weddings — billing, invoices, wedding scripts, tasks, and messaging. Clients never access the WordPress dashboard.
 * Version:     1.0.4
 * Author:      Forever Love Weddings
 * Author URI:  https://foreverlove-wedding.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: flw-client-portal
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package FLW_Client_Portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLW_CLIENT_PORTAL_VERSION', '1.0.4' );
define( 'FLW_CLIENT_PORTAL_FILE', __FILE__ );
define( 'FLW_CLIENT_PORTAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'FLW_CLIENT_PORTAL_URL', plugin_dir_url( __FILE__ ) );
define( 'FLW_CLIENT_PORTAL_BASENAME', plugin_basename( __FILE__ ) );

require_once FLW_CLIENT_PORTAL_PATH . 'includes/class-flw-settings.php';
require_once FLW_CLIENT_PORTAL_PATH . 'includes/class-flw-tasks.php';
require_once FLW_CLIENT_PORTAL_PATH . 'includes/class-flw-messages.php';
require_once FLW_CLIENT_PORTAL_PATH . 'includes/class-flw-portal.php';

/**
 * Core plugin bootstrap.
 */
final class FLW_Client_Portal {

	/**
	 * Singleton instance.
	 *
	 * @var FLW_Client_Portal|null
	 */
	private static $instance = null;

	/**
	 * Whether the current request contains the portal shortcode.
	 *
	 * @var bool
	 */
	private $shortcode_present = false;

	/**
	 * Get singleton instance.
	 *
	 * @return FLW_Client_Portal
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'plugins_loaded', array( $this, 'init_components' ) );

		add_filter( 'the_posts', array( $this, 'detect_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'block_client_admin' ) );
		add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar' ) );
		add_action( 'admin_bar_menu', array( $this, 'remove_admin_bar_for_clients' ), 999 );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'flw-client-portal', false, dirname( FLW_CLIENT_PORTAL_BASENAME ) . '/languages' );
	}

	/**
	 * Instantiate feature classes.
	 */
	public function init_components() {
		FLW_Settings::instance();
		FLW_Tasks::instance();
		FLW_Messages::instance();
		FLW_Portal::instance();
	}

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		add_role(
			'flw_client',
			__( 'FLW Client', 'flw-client-portal' ),
			array(
				'read' => true,
			)
		);

		if ( false === get_option( 'flw_client_portal_options' ) ) {
			add_option( 'flw_client_portal_options', FLW_Settings::defaults() );
		}

		FLW_Tasks::register_post_type();
		FLW_Messages::register_post_type();
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Register the portal shortcode.
	 */
	public function register_shortcode() {
		add_shortcode( 'flw_client_portal', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Detect shortcode in queried posts so assets load only when needed.
	 *
	 * @param WP_Post[] $posts Queried posts.
	 * @return WP_Post[]
	 */
	public function detect_shortcode( $posts ) {
		if ( empty( $posts ) || is_admin() ) {
			return $posts;
		}

		foreach ( $posts as $post ) {
			if ( is_object( $post ) && isset( $post->post_content ) && has_shortcode( $post->post_content, 'flw_client_portal' ) ) {
				$this->shortcode_present = true;
				break;
			}
		}

		return $posts;
	}

	/**
	 * Enqueue CSS/JS only on portal pages.
	 */
	public function enqueue_assets() {
		if ( ! $this->shortcode_present ) {
			return;
		}

		$this->register_portal_assets();
		wp_enqueue_style( 'flw-client-portal' );
		wp_enqueue_script( 'flw-client-portal' );
	}

	/**
	 * Register portal assets (also used as a shortcode fallback).
	 */
	public function register_portal_assets() {
		wp_register_style(
			'flw-client-portal',
			FLW_CLIENT_PORTAL_URL . 'assets/css/flw-portal.css',
			array(),
			FLW_CLIENT_PORTAL_VERSION
		);

		wp_register_script(
			'flw-client-portal',
			FLW_CLIENT_PORTAL_URL . 'assets/js/flw-portal.js',
			array(),
			FLW_CLIENT_PORTAL_VERSION,
			true
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public function render_shortcode() {
		$this->register_portal_assets();
		wp_enqueue_style( 'flw-client-portal' );
		wp_enqueue_script( 'flw-client-portal' );

		return FLW_Portal::instance()->render();
	}

	/**
	 * Redirect clients to the portal after login.
	 *
	 * @param string           $redirect_to           Default redirect.
	 * @param string           $requested_redirect_to Requested redirect.
	 * @param WP_User|WP_Error $user                  Authenticating user.
	 * @return string
	 */
	public function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		unset( $requested_redirect_to );

		if ( $user instanceof WP_User && self::is_client_only( $user ) ) {
			return self::get_portal_url();
		}

		return $redirect_to;
	}

	/**
	 * Block wp-admin for client-only users (AJAX allowed).
	 */
	public function block_client_admin() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			return;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		if ( ! self::is_client_only() ) {
			return;
		}

		wp_safe_redirect( self::get_portal_url() );
		exit;
	}

	/**
	 * Hide the admin bar for client-only users.
	 *
	 * @param bool $show Whether to show the admin bar.
	 * @return bool
	 */
	public function maybe_hide_admin_bar( $show ) {
		if ( self::is_client_only() ) {
			return false;
		}

		return $show;
	}

	/**
	 * Extra admin-bar cleanup for clients.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
	 */
	public function remove_admin_bar_for_clients( $wp_admin_bar ) {
		if ( ! self::is_client_only() ) {
			return;
		}

		$wp_admin_bar->remove_node( 'wp-logo' );
		$wp_admin_bar->remove_node( 'site-name' );
		$wp_admin_bar->remove_node( 'dashboard' );
	}

	/**
	 * Whether a user is a client without elevated capabilities.
	 *
	 * @param WP_User|null $user User object.
	 * @return bool
	 */
	public static function is_client_only( $user = null ) {
		if ( ! $user instanceof WP_User ) {
			$user = wp_get_current_user();
		}

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		if ( user_can( $user, 'manage_options' ) ) {
			return false;
		}

		return in_array( 'flw_client', (array) $user->roles, true );
	}

	/**
	 * Whether the current user may use the client portal.
	 *
	 * @param WP_User|null $user User object.
	 * @return bool
	 */
	public static function can_access_portal( $user = null ) {
		if ( ! $user instanceof WP_User ) {
			$user = wp_get_current_user();
		}

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		if ( user_can( $user, 'manage_options' ) ) {
			return true;
		}

		return in_array( 'flw_client', (array) $user->roles, true );
	}

	/**
	 * Front-end portal URL (first page containing the shortcode).
	 *
	 * @return string
	 */
	public static function get_portal_url() {
		$cached = get_transient( 'flw_portal_page_url' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 100,
			)
		);

		foreach ( $pages as $page ) {
			if ( has_shortcode( $page->post_content, 'flw_client_portal' ) ) {
				$url = get_permalink( $page );
				set_transient( 'flw_portal_page_url', $url, DAY_IN_SECONDS );
				return $url;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Send an email through wp_mail when the matching toggle is enabled.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 * @param string $toggle  Options key for the notification toggle.
	 * @return bool
	 */
	public static function send_mail( $to, $subject, $body, $toggle ) {
		$options = FLW_Settings::get_options();

		if ( empty( $options[ $toggle ] ) ) {
			return false;
		}

		$to = sanitize_email( $to );
		if ( ! is_email( $to ) ) {
			return false;
		}

		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
		);

		return wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Admin notification inbox address.
	 *
	 * @return string
	 */
	public static function get_admin_notify_email() {
		$options = FLW_Settings::get_options();
		$email   = isset( $options['admin_email'] ) ? sanitize_email( $options['admin_email'] ) : '';

		if ( ! is_email( $email ) ) {
			$email = sanitize_email( get_option( 'admin_email' ) );
		}

		return $email;
	}
}

register_activation_hook( FLW_CLIENT_PORTAL_FILE, array( 'FLW_Client_Portal', 'activate' ) );
register_deactivation_hook( FLW_CLIENT_PORTAL_FILE, array( 'FLW_Client_Portal', 'deactivate' ) );

/**
 * Boot the plugin.
 */
function flw_client_portal() {
	return FLW_Client_Portal::instance();
}

flw_client_portal();
