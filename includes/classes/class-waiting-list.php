<?php
/**
 * Summary of Waiting_List
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_
 */

namespace GatherPress_ActivityPub;

use Activitypub\Activity\Activity;
use Activitypub\Collection\Actors;
use Activitypub\Model\User;
use GatherPress\Core\Rsvp\Response\State;
use GatherPress\Core\Traits\Singleton;

use function Activitypub\add_to_outbox;
use function Activitypub\get_post_id;
use function Activitypub\is_single_user;

/**
 * Summary of Waiting_List
 *
 * @copyright 2025 André Menrath <andre.menrath@posteo.de>
 */
class Waiting_List {

	use Singleton;

	/**
	 * Hooks and Actions for GatherPress' waiting list feature.
	 */
	public function __construct() {
		\add_action( 'gatherpress_rsvp_waiting_list_promoted', array( $this, 'maybe_queue_waiting_list_response' ), 10, 2 );
	}

	/**
	 * Maybe act when the free spot is an ActivityPub RSVP.
	 *
	 * @param int   $post_id     Event post ID.
	 * @param State $rsvp_state  The promoted RSVP.
	 */
	public function maybe_queue_waiting_list_response( int $post_id, State $rsvp_state ): void {
		if ( ! $rsvp_state->provider instanceof ActivityPub_Rsvp_Provider ) {
			return;
		}

		$remote_actor = (string) $rsvp_state->data->identity->value;
		$user_id      = self::get_user_id( $post_id );
		$id           = get_post_id( $post_id );

		$object = array(
			'type'   => 'Join',
			'actor'  => $remote_actor,
			'object' => $id,
		);

		$activity = new Activity();
		$activity->set_type( 'PromotionToAttendee' );
		$activity->set_actor( Actors::get_by_id( $user_id )->get_id() );
		$activity->set_object( $object );
		$activity->set_to( array( $remote_actor ) );

		add_to_outbox( $activity, null, $user_id, ACTIVITYPUB_CONTENT_VISIBILITY_PRIVATE );
	}

	/**
	 * Returns the User-ID of the ActivityPub attributedTo of the Post.
	 *
	 * @param int $post_id The WordPress post.
	 * @return int
	 */
	private function get_user_id( int $post_id ): int {
		if ( is_single_user() ) {
			return Actors::BLOG_USER_ID;
		}

		$post = \get_post( $post_id );

		$user = Actors::get_by_id( (int) $post->post_author );

		if ( $user instanceof User ) {
			return (int) $post->post_author;
		}

		return Actors::BLOG_USER_ID;
	}
}
