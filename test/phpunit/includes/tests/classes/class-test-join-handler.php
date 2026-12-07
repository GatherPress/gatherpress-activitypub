<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Join_Handler.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @subpackage Tests
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub\Tests\Handler;

use Activitypub\Post_Types;
use GatherPress\Core\Rsvp\Response\Status as Rsvp_Status;
use GatherPress\Core\Rsvp\Response\State as Rsvp_State;
use GatherPress\Core\Rsvp\Storage;
use GatherPress\Core\Settings;
use GatherPress_ActivityPub\ActivityPub_Rsvp_Provider;
use GatherPress_ActivityPub\Event_Transformer;
use GatherPress_ActivityPub\Join_Handler;
use GatherPress_ActivityPub\Tests\Base as Base_Test;
use WP_Error;
use WP_REST_Request;

use function Activitypub\object_to_uri;

/**
 * Class Test_Join_Handler.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Join_Handler
 */
class Test_Join_Handler extends Base_Test {
	/**
	 * Mockup remote actor.
	 *
	 * @var array
	 */
	public const REMOTE_ACTOR = array(
		'id'                => 'https://example.com/users/testuser',
		'type'              => 'Person',
		'name'              => 'Test Actor',
		'preferredUsername' => 'testuser',
		'summary'           => 'A test actor',
		'url'               => 'https://example.com/users/testuser',
		'inbox'             => 'https://example.com/users/testuser/inbox',
		'outbox'            => 'https://example.com/users/testuser/outbox',
	);

	/**
	 * Post ID of the mocked event.
	 *
	 * @var int
	 */
	public $post_id;

	/**
	 * User ID.
	 *
	 * @var int
	 */
	public $user_id;

	/**
	 * User URL.
	 *
	 * @var string
	 */
	public $user_url;

	/**
	 * Post permalink of the mocked event.
	 *
	 * @var string
	 */
	public $post_permalink;

	/**
	 * Collected arguments of every `gatherpress_activitypub_handled_rsvp` call.
	 *
	 * @var array[]
	 */
	protected $handled_calls = array();

	/**
	 * Set up the test.
	 */
	public function set_up() {
		parent::set_up();

		Post_Types::register_remote_actors_post_type();
		Post_Types::register_post_post_type();

		$this->user_id  = 1;
		$authordata     = \get_userdata( $this->user_id );
		$this->user_url = $authordata->user_url;

		$this->post_id        = $this->mock_event()->post->ID;
		$this->post_permalink = \get_permalink( $this->post_id );
		$this->handled_calls  = array();

		\add_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ), 10, 2 );
		\add_filter( 'pre_http_request', array( $this, 'mock_http_request' ), 10, 3 );
		\add_action( 'gatherpress_activitypub_handled_rsvp', array( $this, 'collect_handled_rsvp' ), 10, 3 );

		$this->set_rsvp_enabled( true );
	}

	/**
	 * Tear down the test.
	 */
	public function tear_down() {
		\remove_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ) );
		\remove_filter( 'pre_http_request', array( $this, 'mock_http_request' ) );
		\remove_action( 'gatherpress_activitypub_handled_rsvp', array( $this, 'collect_handled_rsvp' ) );

		parent::tear_down();
	}

	/**
	 * Enable or disable the ActivityPub RSVP setting.
	 *
	 * TODO: Adjust to however GatherPress stores `activitypub_rsvp_enabled`
	 * (option name / section). This is the only setting-dependent place.
	 *
	 * @param bool $enabled Whether RSVP via ActivityPub is enabled.
	 */
	protected function set_rsvp_enabled( bool $enabled ): void {
		Settings::get_instance()->set( 'activitypub_rsvp_enabled', $enabled );
	}

	/**
	 * Collect the arguments of the `gatherpress_activitypub_handled_rsvp` action.
	 *
	 * @param array $activity The activity.
	 * @param array $user_ids The local user IDs.
	 * @param mixed $state    The RSVP state.
	 */
	public function collect_handled_rsvp( $activity, $user_ids, $state ): void {
		$this->handled_calls[] = array( $activity, $user_ids, $state );
	}

	/**
	 * Create a Join activity targeting the mocked event.
	 *
	 * @param string|null $actor              Optional. Actor URI. Default is the remote test actor.
	 * @param mixed       $activitypub_object Optional. Object override (string URI or array).
	 * @return array
	 */
	public function create_test_join_activity( $actor = null, $activitypub_object = null ) {
		$event_id = ( new Event_Transformer( \get_post( $this->post_id ) ) )->to_object()->get_id();

		return array(
			'actor'  => $actor ?? self::REMOTE_ACTOR['id'],
			'type'   => 'Join',
			'id'     => 'https://example.com/id/' . microtime( true ),
			'to'     => array( $this->user_url ),
			'cc'     => array( 'https://www.w3.org/ns/activitystreams#Public' ),
			'object' => $activitypub_object ?? $event_id,
		);
	}

	/**
	 * Test that init registers the handler on the shared inbox join hook with priority 15.
	 *
	 * @covers ::init
	 */
	public function test_init_registers_hook() {
		\remove_all_actions( 'activitypub_handled_inbox_create' );

		Join_Handler::init();

		$this->assertSame(
			15,
			\has_action( 'activitypub_handled_inbox_create', array( Join_Handler::class, 'handle_join' ) )
		);
	}

	/**
	 * A valid Join from a remote actor fires the "handled" action with a State.
	 *
	 * @covers ::handle_join
	 */
	public function test_handle_join_accepted() {
		$activity = $this->create_test_join_activity();

		Join_Handler::handle_join( $activity, array( $this->user_id ) );

		$this->assertCount( 1, $this->handled_calls );

		[ $hook_activity, $hook_user_ids, $hook_state ] = $this->handled_calls[0];

		$this->assertSame( $activity, $hook_activity );
		$this->assertSame( array( $this->user_id ), $hook_user_ids );
		$this->assertInstanceOf( Rsvp_State::class, $hook_state );
		$this->assertInstanceOf( ActivityPub_Rsvp_Provider::class, $hook_state->provider );
		$this->assertSame( Rsvp_Status::ATTENDING, $hook_state->data->status );
		$this->assertSame( $activity['actor'], $hook_state->data->identity->value );

		$storage = new Storage( $this->post_id );
		$states  = $storage->all();
		$this->assertCount( 1, $states );
		$this->assertSame( self::REMOTE_ACTOR['id'], $states[0]->data->identity->value );
		$this->assertSame( Rsvp_Status::ATTENDING, $states[0]->data->status );
	}

	/**
	 * The object may also be an embedded object with an `id` instead of a plain URI.
	 *
	 * @covers ::handle_join
	 */
	public function test_handle_join_with_embedded_object() {
		$event_id = ( new Event_Transformer( \get_post( $this->post_id ) ) )->to_object()->get_id();
		$activity = $this->create_test_join_activity( null, array( 'id' => $event_id ) );

		Join_Handler::handle_join( $activity, array( $this->user_id ) );

		$this->assertCount( 1, $this->handled_calls );

		[ $hook_activity, $hook_user_ids, $hook_state ] = $this->handled_calls[0];

		$this->assertInstanceOf( ActivityPub_Rsvp_Provider::class, $hook_state->provider );
		$this->assertSame( Rsvp_Status::ATTENDING, $hook_state->data->status );
		$this->assertSame( $activity['actor'], $hook_state->data->identity->value );

		$storage = new Storage( $this->post_id );
		$states  = $storage->all();
		$this->assertCount( 1, $states );
		$this->assertSame( self::REMOTE_ACTOR['id'], $states[0]->data->identity->value );
		$this->assertSame( Rsvp_Status::ATTENDING, $states[0]->data->status );
	}

	/**
	 * Validation succeeds if RSVP via ActivityPub is disabled in the settings.
	 *
	 * @covers ::validate_object
	 */
	public function test_validate_join_activity_when_rsvp_is_enabled() {
		$this->set_rsvp_enabled( true );

		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/activity+json' );
		$request->set_body(
			\wp_json_encode(
				$this->create_test_join_activity()
			)
		);

		$valid = Join_Handler::validate_object( true, 'object', $request );

		$this->assertTrue( $valid );
	}

	/**
	 * Validation fails if RSVP via ActivityPub is disabled in the settings.
	 *
	 * @covers ::handle_join
	 */
	public function test_validate_join_activity_when_rsvp_is_disabled() {
		$this->set_rsvp_enabled( false );

		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/activity+json' );
		$request->set_body(
			\wp_json_encode(
				$this->create_test_join_activity()
			)
		);

		$valid = Join_Handler::validate_object( true, 'object', $request );

		$this->assertInstanceOf( WP_Error::class, $valid );
	}

	/**
	 * Nothing happens if the target post type does not support RSVPs.
	 *
	 * @covers ::handle_join
	 */
	public function test_validate_join_activity_for_post_type_without_rsvp_support() {
		$post_id  = self::factory()->post->create( array( 'post_type' => 'post' ) );
		$activity = $this->create_test_join_activity( null, \get_permalink( $post_id ) );

		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/activity+json' );
		$request->set_body(
			\wp_json_encode(
				$activity
			)
		);

		$valid = Join_Handler::validate_object( true, 'object', $request );

		$this->assertInstanceOf( WP_Error::class, $valid );
	}

	/**
	 * Nothing happens if the object URL does not resolve to a local post.
	 *
	 * @covers ::handle_join
	 */
	public function test_handle_join_ignored_for_unknown_object() {
		$activity = $this->create_test_join_activity( null, 'https://example.com/this-does-not-exist' );

		Join_Handler::handle_join( $activity, array( $this->user_id ) );

		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/activity+json' );
		$request->set_body(
			\wp_json_encode(
				$activity
			)
		);

		$valid = Join_Handler::validate_object( true, 'object', $request );

		$this->assertInstanceOf( WP_Error::class, $valid );
	}

	/**
	 * Nothing happens if the remote actor cannot be fetched.
	 *
	 * @covers ::handle_join
	 */
	public function test_handle_join_ignored_when_actor_fetch_fails() {
		$activity = $this->create_test_join_activity( 'https://nonexistent.com/users/unknown' );

		Join_Handler::handle_join( $activity, array( $this->user_id ) );

		$this->assertCount( 0, $this->handled_calls );
	}

	/**
	 * Mock remote object fetching to bypass URL validation.
	 *
	 * @param mixed  $response      The response to return.
	 * @param string $url_or_object The URL or object being fetched.
	 * @return mixed
	 */
	public function mock_remote_object( $response, $url_or_object ) {
		if ( object_to_uri( $url_or_object ) === self::REMOTE_ACTOR['id'] ) {
			return self::REMOTE_ACTOR;
		}

		return $response;
	}

	/**
	 * Mock HTTP requests for remote actor fetching.
	 *
	 * @param mixed  $response    The response to return.
	 * @param array  $parsed_args The parsed arguments.
	 * @param string $url         The URL being requested.
	 * @return mixed
	 */
	public function mock_http_request( $response, $parsed_args, $url ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Required for filter signature.
		if ( self::REMOTE_ACTOR['id'] === $url ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => \wp_json_encode( self::REMOTE_ACTOR ),
			);
		}

		if ( 'https://nonexistent.com/users/unknown' === $url ) {
			return new WP_Error( 'http_request_failed', 'Could not resolve host' );
		}

		return $response;
	}
}
