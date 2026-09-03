<?php
/**
 * Front-end portal shortcode renderer.
 *
 * @package FLW_Client_Portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client-facing portal UI.
 */
class FLW_Portal {

	/**
	 * Singleton.
	 *
	 * @var FLW_Portal|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return FLW_Portal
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
	private function __construct() {}

	/**
	 * Render the full portal.
	 *
	 * @return string
	 */
	public function render() {
		if ( ! is_user_logged_in() ) {
			return $this->render_login_prompt();
		}

		if ( ! FLW_Client_Portal::can_access_portal() ) {
			return $this->wrap(
				'<div class="flw-portal-alert flw-portal-alert--error">' .
				esc_html__( 'This portal is available to Forever Love Weddings clients only.', 'flw-client-portal' ) .
				'</div>'
			);
		}

		$user = wp_get_current_user();

		ob_start();
		?>
		<div class="flw-portal" id="flw-client-portal">
			<header class="flw-portal__header">
				<p class="flw-portal__eyebrow"><?php esc_html_e( 'Forever Love Weddings', 'flw-client-portal' ); ?></p>
				<h2 class="flw-portal__title"><?php esc_html_e( 'Client Portal', 'flw-client-portal' ); ?></h2>
				<p class="flw-portal__welcome">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: display name */
							__( 'Welcome, %s. Everything for your celebration lives here.', 'flw-client-portal' ),
							$user->display_name
						)
					);
					?>
				</p>
				<p class="flw-portal__logout">
					<a class="flw-btn flw-btn--outline" href="<?php echo esc_url( wp_logout_url( get_permalink() ? get_permalink() : FLW_Client_Portal::get_portal_url() ) ); ?>">
						<?php esc_html_e( 'Logout', 'flw-client-portal' ); ?>
					</a>
				</p>
			</header>

			<?php if ( current_user_can( 'manage_options' ) && ! in_array( 'flw_client', (array) $user->roles, true ) ) : ?>
				<div class="flw-portal-alert">
					<?php esc_html_e( 'You are viewing the portal as an administrator. Clients with the FLW Client role see only their own billing links, tasks, and messages.', 'flw-client-portal' ); ?>
				</div>
			<?php endif; ?>

			<?php echo $this->render_notices(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<nav class="flw-portal__nav" aria-label="<?php esc_attr_e( 'Portal sections', 'flw-client-portal' ); ?>">
				<a href="#flw-billing"><?php esc_html_e( 'Billing', 'flw-client-portal' ); ?></a>
				<a href="#flw-scripts"><?php esc_html_e( 'Wedding Scripts', 'flw-client-portal' ); ?></a>
				<a href="#flw-tasks"><?php esc_html_e( 'Tasks', 'flw-client-portal' ); ?></a>
				<a href="#flw-messages"><?php esc_html_e( 'Messages', 'flw-client-portal' ); ?></a>
			</nav>

			<?php
			echo $this->render_billing_section( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_scripts_section( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_tasks_section( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_messages_section( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
		<?php
		$html = (string) ob_get_clean();

		if ( FLW_Client_Portal::is_client_only( $user ) ) {
			FLW_Messages::instance()->mark_thread_read( $user->ID, false );
		}

		return $html;
	}

	/**
	 * Login prompt for guests.
	 *
	 * @return string
	 */
	private function render_login_prompt() {
		$login_url = 'https://riminister.com/clientlogin';

		$html  = '<div class="flw-portal-alert">' . esc_html__( 'Please log in to open your Forever Love Weddings client portal.', 'flw-client-portal' ) . '</div>';
		$html .= '<p class="flw-portal-login"><a class="flw-btn flw-btn--gold" href="' . esc_url( $login_url ) . '">' . esc_html__( 'Log in', 'flw-client-portal' ) . '</a></p>';

		return $this->wrap( $html );
	}

	/**
	 * Outer wrap for non-full states.
	 *
	 * @param string $inner Inner HTML (escaped by caller).
	 * @return string
	 */
	private function wrap( $inner ) {
		return '<div class="flw-portal" id="flw-client-portal">' . $inner . '</div>';
	}

	/**
	 * Query-arg notices after form posts.
	 *
	 * @return string
	 */
	private function render_notices() {
		if ( ! isset( $_GET['flw_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$key = sanitize_key( wp_unslash( $_GET['flw_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$messages = array(
			'task_completed' => __( 'Task marked complete. Thank you.', 'flw-client-portal' ),
			'message_empty'  => __( 'Please write a message before sending.', 'flw-client-portal' ),
			'message_failed' => __( 'Your message could not be sent. Please try again.', 'flw-client-portal' ),
		);

		if ( ! isset( $messages[ $key ] ) ) {
			return '';
		}

		$class = ( 'message_empty' === $key || 'message_failed' === $key ) ? 'flw-portal-alert flw-portal-alert--error' : 'flw-portal-alert flw-portal-alert--success';

		return '<div class="' . esc_attr( $class ) . '" role="status">' . esc_html( $messages[ $key ] ) . '</div>';
	}

	/**
	 * Billing: Pay Now + View Invoice.
	 *
	 * @param WP_User $user Current user.
	 * @return string
	 */
	private function render_billing_section( $user ) {
		$options     = FLW_Settings::get_options();
		$payment_url = isset( $options['payment_url'] ) ? esc_url_raw( $options['payment_url'] ) : '';
		$invoice_url = esc_url_raw( (string) get_user_meta( $user->ID, '_flw_invoice_url', true ) );

		ob_start();
		?>
		<section class="flw-card" id="flw-billing">
			<div class="flw-card__label"><?php esc_html_e( '01', 'flw-client-portal' ); ?></div>
			<h3 class="flw-card__title"><?php esc_html_e( 'Billing', 'flw-client-portal' ); ?></h3>
			<p class="flw-card__lead"><?php esc_html_e( 'Pay your balance and review the invoice prepared for your wedding.', 'flw-client-portal' ); ?></p>
			<div class="flw-actions">
				<?php if ( $payment_url ) : ?>
					<a class="flw-btn flw-btn--gold" href="<?php echo esc_url( $payment_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pay Now', 'flw-client-portal' ); ?></a>
				<?php endif; ?>
				<?php if ( $invoice_url ) : ?>
					<a class="flw-btn flw-btn--outline" href="<?php echo esc_url( $invoice_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Invoice', 'flw-client-portal' ); ?></a>
				<?php else : ?>
					<p class="flw-muted"><?php esc_html_e( 'Your invoice link will appear here once it has been added for your account.', 'flw-client-portal' ); ?></p>
				<?php endif; ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Wedding scripts link (per-client override or global).
	 *
	 * @param WP_User $user Current user.
	 * @return string
	 */
	private function render_scripts_section( $user ) {
		$options     = FLW_Settings::get_options();
		$override    = esc_url_raw( (string) get_user_meta( $user->ID, '_flw_scripts_url', true ) );
		$global      = isset( $options['scripts_url'] ) ? esc_url_raw( $options['scripts_url'] ) : '';
		$scripts_url = $override ? $override : $global;

		ob_start();
		?>
		<section class="flw-card" id="flw-scripts">
			<div class="flw-card__label"><?php esc_html_e( '02', 'flw-client-portal' ); ?></div>
			<h3 class="flw-card__title"><?php esc_html_e( 'Wedding Scripts', 'flw-client-portal' ); ?></h3>
			<p class="flw-card__lead"><?php esc_html_e( 'Open the ceremony and reception scripts prepared for your day.', 'flw-client-portal' ); ?></p>
			<?php if ( $scripts_url ) : ?>
				<div class="flw-actions">
					<a class="flw-btn flw-btn--gold" href="<?php echo esc_url( $scripts_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Wedding Scripts', 'flw-client-portal' ); ?></a>
				</div>
			<?php else : ?>
				<p class="flw-muted"><?php esc_html_e( 'Your wedding scripts link will appear here when it is ready.', 'flw-client-portal' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Assigned tasks with completion form.
	 *
	 * @param WP_User $user Current user.
	 * @return string
	 */
	private function render_tasks_section( $user ) {
		$tasks = FLW_Tasks::instance()->get_user_tasks( $user->ID );

		ob_start();
		?>
		<section class="flw-card" id="flw-tasks">
			<div class="flw-card__label"><?php esc_html_e( '03', 'flw-client-portal' ); ?></div>
			<h3 class="flw-card__title"><?php esc_html_e( 'Task Assignments', 'flw-client-portal' ); ?></h3>
			<p class="flw-card__lead"><?php esc_html_e( 'Items assigned to you. Mark them complete when they are done.', 'flw-client-portal' ); ?></p>

			<?php if ( empty( $tasks ) ) : ?>
				<p class="flw-muted"><?php esc_html_e( 'You have no assigned tasks right now.', 'flw-client-portal' ); ?></p>
			<?php else : ?>
				<ul class="flw-task-list">
					<?php foreach ( $tasks as $task ) : ?>
						<?php
						$status  = (string) get_post_meta( $task->ID, '_flw_status', true );
						$status  = $status ? $status : 'pending';
						$due     = (string) get_post_meta( $task->ID, '_flw_due_date', true );
						$comment = (string) get_post_meta( $task->ID, '_flw_client_comment', true );
						$done    = ( 'completed' === $status );
						?>
						<li class="flw-task <?php echo $done ? 'is-complete' : ''; ?>">
							<div class="flw-task__meta">
								<span class="flw-pill flw-pill--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( FLW_Tasks::status_label( $status ) ); ?></span>
								<?php if ( $due ) : ?>
									<span class="flw-task__due">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: due date */
												__( 'Due %s', 'flw-client-portal' ),
												$due
											)
										);
										?>
									</span>
								<?php endif; ?>
							</div>
							<h4 class="flw-task__title"><?php echo esc_html( get_the_title( $task ) ); ?></h4>
							<div class="flw-task__body"><?php echo wp_kses_post( wpautop( $task->post_content ) ); ?></div>
							<?php if ( $comment ) : ?>
								<p class="flw-task__comment"><strong><?php esc_html_e( 'Your comment:', 'flw-client-portal' ); ?></strong> <?php echo esc_html( $comment ); ?></p>
							<?php endif; ?>
							<?php if ( ! $done ) : ?>
								<form method="post" class="flw-task__form">
									<?php wp_nonce_field( 'flw_complete_task', 'flw_task_nonce' ); ?>
									<input type="hidden" name="flw_complete_task" value="1" />
									<input type="hidden" name="flw_task_id" value="<?php echo esc_attr( (string) $task->ID ); ?>" />
									<label class="flw-label" for="flw_task_comment_<?php echo esc_attr( (string) $task->ID ); ?>"><?php esc_html_e( 'Optional comment', 'flw-client-portal' ); ?></label>
									<textarea class="flw-input" id="flw_task_comment_<?php echo esc_attr( (string) $task->ID ); ?>" name="flw_task_comment" rows="2"></textarea>
									<button type="submit" class="flw-btn flw-btn--outline"><?php esc_html_e( 'Mark completed', 'flw-client-portal' ); ?></button>
								</form>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Messaging thread with admin.
	 *
	 * @param WP_User $user Current user.
	 * @return string
	 */
	private function render_messages_section( $user ) {
		$thread = FLW_Messages::instance()->get_thread( $user->ID );

		ob_start();
		?>
		<section class="flw-card" id="flw-messages">
			<div class="flw-card__label"><?php esc_html_e( '04', 'flw-client-portal' ); ?></div>
			<h3 class="flw-card__title"><?php esc_html_e( 'Messaging with Your Officiant', 'flw-client-portal' ); ?></h3>
			<p class="flw-card__lead"><?php esc_html_e( 'Write to the Forever Love Weddings team. Replies appear in this thread.', 'flw-client-portal' ); ?></p>
			<p class="flw-card__lead"><?php esc_html_e( 'You will receive an email when your message has been responded to.', 'flw-client-portal' ); ?></p>

			<div class="flw-thread" role="log">
				<?php if ( empty( $thread ) ) : ?>
					<p class="flw-muted"><?php esc_html_e( 'No messages yet. Send a note below whenever you need us.', 'flw-client-portal' ); ?></p>
				<?php else : ?>
					<?php foreach ( $thread as $message ) : ?>
						<?php
						$sender_id   = (int) get_post_meta( $message->ID, '_flw_sender_id', true );
						$from_client = ( $sender_id === (int) $user->ID );
						$is_read     = (int) get_post_meta( $message->ID, '_flw_is_read', true );
						$label       = $from_client ? __( 'You', 'flw-client-portal' ) : __( 'Forever Love Weddings', 'flw-client-portal' );
						?>
						<article class="flw-bubble <?php echo $from_client ? 'flw-bubble--mine' : 'flw-bubble--admin'; ?>">
							<header class="flw-bubble__meta">
								<span class="flw-bubble__from"><?php echo esc_html( $label ); ?></span>
								<time datetime="<?php echo esc_attr( get_the_date( 'c', $message ) ); ?>">
									<?php echo esc_html( get_the_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $message ) ); ?>
								</time>
								<?php if ( ! $from_client && ! $is_read ) : ?>
									<span class="flw-pill flw-pill--pending"><?php esc_html_e( 'New', 'flw-client-portal' ); ?></span>
								<?php endif; ?>
							</header>
							<div class="flw-bubble__body"><?php echo nl2br( esc_html( wp_strip_all_tags( $message->post_content ) ) ); ?></div>
						</article>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>

			<?php if ( in_array( 'flw_client', (array) $user->roles, true ) ) : ?>
				<form method="post" class="flw-message-form">
					<?php wp_nonce_field( 'flw_send_client_message', 'flw_message_nonce' ); ?>
					<input type="hidden" name="flw_send_client_message" value="1" />
					<label class="flw-label" for="flw_message_content"><?php esc_html_e( 'Your message', 'flw-client-portal' ); ?></label>
					<textarea class="flw-input" id="flw_message_content" name="flw_message_content" rows="5" required></textarea>
					<button type="submit" class="flw-btn flw-btn--gold"><?php esc_html_e( 'Send message', 'flw-client-portal' ); ?></button>
				</form>
				<?php
				$notice = isset( $_GET['flw_notice'] ) ? sanitize_key( wp_unslash( $_GET['flw_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( 'message_sent' === $notice ) :
					?>
					<p class="flw-portal-alert flw-portal-alert--success flw-message-sent" role="status"><?php esc_html_e( 'Message Sent', 'flw-client-portal' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
