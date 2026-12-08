<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Cancel_Attendance_Handler.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @package GatherPress_ActivityPub
 * @subpackage Tests
 */

namespace GatherPress_ActivityPub\Tests\Handler;

use Activitypub\Post_Types;
use GatherPress\Core\Rsvp\Response\Status as Rsvp_Status;
use GatherPress\Core\Rsvp\Storage;
use GatherPress_ActivityPub\Cancel_Attendance_Handler;
use GatherPress_ActivityPub\Event_Transformer;
use GatherPress_ActivityPub\Join_Handler;
use GatherPress_ActivityPub\Tests\Base as Base_Test;

use function Activitypub\object_to_uri;

/**
 * Class Test_Cancel_Attendance_Handler.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Cancel_Attendance_Handler
 */
class Test_Cancel_Attendance_Handler extends Base_Test {
	/**
	 * Post ID of the mocked event.
	 *
	 * @var int
	 */
	protected $post_id;

	/**
	 * ActivityPub ID of the mocked event.
	 *
	 * @var string
	 */
	protected $event_id;

	/**
	 * Set up the test with one attending remote actor.
	 */
	public function set_up() {
		parent::set_up();

		Post_Types::register_remote_actors_post_type();
		Post_Types::register_post_post_type();

		\add_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ), 10, 2 );

		$this->post_id  = $this->mock_event()->post->ID;
		$this->event_id = ( new Event_Transformer( \get_post( $this->post_id ) ) )->to_object()->get_id();

		Join_Handler::handle_join( $this->create_join_activity(), array( 1 ) );

		$this->assertSame( 1, $this->count_attending(), 'Precondition: the actor is attending.' );
	}

	/**
	 * Tear down the test.
	 */
	public function tear_down() {
		\remove_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ) );

		parent::tear_down();
	}

	/**
	 * Test that init registers both hooks.
	 *
	 * @covers ::init
	 */
	public function test_init_registers_hooks() {
		Cancel_Attendance_Handler::init();

		$this->assertSame( 15, \has_action( 'activitypub_handled_inbox_leave', array( Cancel_Attendance_Handler::class, 'handle_leave' ) ) );
		$this->assertSame( 15, \has_action( 'activitypub_handled_inbox_undo', array( Cancel_Attendance_Handler::class, 'handle_undo' ) ) );
	}

	/**
	 * A Leave cancels the attendance.
	 *
	 * @covers ::handle_leave
	 */
	public function test_handle_leave() {
		Cancel_Attendance_Handler::handle_leave(
			array(
				'id'     => 'https://example.com/id/leave',
				'type'   => 'Leave',
				'actor'  => Test_Join_Handler::REMOTE_ACTOR['id'],
				'object' => $this->event_id,
			)
		);

		$this->assertSame( 0, $this->count_attending() );
	}

	/**
	 * An Undo of a Join cancels the attendance.
	 *
	 * @covers ::handle_undo
	 */
	public function test_handle_undo_join() {
		Cancel_Attendance_Handler::handle_undo( $this->create_undo_activity( $this->create_join_activity() ) );

		$this->assertSame( 0, $this->count_attending() );
	}

	/**
	 * An Undo of something else is ignored.
	 *
	 * @covers ::handle_undo
	 */
	public function test_handle_undo_ignores_other_types() {
		$like         = $this->create_join_activity();
		$like['type'] = 'Like';

		Cancel_Attendance_Handler::handle_undo( $this->create_undo_activity( $like ) );

		$this->assertSame( 1, $this->count_attending() );
	}

	/**
	 * Mock the remote actor.
	 *
	 * @param mixed $response      The response to return.
	 * @param mixed $url_or_object The URL or object being fetched.
	 * @return mixed
	 */
	public function mock_remote_object( $response, $url_or_object ) {
		if ( object_to_uri( $url_or_object ) === Test_Join_Handler::REMOTE_ACTOR['id'] ) {
			return Test_Join_Handler::REMOTE_ACTOR;
		}

		return $response;
	}

	/**
	 * Create a Join activity.
	 *
	 * @return array
	 */
	private function create_join_activity(): array {
		return array(
			'id'     => 'https://example.com/id/join',
			'type'   => 'Join',
			'actor'  => Test_Join_Handler::REMOTE_ACTOR['id'],
			'to'     => array( 'https://www.w3.org/ns/activitystreams#Public' ),
			'object' => $this->event_id,
		);
	}

	/**
	 * Wrap an activity in an Undo.
	 *
	 * @param array $activity The activity to undo.
	 * @return array
	 */
	private function create_undo_activity( array $activity ): array {
		return array(
			'id'     => 'https://example.com/id/undo',
			'type'   => 'Undo',
			'actor'  => Test_Join_Handler::REMOTE_ACTOR['id'],
			'object' => $activity,
		);
	}

	/**
	 * Count the attending RSVPs of the event.
	 *
	 * @return int
	 */
	private function count_attending(): int {
		$states = ( new Storage( $this->post_id ) )->all();

		return \count(
			\array_filter(
				$states,
				fn( $state ) => Rsvp_Status::ATTENDING === $state->data->status
			)
		);
	}
}
