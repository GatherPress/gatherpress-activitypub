<?php
/**
 * Join handler file.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @package GatherPress_ActivityPub
 */

namespace GatherPress_ActivityPub;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Activitypub\Activity\Activity;
use Activitypub\Collection\Actors;
use GatherPress\Core\Rsvp\Rsvp;
use Activitypub\Activity\Actor;
use Activitypub\Collection\Remote_Actors;
use GatherPress\Core\Rsvp\Response\Intent as Rsvp_Intent;
use GatherPress\Core\Rsvp\Response\Identity_Type as Rsvp_Identity_Type;
use GatherPress\Core\Rsvp\Response\Identity as Rsvp_Identity;
use GatherPress\Core\Rsvp\Response\Data as Rsvp_Data;
use GatherPress\Core\Rsvp\Response\Status as Rsvp_Status;
use GatherPress\Core\Rsvp\Response\State as Rsvp_State;
use GatherPress\Core\Settings;
use WP_Error;
use WP_REST_Request;

use function Activitypub\add_to_outbox;
use function Activitypub\get_activity_visibility;
use function Activitypub\object_to_uri;

/**
 * Handle Join requests.
 */
class Join_Handler {
	/**
	 * Initialize the class, registering the handler for incoming `Join` activities to the ActivityPub plugin.
	 */
	public static function init(): void {
		\add_action( 'activitypub_handled_inbox_join', array( self::class, 'handle_join' ), 15, 2 );
		\add_action( 'gatherpress_activitypub_handled_rsvp', array( self::class, 'queue_join_response' ), 10, 4 );
		\add_filter( 'activitypub_validate_object', array( self::class, 'validate_object' ), 10, 3 );
	}

	/**
	 * Handle incoming "Create" activities.
	 *
	 * @param array $activity The activity-object.
	 * @param int[] $user_ids The id of the local blog-user.
	 */
	public static function handle_join( array $activity, array $user_ids ): void {
		// If the owner of the event is not in the audience of the attend activity this abort.
		if ( empty( $user_ids ) ) {
			return;
		}

		$post_id = \url_to_postid( object_to_uri( $activity['object'] ) );

		$remote_actor_post = Remote_Actors::fetch_by_uri( $activity['actor'] );
		if ( \is_wp_error( $remote_actor_post ) ) {
			return;
		}

		$remote_actor = Remote_Actors::get_actor( $remote_actor_post );
		if ( \is_wp_error( $remote_actor ) ) {
			return;
		}

		$rsvp = new Rsvp( $post_id );

		$identity               = new Rsvp_Identity( Rsvp_Identity_Type::URL, $remote_actor->get_id() );
		$identity->display_name = $remote_actor->get_name();

		$enable_anonymous_rsvp = \get_post_meta( $post_id, 'gatherpress_enable_anonymous_rsvp', true );
		$is_activity_anonymous = self::is_activity_anonymous( $activity );

		if ( ! $enable_anonymous_rsvp && $is_activity_anonymous ) {
			return;
		}

		$rsvp_state = $rsvp->process(
			new Rsvp_Intent(
				new Rsvp_Data(
					$identity,
					Rsvp_Status::ATTENDING,
					self::extract_number_of_guests( $activity ),
					$is_activity_anonymous
				),
				new ActivityPub_Rsvp_Provider()
			)
		);

		if ( $rsvp_state?->comment->comment_ID ) {
			\update_comment_meta( (int) $rsvp_state->comment->comment_ID, '_activitypub_remote_actor_id', $remote_actor_post->ID );
		}

		/**
		 * Fires after an ActivityPub RSVP activity has been handled.
		 *
		 * @param array      $activity      The ActivityPub activity data.
		 * @param array      $user_ids      The local user IDs.
		 * @param Rsvp_State $rsvp_state    The RSVP State.
		 * @param Actor      $remote_actor  The remote Actor that send the rsvp.
		 */
		\do_action( 'gatherpress_activitypub_handled_rsvp', $activity, $user_ids, $rsvp_state, $remote_actor );
	}

	/**
	 * Build the response to the handled `Join` activity.
	 *
	 * @param array          $activity_object The ActivityPub activity data.
	 * @param int[]|int      $user_ids        The local user IDs.
	 * @param Rsvp_State     $rsvp_state      The RSVP State.
	 * @param Actor|WP_Error $remote_actor    The remote Actor that send the rsvp.
	 *
	 * @return void
	 */
	public static function queue_join_response( array $activity_object, array|int $user_ids, Rsvp_State $rsvp_state, Actor|WP_Error $remote_actor ): void {
		if ( \is_wp_error( $remote_actor ) ) {
			// Impossible to send anything because we can not get the Remote-Inbox.
			return;
		}

		if ( ! $rsvp_state->provider instanceof ActivityPub_Rsvp_Provider ) {
			return;
		}

		$type = match ( true ) {
			$rsvp_state->is_attending()    => 'Accept',
			$rsvp_state->is_waiting_list() => 'TentativeReject',
			default                        => 'Reject'
		};

		// Extract the user ID from the array.
		$user_id = \is_array( $user_ids ) ? \reset( $user_ids ) : $user_ids;

		$actor = $activity_object['actor'];

		// Only send minimal data.
		$activity_object = \array_intersect_key(
			$activity_object,
			array(
				'id'     => 1,
				'type'   => 1,
				'actor'  => 1,
				'object' => 1,
			)
		);

		$activity = new Activity();
		$activity->set_type( $type );
		$activity->set_actor( Actors::get_by_id( $user_id )->get_id() );
		$activity->set_object( $activity_object );
		$activity->set_to( array( $actor ) );

		add_to_outbox( $activity, null, $user_id, ACTIVITYPUB_CONTENT_VISIBILITY_PRIVATE );
	}

	/**
	 * Validate the object.
	 *
	 * @param bool            $valid   The validation state.
	 * @param mixed           $param   The object parameter.
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return bool|WP_Error The validation state: true if valid, false if not.
	 */
	public static function validate_object( bool $valid, mixed $param, WP_REST_Request $request ): bool|WP_Error {
		$activity = $request->get_json_params();

		if ( empty( $activity['type'] ) ) {
			return false;
		}

		if ( 'Join' !== $activity['type'] ) {
			return $valid;
		}

		if ( ! isset( $activity['actor'], $activity['object'] ) ) {
			return false;
		}

		if ( ! Settings::get_instance()->get( 'activitypub_rsvp_enabled' ) ) {
			return new WP_Error( 'activitypub_join_disabled', 'Joining is not supported.', array( 'status' => 403 ) );
		}

		$post_id = \url_to_postid( object_to_uri( $activity['object'] ) );

		if ( 0 === $post_id || ! \post_type_supports( \get_post_type( $post_id ), 'gatherpress-rsvp' ) ) {
			return new WP_Error( 'activitypub_join_disabled', 'Joining is not supported for this event.', array( 'status' => 403 ) );
		}

		return $valid;
	}

	/**
	 * Check whether the join activity is anonymous.
	 *
	 * @param array $activity Associative array of the Activity.
	 *
	 * @return bool
	 */
	private static function is_activity_anonymous( array $activity ): bool {
		return ACTIVITYPUB_CONTENT_VISIBILITY_PRIVATE === get_activity_visibility( $activity ) ? true : false;
	}

	/**
	 * ToDo extract number of guests from a Join Activity.
	 *
	 * @param array $activity Associative array of the Activity.
	 * @return int
	 */
	private static function extract_number_of_guests( array $activity ): int {
		unset( $activity );
		return 0;
	}
}
