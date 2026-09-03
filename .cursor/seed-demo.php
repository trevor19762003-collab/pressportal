<?php
/**
 * Seed demo content for the Forever Love Weddings Client Portal.
 *
 * Run via: wp eval-file .cursor/seed-demo.php
 *
 * Idempotent: tasks are keyed by title and the message thread is only created
 * when the client has no existing thread.
 *
 * @package FLW_Client_Portal
 */

$client = get_user_by( 'login', getenv( 'CLIENT_USER' ) ? getenv( 'CLIENT_USER' ) : 'sophia' );
$admin  = get_user_by( 'login', getenv( 'WP_ADMIN_USER' ) ? getenv( 'WP_ADMIN_USER' ) : 'admin' );

if ( ! $client || ! $admin ) {
	echo "Client or admin user not found; skipping seed.\n";
	return;
}

$client_id = (int) $client->ID;
$admin_id  = (int) $admin->ID;

$task_exists = static function ( $title ) {
	$found = get_posts(
		array(
			'post_type'      => FLW_Tasks::POST_TYPE,
			'post_status'    => 'publish',
			'title'          => $title,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	return ! empty( $found );
};

$task_specs = array(
	array(
		'title'   => 'Confirm ceremony readings',
		'content' => 'Please review the two ceremony readings we selected and let us know if you would like any changes.',
		'status'  => 'pending',
		'due'     => gmdate( 'Y-m-d', strtotime( '+10 days' ) ),
	),
	array(
		'title'   => 'Submit final guest count',
		'content' => 'Send us the final confirmed guest count so we can finalize seating and catering.',
		'status'  => 'in-progress',
		'due'     => gmdate( 'Y-m-d', strtotime( '+3 days' ) ),
	),
);

foreach ( $task_specs as $spec ) {
	if ( $task_exists( $spec['title'] ) ) {
		continue;
	}
	$task_id = wp_insert_post(
		array(
			'post_type'    => FLW_Tasks::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $spec['title'],
			'post_content' => $spec['content'],
		)
	);
	if ( $task_id && ! is_wp_error( $task_id ) ) {
		update_post_meta( $task_id, '_flw_assigned_user', $client_id );
		update_post_meta( $task_id, '_flw_status', $spec['status'] );
		update_post_meta( $task_id, '_flw_due_date', $spec['due'] );
		echo "Task created: {$spec['title']}\n";
	}
}

$messages = FLW_Messages::instance();
if ( empty( $messages->get_thread( $client_id ) ) ) {
	$messages->create_message(
		array(
			'title'        => 'Question about the rehearsal',
			'content'      => 'Hi! What time should we arrive for the rehearsal on Friday?',
			'sender_id'    => $client_id,
			'recipient_id' => $admin_id,
			'client_id'    => $client_id,
		)
	);
	$messages->create_message(
		array(
			'title'        => 'Re: Question about the rehearsal',
			'content'      => "So excited for you both! Please arrive by 5:00 PM Friday. We'll walk through everything together.",
			'sender_id'    => $admin_id,
			'recipient_id' => $client_id,
			'client_id'    => $client_id,
		)
	);
	echo "Message thread created.\n";
}

echo "Seed complete.\n";
