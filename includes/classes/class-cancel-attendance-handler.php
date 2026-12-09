<?php
/**
 * Handler for activities that cancel an events attendance by the attendant.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @package GatherPress_ActivityPub
 */

namespace GatherPress_ActivityPub;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use GatherPress\Core\Rsvp\Rsvp;
use Activitypub\Collection\Remote_Actors;
use GatherPress\Core\Rsvp\Response\Intent as Rsvp_Intent;
use GatherPress\Core\Rsvp\Response\Identity_Type as Rsvp_Identity_Type;
use GatherPress\Core\Rsvp\Response\Identity as Rsvp_Identity;
use GatherPress\Core\Rsvp\Response\Data as Rsvp_Data;
use GatherPress\Core\Rsvp\Response\Status as Rsvp_Status;

use function Activitypub\object_to_uri;

/**
 * Class to handle activities that cancel an events attendance by the attendant.
 */
class Cancel_Attendance_Handler {
	/**
	 * Initialize the class, registering the handler for incoming activities that might mean a cancellation of an event's attendance.
	 */
	public static function init(): void {
		\add_action( 'activitypub_handled_inbox_undo', array( self::class, 'handle_undo' ), 15, 1 );
		\add_action( 'activitypub_handled_inbox_leave', array( self::class, 'handle_leave' ), 15, 1 );
	}

	/**
	 * Handle Leave.
	 *
	 * @param array $activity The Leave Activity.
	 * @return void
	 */
	public static function handle_leave( array $activity ): void {
		if ( empty( $activity['object'] ) ) {
			return;
		}

		self::cancel_attendance( $activity['actor'], $activity['object'] );
	}

	/**
	 * Handle incoming "Undo" activities.
	 *
	 * @param array $activity The activity-object.
	 */
	public static function handle_undo( array $activity ): void {
		$activitypub_object = $activity['object'] ?? null;

		// This only handles an embedded Join.
		if ( ! \is_array( $activitypub_object ) || 'Join' !== ( $activitypub_object['type'] ?? '' ) || empty( $activitypub_object['object'] ) ) {
			return;
		}

		self::cancel_attendance( $activity['actor'], $activitypub_object['object'] );
	}

	/**
	 * Un-attend an Event.
	 *
	 * @param string       $actor               The ActivityPUb actor.
	 * @param string|array $activitypub_object  The object of the Activity.
	 * @return void
	 */
	private static function cancel_attendance( string $actor, string|array $activitypub_object ): void {
		$post_id = \url_to_postid( object_to_uri( $activitypub_object ) );

		$remote_actor_post = Remote_Actors::fetch_by_uri( $actor );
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

		$rsvp->process(
			new Rsvp_Intent(
				new Rsvp_Data(
					$identity,
					Rsvp_Status::NO_STATUS,
					0,
					true
				),
				new ActivityPub_Rsvp_Provider()
			)
		);
	}
}
