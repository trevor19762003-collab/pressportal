<?php
/**
 * Task assignments CPT, admin UI, emails, and client completion.
 *
 * @package FLW_Client_Portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tasks feature.
 */
class FLW_Tasks {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	const POST_TYPE = 'flw_task';

	/**
	 * Singleton.
	 *
	 * @var FLW_Tasks|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return FLW_Tasks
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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
		add_action( 'init', array( $this, 'handle_client_completion' ), 20 );

		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * Register task CPT.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Tasks', 'flw-client-portal' ),
			'singular_name'      => __( 'Task', 'flw-client-portal' ),
			'add_new'            => __( 'Add Task', 'flw-client-portal' ),
			'add_new_item'       => __( 'Add New Task', 'flw-client-portal' ),
			'edit_item'          => __( 'Edit Task', 'flw-client-portal' ),
			'new_item'           => __( 'New Task', 'flw-client-portal' ),
			'view_item'          => __( 'View Task', 'flw-client-portal' ),
			'search_items'       => __( 'Search Tasks', 'flw-client-portal' ),
			'not_found'          => __( 'No tasks found.', 'flw-client-portal' ),
			'not_found_in_trash' => __( 'No tasks found in Trash.', 'flw-client-portal' ),
			'all_items'          => __( 'Tasks', 'flw-client-portal' ),
			'menu_name'          => __( 'Tasks', 'flw-client-portal' ),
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
	 * Title placeholder.
	 *
	 * @param string  $title Default placeholder.
	 * @param WP_Post $post  Post object.
	 * @return string
	 */
	public function title_placeholder( $title, $post ) {
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			return __( 'Task title', 'flw-client-portal' );
		}

		return $title;
	}

	/**
	 * Metaboxes.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'flw_task_details',
			__( 'Task details', 'flw-client-portal' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Metabox markup.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'flw_save_task_meta', 'flw_task_meta_nonce' );

		$assigned = (int) get_post_meta( $post->ID, '_flw_assigned_user', true );
		$status   = (string) get_post_meta( $post->ID, '_flw_status', true );
		$due      = (string) get_post_meta( $post->ID, '_flw_due_date', true );
		$comment  = (string) get_post_meta( $post->ID, '_flw_client_comment', true );

		if ( ! in_array( $status, array( 'pending', 'in-progress', 'completed' ), true ) ) {
			$status = 'pending';
		}

		$clients = get_users(
			array(
				'role'    => 'flw_client',
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);
		?>
		<p>
			<label for="flw_assigned_user"><strong><?php esc_html_e( 'Assigned client', 'flw-client-portal' ); ?></strong></label><br />
			<select name="flw_assigned_user" id="flw_assigned_user" class="widefat">
				<option value="0"><?php esc_html_e( '— Select client —', 'flw-client-portal' ); ?></option>
				<?php foreach ( $clients as $client ) : ?>
					<option value="<?php echo esc_attr( (string) $client->ID ); ?>" <?php selected( $assigned, $client->ID ); ?>>
						<?php echo esc_html( $client->display_name . ' (' . $client->user_email . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="flw_status"><strong><?php esc_html_e( 'Status', 'flw-client-portal' ); ?></strong></label><br />
			<select name="flw_status" id="flw_status" class="widefat">
				<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pending', 'flw-client-portal' ); ?></option>
				<option value="in-progress" <?php selected( $status, 'in-progress' ); ?>><?php esc_html_e( 'In progress', 'flw-client-portal' ); ?></option>
				<option value="completed" <?php selected( $status, 'completed' ); ?>><?php esc_html_e( 'Completed', 'flw-client-portal' ); ?></option>
			</select>
		</p>
		<p>
			<label for="flw_due_date"><strong><?php esc_html_e( 'Due date (optional)', 'flw-client-portal' ); ?></strong></label><br />
			<input type="date" name="flw_due_date" id="flw_due_date" class="widefat" value="<?php echo esc_attr( $due ); ?>" />
		</p>
		<?php if ( '' !== $comment ) : ?>
			<p>
				<strong><?php esc_html_e( 'Client comment', 'flw-client-portal' ); ?></strong><br />
				<?php echo esc_html( $comment ); ?>
			</p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Use the main editor for the task description. Assigning a client emails them when notifications are enabled.', 'flw-client-portal' ); ?></p>
		<?php
	}

	/**
	 * Save task meta and notify on assignment.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['flw_task_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flw_task_meta_nonce'] ) ), 'flw_save_task_meta' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$previous_user = (int) get_post_meta( $post_id, '_flw_assigned_user', true );

		$assigned = isset( $_POST['flw_assigned_user'] ) ? absint( $_POST['flw_assigned_user'] ) : 0;
		$status   = isset( $_POST['flw_status'] ) ? sanitize_key( wp_unslash( $_POST['flw_status'] ) ) : 'pending';
		$due      = isset( $_POST['flw_due_date'] ) ? sanitize_text_field( wp_unslash( $_POST['flw_due_date'] ) ) : '';

		if ( ! in_array( $status, array( 'pending', 'in-progress', 'completed' ), true ) ) {
			$status = 'pending';
		}

		if ( $assigned && ! self::user_is_client( $assigned ) ) {
			$assigned = 0;
		}

		if ( $due && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ) {
			$due = '';
		}

		$became_publish = isset( $_POST['original_post_status'] ) && 'publish' !== sanitize_key( wp_unslash( $_POST['original_post_status'] ) );

		update_post_meta( $post_id, '_flw_assigned_user', $assigned );
		update_post_meta( $post_id, '_flw_status', $status );
		update_post_meta( $post_id, '_flw_due_date', $due );

		$should_notify = $assigned && 'publish' === $post->post_status && ( $assigned !== $previous_user || $became_publish );

		if ( $should_notify ) {
			$this->notify_client_assignment( $post_id, $assigned );
		}
	}

	/**
	 * Whether a user has the client role.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_is_client( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		return in_array( 'flw_client', (array) $user->roles, true );
	}

	/**
	 * Email the client about a new assignment.
	 *
	 * @param int $task_id Task ID.
	 * @param int $user_id Client ID.
	 */
	public function notify_client_assignment( $task_id, $user_id ) {
		static $notified = array();
		$lock            = $task_id . ':' . $user_id;
		if ( isset( $notified[ $lock ] ) ) {
			return;
		}
		$notified[ $lock ] = true;

		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$task = get_post( $task_id );
		if ( ! $task instanceof WP_Post ) {
			return;
		}

		$description = wp_strip_all_tags( (string) $task->post_content );
		$portal      = FLW_Client_Portal::get_portal_url();

		$subject = __( 'New Task Assigned – Forever Love Weddings', 'flw-client-portal' );
		$body    = sprintf(
			/* translators: 1: client name, 2: task title, 3: description, 4: portal URL */
			__( "Hello %1\$s,\n\nA new task has been assigned to you.\n\nTask: %2\$s\n\nDescription:\n%3\$s\n\nView and complete your tasks in the client portal:\n%4\$s\n\nWith love,\nForever Love Weddings", 'flw-client-portal' ),
			$user->display_name,
			$task->post_title,
			$description ? $description : __( '(No description provided.)', 'flw-client-portal' ),
			$portal
		);

		FLW_Client_Portal::send_mail( $user->user_email, $subject, $body, 'notify_new_task' );
	}

	/**
	 * Handle client marking a task complete.
	 */
	public function handle_client_completion() {
		if ( ! isset( $_POST['flw_complete_task'] ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! isset( $_POST['flw_task_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flw_task_nonce'] ) ), 'flw_complete_task' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		$user_id = get_current_user_id();
		if ( ! FLW_Client_Portal::can_access_portal() ) {
			wp_die( esc_html__( 'You do not have permission to update this task.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		$task_id = isset( $_POST['flw_task_id'] ) ? absint( $_POST['flw_task_id'] ) : 0;
		$comment = isset( $_POST['flw_task_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['flw_task_comment'] ) ) : '';

		if ( ! $this->user_owns_task( $task_id, $user_id ) ) {
			wp_die( esc_html__( 'You can only complete tasks assigned to you.', 'flw-client-portal' ), '', array( 'response' => 403 ) );
		}

		update_post_meta( $task_id, '_flw_status', 'completed' );
		if ( '' !== $comment ) {
			update_post_meta( $task_id, '_flw_client_comment', $comment );
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = FLW_Client_Portal::get_portal_url();
		}

		wp_safe_redirect( add_query_arg( 'flw_notice', 'task_completed', $redirect ) );
		exit;
	}

	/**
	 * Confirm the task belongs to the user.
	 *
	 * @param int $task_id Task ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function user_owns_task( $task_id, $user_id ) {
		$task = get_post( $task_id );
		if ( ! $task instanceof WP_Post || self::POST_TYPE !== $task->post_type ) {
			return false;
		}

		if ( 'publish' !== $task->post_status ) {
			return false;
		}

		$assigned = (int) get_post_meta( $task_id, '_flw_assigned_user', true );

		return $assigned === (int) $user_id;
	}

	/**
	 * Tasks assigned to a user.
	 *
	 * @param int $user_id User ID.
	 * @return WP_Post[]
	 */
	public function get_user_tasks( $user_id ) {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_flw_assigned_user',
						'value' => (string) absint( $user_id ),
					),
				),
			)
		);

		return $query->posts;
	}

	/**
	 * Human-readable status label.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending'     => __( 'Pending', 'flw-client-portal' ),
			'in-progress' => __( 'In progress', 'flw-client-portal' ),
			'completed'   => __( 'Completed', 'flw-client-portal' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Admin list columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['flw_client'] = __( 'Assigned client', 'flw-client-portal' );
				$new['flw_status'] = __( 'Status', 'flw-client-portal' );
				$new['flw_due']    = __( 'Due date', 'flw-client-portal' );
			}
		}

		return $new;
	}

	/**
	 * Admin column values.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'flw_client' === $column ) {
			$user_id = (int) get_post_meta( $post_id, '_flw_assigned_user', true );
			$user    = $user_id ? get_userdata( $user_id ) : null;
			echo $user ? esc_html( $user->display_name ) : '—';
		}

		if ( 'flw_status' === $column ) {
			$status = (string) get_post_meta( $post_id, '_flw_status', true );
			echo esc_html( self::status_label( $status ? $status : 'pending' ) );
		}

		if ( 'flw_due' === $column ) {
			$due = (string) get_post_meta( $post_id, '_flw_due_date', true );
			echo $due ? esc_html( $due ) : '—';
		}
	}
}
