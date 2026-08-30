<?php
/**
 * Messaging CPT, admin conversation UI, client thread, and emails.
 *
 * @package FLW_Client_Portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Messages feature.
 */
class FLW_Messages {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	const POST_TYPE = 'flw_message';

	/**
	 * Singleton.
	 *
	 * @var FLW_Messages|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return FLW_Messages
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
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
		add_action( 'init', array( $this, 'handle_submissions' ), 20 );

		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
	}

	/**
	 * Register message CPT.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Messages', 'flw-client-portal' ),
			'singular_name'      => __( 'Message', 'flw-client-portal' ),
			'add_new'            => __( 'Add Message', 'flw-client-portal' ),
			'add_new_item'       => __( 'Add New Message', 'flw-client-portal' ),
			'edit_item'          => __( 'Edit Message', 'flw-client-portal' ),
			'new_item'           => __( 'New Message', 'flw-client-portal' ),
			'search_items'       => __( 'Search Messages', 'flw-client-portal' ),
			'not_found'          => __( 'No messages found.', 'flw-client-portal' ),
			'not_found_in_trash' => __( 'No messages found in Trash.', 'flw-client-portal' ),
			'all_items'          => __( 'All Messages', 'flw-client-portal' ),
			'menu_name'          => __( 'All Messages', 'flw-client-portal' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'flw-client-portal',
				'show_in_rest'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor' ),
				'has_archive'         => false,
				'rewrite'             => false,
			)
		);
	}

	/**
	 * Conversation admin page.
	 */
	public function register_admin_page() {
		add_submenu_page(
			'flw-client-portal',
			__( 'Client Messages', 'flw-client-portal' ),
			__( 'Client Messages', 'flw-client-portal' ),
			'manage_options',
			'flw-client-messages',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Metaboxes for the raw CPT editor.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'flw_message_details',
			__( 'Message details', 'flw-client-portal' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Message metabox.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'flw_save_message_meta', 'flw_message_meta_nonce' );

		$sender    = (int) get_post_meta( $post->ID, '_flw_sender_id', true );
		$recipient = (int) get_post_meta( $post->ID, '_flw_recipient_id', true );
		$client_id = (int) get_post_meta( $post->ID, '_flw_client_id', true );
		$is_read   = (int) get_post_meta( $post->ID, '_flw_is_read', true );

		$users = get_users(
			array(
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'number'  => 200,
			)
		);
		?>
		<p>
			<label for="flw_sender_id"><strong><?php esc_html_e( 'Sender', 'flw-client-portal' ); ?></strong></label><br />
			<select name="flw_sender_id" id="flw_sender_id" class="widefat">
				<option value="0"><?php esc_html_e( '— Admin —', 'flw-client-portal' ); ?></option>
				<?php foreach ( $users as $user ) : ?>
					<option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( $sender, $user->ID ); ?>>
						<?php echo esc_html( $user->display_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="flw_recipient_id"><strong><?php esc_html_e( 'Recipient', 'flw-client-portal' ); ?></strong></label><br />
			<select name="flw_recipient_id" id="flw_recipient_id" class="widefat">
				<option value="0"><?php esc_html_e( '— Admin —', 'flw-client-portal' ); ?></option>
				<?php foreach ( $users as $user ) : ?>
					<option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( $recipient, $user->ID ); ?>>
						<?php echo esc_html( $user->display_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="flw_client_id"><strong><?php esc_html_e( 'Conversation client', 'flw-client-portal' ); ?></strong></label><br />
			<select name="flw_client_id" id="flw_client_id" class="widefat">
				<option value="0"><?php esc_html_e( '— None —', 'flw-client-portal' ); ?></option>
				<?php
				foreach ( $users as $user ) {
					if ( ! in_array( 'flw_client', (array) $user->roles, true ) ) {
						continue;
					}
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( (string) $user->ID ),
						selected( $client_id, $user->ID, false ),
						esc_html( $user->display_name )
					);
				}
				?>
			</select>
		</p>
		<p>
			<label>
				<input type="checkbox" name="flw_is_read" value="1" <?php checked( $is_read, 1 ); ?> />
				<?php esc_html_e( 'Marked as read', 'flw-client-portal' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * Save message meta from CPT editor.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta( $post_id, $post ) {
		unset( $post );

		if ( ! isset( $_POST['flw_message_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flw_message_meta_nonce'] ) ), 'flw_save_message_meta' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$sender    = isset( $_POST['flw_sender_id'] ) ? absint( $_POST['flw_sender_id'] ) : 0;
		$recipient = isset( $_POST['flw_recipient_id'] ) ? absint( $_POST['flw_recipient_id'] ) : 0;
		$client_id = isset( $_POST['flw_client_id'] ) ? absint( $_POST['flw_client_id'] ) : 0;
		$is_read   = empty( $_POST['flw_is_read'] ) ? 0 : 1;

		update_post_meta( $post_id, '_flw_sender_id', $sender );
		update_post_meta( $post_id, '_flw_recipient_id', $recipient );
		update_post_meta( $post_id, '_flw_client_id', $client_id );
		update_post_meta( $post_id, '_flw_is_read', $is_read );
	}

	/**
	 * Handle client send and admin reply forms.
	 */
	public function handle_submissions() {
		if ( isset( $_POST['flw_send_admin_reply'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->handle_admin_reply();
			return;
		}

		if ( isset( $_POST['flw_send_client_message'] ) || ( isset( $_POST['flw_message_nonce'] ) && isset( $_POST['flw_message_content'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->handle_client_send();
		}
	}

	/**
	 * Client → admin message.
	 */
	private function handle_client_send() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! isset( $_POST['flw_message_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flw_message_nonce'] ) ), 'flw_send_client_message' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		if ( ! in_array( 'flw_client', (array) wp_get_current_user()->roles, true ) ) {
			wp_die( esc_html__( 'You do not have permission to send messages.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		$user    = wp_get_current_user();
		$content = isset( $_POST['flw_message_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['flw_message_content'] ) ) : '';
		$content = trim( $content );

		if ( '' === $content ) {
			$redirect = wp_get_referer() ? wp_get_referer() : FLW_Client_Portal::get_portal_url();
			wp_safe_redirect( add_query_arg( 'flw_notice', 'message_empty', $redirect ) );
			exit;
		}

		$message_id = $this->create_message(
			array(
				'sender_id'    => $user->ID,
				'recipient_id' => 0,
				'client_id'    => $user->ID,
				'content'      => $content,
				'title'        => sprintf(
					/* translators: %s: client display name */
					__( 'Message from %s', 'flw-client-portal' ),
					$user->display_name
				),
			)
		);

		if ( $message_id ) {
			$this->notify_admin_new_message( $user, $content );
		}

		$redirect = wp_get_referer() ? wp_get_referer() : FLW_Client_Portal::get_portal_url();
		$redirect = remove_query_arg( 'flw_notice', $redirect );
		$redirect = add_query_arg( 'flw_notice', $message_id ? 'message_sent' : 'message_failed', $redirect );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Admin → client reply.
	 */
	private function handle_admin_reply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to reply.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		if ( ! isset( $_POST['flw_admin_reply_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flw_admin_reply_nonce'] ) ), 'flw_send_admin_reply' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		$client_id = isset( $_POST['flw_reply_client_id'] ) ? absint( $_POST['flw_reply_client_id'] ) : 0;
		$content   = isset( $_POST['flw_reply_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['flw_reply_content'] ) ) : '';
		$content   = trim( $content );

		if ( ! $client_id || ! FLW_Tasks::user_is_client( $client_id ) ) {
			wp_die( esc_html__( 'Invalid client.', 'flw-client-portal' ), '', array( 'response' => 400 ) );
		}

		if ( '' === $content ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => 'flw-client-messages',
						'client_id'   => $client_id,
						'flw_notice'  => 'message_empty',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$admin = wp_get_current_user();

		$message_id = $this->create_message(
			array(
				'sender_id'    => $admin->ID,
				'recipient_id' => $client_id,
				'client_id'    => $client_id,
				'content'      => $content,
				'title'        => sprintf(
					/* translators: %s: client display name */
					__( 'Reply to %s', 'flw-client-portal' ),
					get_userdata( $client_id ) ? get_userdata( $client_id )->display_name : ''
				),
			)
		);

		if ( $message_id ) {
			$this->notify_client_admin_reply( $client_id, $content );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'flw-client-messages',
					'client_id'  => $client_id,
					'flw_notice' => 'reply_sent',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Insert a message post.
	 *
	 * Clients only have the `read` capability, so WordPress would otherwise
	 * force new posts into `pending` and they would never appear in the thread.
	 *
	 * @param array<string, mixed> $args Message args.
	 * @return int
	 */
	public function create_message( $args ) {
		add_filter( 'wp_insert_post_data', array( $this, 'force_publish_status' ), 99, 2 );

		$post_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => sanitize_text_field( $args['title'] ),
				'post_content' => wp_kses_post( $args['content'] ),
				'post_author'  => absint( $args['sender_id'] ),
			),
			true
		);

		remove_filter( 'wp_insert_post_data', array( $this, 'force_publish_status' ), 99 );

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			global $wpdb;
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->posts,
				array( 'post_status' => 'publish' ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $post_id );
		}

		update_post_meta( $post_id, '_flw_sender_id', absint( $args['sender_id'] ) );
		update_post_meta( $post_id, '_flw_recipient_id', absint( $args['recipient_id'] ) );
		update_post_meta( $post_id, '_flw_client_id', absint( $args['client_id'] ) );
		update_post_meta( $post_id, '_flw_is_read', 0 );

		return (int) $post_id;
	}

	/**
	 * Keep front-end portal messages published.
	 *
	 * @param array<string, mixed> $data    Sanitized post data.
	 * @param array<string, mixed> $postarr Raw post data.
	 * @return array<string, mixed>
	 */
	public function force_publish_status( $data, $postarr ) {
		unset( $postarr );

		if ( isset( $data['post_type'] ) && self::POST_TYPE === $data['post_type'] ) {
			$data['post_status'] = 'publish';
		}

		return $data;
	}

	/**
	 * Thread for a client conversation.
	 *
	 * @param int $client_id Client user ID.
	 * @return WP_Post[]
	 */
	public function get_thread( $client_id ) {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'pending', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_flw_client_id',
						'value' => (string) absint( $client_id ),
					),
				),
			)
		);

		return $query->posts;
	}

	/**
	 * Unread count in a thread from the other party.
	 *
	 * @param int  $client_id     Client ID.
	 * @param bool $for_admin     True = unread client messages.
	 * @return int
	 */
	public function get_unread_count( $client_id, $for_admin = true ) {
		$thread = $this->get_thread( $client_id );
		$count  = 0;

		foreach ( $thread as $message ) {
			$is_read   = (int) get_post_meta( $message->ID, '_flw_is_read', true );
			$sender_id = (int) get_post_meta( $message->ID, '_flw_sender_id', true );

			if ( $is_read ) {
				continue;
			}

			if ( $for_admin && (int) $client_id === $sender_id ) {
				++$count;
			}

			if ( ! $for_admin && (int) $client_id !== $sender_id ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Mark messages read for the viewing party.
	 *
	 * @param int  $client_id Client ID.
	 * @param bool $as_admin  True when an admin is viewing.
	 */
	public function mark_thread_read( $client_id, $as_admin = false ) {
		$thread = $this->get_thread( $client_id );

		foreach ( $thread as $message ) {
			$sender_id = (int) get_post_meta( $message->ID, '_flw_sender_id', true );

			if ( $as_admin && (int) $client_id === $sender_id ) {
				update_post_meta( $message->ID, '_flw_is_read', 1 );
			}

			if ( ! $as_admin && (int) $client_id !== $sender_id ) {
				update_post_meta( $message->ID, '_flw_is_read', 1 );
			}
		}
	}

	/**
	 * Email admin about a new client message.
	 *
	 * @param WP_User $client  Client.
	 * @param string  $content Message body.
	 */
	public function notify_admin_new_message( $client, $content ) {
		$to = FLW_Client_Portal::get_admin_notify_email();

		$subject = sprintf(
			/* translators: %s: client name */
			__( 'New client message from %s – Forever Love Weddings', 'flw-client-portal' ),
			$client->display_name
		);

		$body = sprintf(
			/* translators: 1: client name, 2: email, 3: message, 4: admin URL */
			__( "You have a new message from %1\$s (%2\$s).\n\n%3\$s\n\nReply in WordPress:\n%4\$s\n", 'flw-client-portal' ),
			$client->display_name,
			$client->user_email,
			$content,
			admin_url( 'admin.php?page=flw-client-messages&client_id=' . $client->ID )
		);

		FLW_Client_Portal::send_mail( $to, $subject, $body, 'notify_new_client_message' );
	}

	/**
	 * Email client about an admin reply.
	 *
	 * @param int    $client_id Client ID.
	 * @param string $content   Reply body.
	 */
	public function notify_client_admin_reply( $client_id, $content ) {
		$client = get_userdata( $client_id );
		if ( ! $client || ! is_email( $client->user_email ) ) {
			return;
		}

		$subject = __( 'New message from Forever Love Weddings', 'flw-client-portal' );
		$body    = sprintf(
			/* translators: 1: client name, 2: message, 3: portal URL */
			__( "Hello %1\$s,\n\nYou have a new message from Forever Love Weddings:\n\n%2\$s\n\nRead and reply in your client portal:\n%3\$s\n\nWith love,\nForever Love Weddings", 'flw-client-portal' ),
			$client->display_name,
			$content,
			FLW_Client_Portal::get_portal_url()
		);

		FLW_Client_Portal::send_mail( $client->user_email, $subject, $body, 'notify_admin_reply' );
	}

	/**
	 * Admin conversations UI.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$client_id = isset( $_GET['client_id'] ) ? absint( $_GET['client_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice    = isset( $_GET['flw_notice'] ) ? sanitize_key( wp_unslash( $_GET['flw_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$clients = get_users(
			array(
				'role'    => 'flw_client',
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);

		if ( $client_id && FLW_Tasks::user_is_client( $client_id ) ) {
			$this->mark_thread_read( $client_id, true );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Client Messages', 'flw-client-portal' ); ?></h1>
			<?php if ( 'reply_sent' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Reply sent. The client has been notified if email notifications are enabled.', 'flw-client-portal' ); ?></p></div>
			<?php elseif ( 'message_empty' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Please enter a message before sending.', 'flw-client-portal' ); ?></p></div>
			<?php endif; ?>

			<div id="flw-admin-messages" style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;margin-top:16px;">
				<div style="min-width:240px;flex:0 0 260px;background:#fff;border:1px solid #c3c4c7;padding:12px;">
					<h2 style="margin-top:0;"><?php esc_html_e( 'Clients', 'flw-client-portal' ); ?></h2>
					<?php if ( empty( $clients ) ) : ?>
						<p><?php esc_html_e( 'No users with the FLW Client role yet.', 'flw-client-portal' ); ?></p>
					<?php else : ?>
						<ul>
							<?php foreach ( $clients as $client ) : ?>
								<?php
								$unread = $this->get_unread_count( $client->ID, true );
								$url    = add_query_arg(
									array(
										'page'      => 'flw-client-messages',
										'client_id' => $client->ID,
									),
									admin_url( 'admin.php' )
								);
								?>
								<li style="margin:0 0 8px;">
									<a href="<?php echo esc_url( $url ); ?>" <?php echo ( (int) $client->ID === $client_id ) ? 'style="font-weight:700;"' : ''; ?>>
										<?php echo esc_html( $client->display_name ); ?>
									</a>
									<?php if ( $unread ) : ?>
										<span class="dashicons dashicons-email" style="color:#d63638;"></span>
										<strong><?php echo esc_html( (string) $unread ); ?></strong>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
				<div style="flex:1 1 420px;background:#fff;border:1px solid #c3c4c7;padding:16px;">
					<?php if ( ! $client_id ) : ?>
						<p><?php esc_html_e( 'Select a client to view the conversation and reply.', 'flw-client-portal' ); ?></p>
					<?php else : ?>
						<?php
						$client = get_userdata( $client_id );
						$thread = $this->get_thread( $client_id );
						?>
						<h2><?php echo esc_html( $client ? $client->display_name : '' ); ?></h2>
						<?php if ( $client ) : ?>
							<p class="description"><?php echo esc_html( $client->user_email ); ?></p>
						<?php endif; ?>
						<div style="max-height:420px;overflow:auto;border:1px solid #dcdcde;padding:12px;margin:12px 0;background:#f6f7f7;">
							<?php if ( empty( $thread ) ) : ?>
								<p><?php esc_html_e( 'No messages yet.', 'flw-client-portal' ); ?></p>
							<?php else : ?>
								<?php foreach ( $thread as $message ) : ?>
									<?php
									$sender_id = (int) get_post_meta( $message->ID, '_flw_sender_id', true );
									$from_client = $sender_id === $client_id;
									$align = $from_client ? 'left' : 'right';
									$label = $from_client ? ( $client ? $client->display_name : __( 'Client', 'flw-client-portal' ) ) : __( 'Admin', 'flw-client-portal' );
									?>
									<div style="margin:0 0 14px;text-align:<?php echo esc_attr( $align ); ?>;">
										<div style="display:inline-block;max-width:85%;text-align:left;padding:10px 12px;border-radius:8px;background:<?php echo $from_client ? '#fff' : '#f0e6d8'; ?>;">
											<strong><?php echo esc_html( $label ); ?></strong>
											<div class="description"><?php echo esc_html( get_the_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $message ) ); ?></div>
											<div><?php echo nl2br( esc_html( wp_strip_all_tags( $message->post_content ) ) ); ?></div>
										</div>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
						<form method="post">
							<?php wp_nonce_field( 'flw_send_admin_reply', 'flw_admin_reply_nonce' ); ?>
							<input type="hidden" name="flw_reply_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
							<p>
								<label for="flw_reply_content"><strong><?php esc_html_e( 'Reply', 'flw-client-portal' ); ?></strong></label><br />
								<textarea name="flw_reply_content" id="flw_reply_content" rows="5" class="large-text" required></textarea>
							</p>
							<?php submit_button( __( 'Send reply', 'flw-client-portal' ), 'primary', 'flw_send_admin_reply', false ); ?>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * CPT list columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['flw_client'] = __( 'Client', 'flw-client-portal' );
				$new['flw_from']   = __( 'Sender', 'flw-client-portal' );
				$new['flw_read']   = __( 'Read', 'flw-client-portal' );
			}
		}
		return $new;
	}

	/**
	 * CPT column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'flw_client' === $column ) {
			$client_id = (int) get_post_meta( $post_id, '_flw_client_id', true );
			$user      = $client_id ? get_userdata( $client_id ) : null;
			echo $user ? esc_html( $user->display_name ) : '—';
		}

		if ( 'flw_from' === $column ) {
			$sender = (int) get_post_meta( $post_id, '_flw_sender_id', true );
			$user   = $sender ? get_userdata( $sender ) : null;
			echo $user ? esc_html( $user->display_name ) : esc_html__( 'Admin', 'flw-client-portal' );
		}

		if ( 'flw_read' === $column ) {
			$is_read = (int) get_post_meta( $post_id, '_flw_is_read', true );
			echo $is_read ? esc_html__( 'Yes', 'flw-client-portal' ) : esc_html__( 'No', 'flw-client-portal' );
		}
	}
}
