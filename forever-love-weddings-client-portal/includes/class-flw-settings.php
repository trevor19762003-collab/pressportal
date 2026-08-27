<?php
/**
 * Admin settings and per-client user meta.
 *
 * @package FLW_Client_Portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, options page, and user profile fields.
 */
class FLW_Settings {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'flw_client_portal_options';

	/**
	 * Singleton.
	 *
	 * @var FLW_Settings|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return FLW_Settings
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'save_post_page', array( $this, 'clear_portal_url_cache' ) );
		add_action( 'save_post_post', array( $this, 'clear_portal_url_cache' ) );

		add_action( 'show_user_profile', array( $this, 'render_user_fields' ) );
		add_action( 'edit_user_profile', array( $this, 'render_user_fields' ) );
		add_action( 'personal_options_update', array( $this, 'save_user_fields' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_user_fields' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'payment_url'                => 'https://foreverlove-wedding.com/payment',
			'scripts_url'                => '',
			'admin_email'                => get_option( 'admin_email' ),
			'notify_new_task'            => 1,
			'notify_new_client_message'  => 1,
			'notify_admin_reply'         => 1,
		);
	}

	/**
	 * Merged options.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_options() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Admin menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'FLW Client Portal', 'flw-client-portal' ),
			__( 'FLW Client Portal', 'flw-client-portal' ),
			'manage_options',
			'flw-client-portal',
			array( $this, 'render_settings_page' ),
			'dashicons-heart',
			58
		);

		add_submenu_page(
			'flw-client-portal',
			__( 'Settings', 'flw-client-portal' ),
			__( 'Settings', 'flw-client-portal' ),
			'manage_options',
			'flw-client-portal',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register setting and fields.
	 */
	public function register_settings() {
		register_setting(
			'flw_client_portal',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'flw_portal_links',
			__( 'Portal links', 'flw-client-portal' ),
			array( $this, 'render_links_section' ),
			'flw-client-portal'
		);

		add_settings_field(
			'payment_url',
			__( 'Payment URL', 'flw-client-portal' ),
			array( $this, 'render_text_field' ),
			'flw-client-portal',
			'flw_portal_links',
			array(
				'key'         => 'payment_url',
				'type'        => 'url',
				'description' => __( 'Default Pay Now destination for all clients.', 'flw-client-portal' ),
			)
		);

		add_settings_field(
			'scripts_url',
			__( 'Global Wedding Scripts URL', 'flw-client-portal' ),
			array( $this, 'render_text_field' ),
			'flw-client-portal',
			'flw_portal_links',
			array(
				'key'         => 'scripts_url',
				'type'        => 'url',
				'description' => __( 'Used unless a client has a per-user override.', 'flw-client-portal' ),
			)
		);

		add_settings_section(
			'flw_portal_notifications',
			__( 'Email notifications', 'flw-client-portal' ),
			array( $this, 'render_notifications_section' ),
			'flw-client-portal'
		);

		add_settings_field(
			'admin_email',
			__( 'Global admin notification email', 'flw-client-portal' ),
			array( $this, 'render_text_field' ),
			'flw-client-portal',
			'flw_portal_notifications',
			array(
				'key'         => 'admin_email',
				'type'        => 'email',
				'description' => __( 'Receives new client messages. Defaults to the WordPress admin email.', 'flw-client-portal' ),
			)
		);

		add_settings_field(
			'notify_new_task',
			__( 'New task assigned', 'flw-client-portal' ),
			array( $this, 'render_checkbox_field' ),
			'flw-client-portal',
			'flw_portal_notifications',
			array(
				'key'   => 'notify_new_task',
				'label' => __( 'Email the client when a task is assigned.', 'flw-client-portal' ),
			)
		);

		add_settings_field(
			'notify_new_client_message',
			__( 'New client message', 'flw-client-portal' ),
			array( $this, 'render_checkbox_field' ),
			'flw-client-portal',
			'flw_portal_notifications',
			array(
				'key'   => 'notify_new_client_message',
				'label' => __( 'Email the admin when a client sends a message.', 'flw-client-portal' ),
			)
		);

		add_settings_field(
			'notify_admin_reply',
			__( 'Admin reply', 'flw-client-portal' ),
			array( $this, 'render_checkbox_field' ),
			'flw-client-portal',
			'flw_portal_notifications',
			array(
				'key'   => 'notify_admin_reply',
				'label' => __( 'Email the client when an admin replies.', 'flw-client-portal' ),
			)
		);
	}

	/**
	 * Sanitize options array.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize_options( $input ) {
		$defaults = self::defaults();
		$output   = $defaults;

		if ( ! is_array( $input ) ) {
			return $output;
		}

		$output['payment_url'] = isset( $input['payment_url'] ) ? esc_url_raw( trim( (string) $input['payment_url'] ) ) : $defaults['payment_url'];
		if ( '' === $output['payment_url'] ) {
			$output['payment_url'] = $defaults['payment_url'];
		}

		$output['scripts_url'] = isset( $input['scripts_url'] ) ? esc_url_raw( trim( (string) $input['scripts_url'] ) ) : '';

		$email = isset( $input['admin_email'] ) ? sanitize_email( (string) $input['admin_email'] ) : '';
		$output['admin_email'] = is_email( $email ) ? $email : $defaults['admin_email'];

		$output['notify_new_task']           = empty( $input['notify_new_task'] ) ? 0 : 1;
		$output['notify_new_client_message'] = empty( $input['notify_new_client_message'] ) ? 0 : 1;
		$output['notify_admin_reply']        = empty( $input['notify_admin_reply'] ) ? 0 : 1;

		delete_transient( 'flw_portal_page_url' );

		return $output;
	}

	/**
	 * Links section intro.
	 */
	public function render_links_section() {
		echo '<p>' . esc_html__( 'These links appear in the front-end client portal. Per-client invoice and script URLs are edited on each user profile.', 'flw-client-portal' ) . '</p>';
	}

	/**
	 * Notifications section intro.
	 */
	public function render_notifications_section() {
		echo '<p>' . esc_html__( 'All emails are sent with wp_mail(). Disable any notification without affecting the rest of the portal.', 'flw-client-portal' ) . '</p>';
	}

	/**
	 * Text / URL / email field.
	 *
	 * @param array<string, string> $args Field args.
	 */
	public function render_text_field( $args ) {
		$options = self::get_options();
		$key     = $args['key'];
		$type    = isset( $args['type'] ) ? $args['type'] : 'text';
		$value   = isset( $options[ $key ] ) ? $options[ $key ] : '';

		printf(
			'<input type="%1$s" class="regular-text" id="%2$s" name="%3$s[%2$s]" value="%4$s" />',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( self::OPTION_KEY ),
			esc_attr( (string) $value )
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Checkbox field.
	 *
	 * @param array<string, string> $args Field args.
	 */
	public function render_checkbox_field( $args ) {
		$options = self::get_options();
		$key     = $args['key'];
		$checked = ! empty( $options[ $key ] );

		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $key ),
			checked( $checked, true, false ),
			esc_html( $args['label'] )
		);
	}

	/**
	 * Settings page markup.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			add_settings_error(
				'flw_client_portal',
				'flw_client_portal_saved',
				__( 'Settings saved.', 'flw-client-portal' ),
				'success'
			);
		}

		settings_errors( 'flw_client_portal' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Configure billing links, wedding scripts, and email notifications for the Forever Love Weddings client portal.', 'flw-client-portal' ); ?></p>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'flw_client_portal' );
				do_settings_sections( 'flw-client-portal' );
				submit_button( __( 'Save settings', 'flw-client-portal' ) );
				?>
			</form>
			<hr />
			<h2><?php esc_html_e( 'How to use', 'flw-client-portal' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Create a page and add the shortcode [flw_client_portal].', 'flw-client-portal' ); ?></li>
				<li><?php esc_html_e( 'Create users with the FLW Client role. They will be redirected to the portal and blocked from wp-admin.', 'flw-client-portal' ); ?></li>
				<li><?php esc_html_e( 'Set each client’s Invoice URL (and optional Scripts URL override) on their user profile.', 'flw-client-portal' ); ?></li>
				<li><?php esc_html_e( 'Assign tasks under FLW Client Portal → Tasks, and reply to messages under Messages.', 'flw-client-portal' ); ?></li>
			</ol>
		</div>
		<?php
	}

	/**
	 * User profile fields for invoice and scripts override.
	 *
	 * @param WP_User $user User being edited.
	 */
	public function render_user_fields( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}

		$invoice = get_user_meta( $user->ID, '_flw_invoice_url', true );
		$scripts = get_user_meta( $user->ID, '_flw_scripts_url', true );
		?>
		<h2><?php esc_html_e( 'Forever Love Weddings Client Portal', 'flw-client-portal' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="flw_invoice_url"><?php esc_html_e( 'Invoice URL', 'flw-client-portal' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" name="flw_invoice_url" id="flw_invoice_url" value="<?php echo esc_attr( (string) $invoice ); ?>" />
					<p class="description"><?php esc_html_e( 'Per-client invoice link shown as “View Invoice” in the portal.', 'flw-client-portal' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="flw_scripts_url"><?php esc_html_e( 'Wedding Scripts URL override', 'flw-client-portal' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" name="flw_scripts_url" id="flw_scripts_url" value="<?php echo esc_attr( (string) $scripts ); ?>" />
					<p class="description"><?php esc_html_e( 'Leave blank to use the global Wedding Scripts URL from portal settings.', 'flw-client-portal' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save user meta fields.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_user_fields( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id ) ) {
			return;
		}

		$invoice = isset( $_POST['flw_invoice_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['flw_invoice_url'] ) ) ) : '';
		$scripts = isset( $_POST['flw_scripts_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['flw_scripts_url'] ) ) ) : '';

		update_user_meta( $user_id, '_flw_invoice_url', $invoice );
		update_user_meta( $user_id, '_flw_scripts_url', $scripts );
	}

	/**
	 * Clear cached portal permalink when pages change.
	 *
	 * @param int $post_id Post ID.
	 */
	public function clear_portal_url_cache( $post_id ) {
		unset( $post_id );
		delete_transient( 'flw_portal_page_url' );
	}
}
