<?php
/**
 * Tests for the ActivityPub RSVP provider.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub\Tests;

use Activitypub\Activity\Actor;
use WP_Post;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Activitypub\Collection\Remote_Actors;
use GatherPress\Core\Rsvp\Response\Identity as Rsvp_Identity;
use GatherPress\Core\Rsvp\Response\Identity_Type as Rsvp_Identity_Type;
use GatherPress_ActivityPub\ActivityPub_Rsvp_Provider;

/**
 * Class Test_ActivityPub_Rsvp_Provider.
 *
 * Remote actors are stored through the real `Remote_Actors::fetch_by_uri()`,
 * with the HTTP layer mocked via the `pre_http_request` filter. This keeps the
 * tests independent of the ActivityPub plugin's internal storage signatures.
 *
 * @since 1.0.0
 *
 * @coversDefaultClass \GatherPress_ActivityPub\ActivityPub_Rsvp_Provider
 *
 * @group rsvp
 * @group activitypub
 */
class Test_ActivityPub_Rsvp_Provider extends \WP_UnitTestCase {
	/**
	 * The URI of the remote actor used in most tests.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const ACTOR_URI = 'https://remote.example/users/linos';

	/**
	 * The provider under test.
	 *
	 * @since 1.0.0
	 *
	 * @var ActivityPub_Rsvp_Provider
	 */
	private ActivityPub_Rsvp_Provider $provider;

	/**
	 * Actor objects served by the Proxy filter, keyed by URI.
	 *
	 * URIs that are not present in this list are not served, so the
	 * proxy would have to resolve them over the network.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $remote_actors = array();

	/**
	 * Remote lookups attempted during a test.
	 *
	 * Contains every ID that went through the Proxy filter, plus every URL that
	 * reached the HTTP API. Tests assert this stays empty for read-only rendering.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private array $remote_requests = array();

	/**
	 * Set up the provider and the remote object mocks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->provider        = new ActivityPub_Rsvp_Provider();
		$this->remote_requests = array();
		$this->remote_actors   = array();

		\add_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ), 10, 2 );
		\add_filter( 'pre_http_request', array( $this, 'block_http' ), 10, 3 );
	}

	/**
	 * Remove the remote object mocks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function tear_down(): void {
		\remove_filter( 'activitypub_pre_http_get_remote_object', array( $this, 'mock_remote_object' ), 10 );
		\remove_filter( 'pre_http_request', array( $this, 'block_http' ), 10 );

		parent::tear_down();
	}

	/**
	 * Serve configured actor objects instead of resolving them remotely.
	 *
	 * Hooked to `activitypub_pre_http_get_remote_object`.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null   $remote_object The object, or null to let the proxy resolve it.
	 * @param string|array $id            The ActivityPub ID, acct, or object requested.
	 *
	 * @return Actor|null The configured actor object, or null if none is configured.
	 */
	public function mock_remote_object( $remote_object, $id ): ?Actor {
		$uri = \is_string( $id ) ? $id : \Activitypub\object_to_uri( $id );

		$this->remote_requests[] = (string) $uri;

		return $this->remote_actors[ $uri ] ?? $remote_object;
	}

	/**
	 * Prevent real network access and record the attempt.
	 *
	 * Safety net for IDs the Proxy filter does not serve.
	 *
	 * @since 1.0.0
	 *
	 * @param false|array|\WP_Error $preempt     A preemptive return value of an HTTP request.
	 * @param array                 $parsed_args HTTP request arguments.
	 * @param string                $url         The request URL.
	 *
	 * @return \WP_Error Always an error.
	 */
	public function block_http( $preempt, $parsed_args, $url ): \WP_Error {
		unset( $preempt, $parsed_args );

		$this->remote_requests[] = $url;

		return new \WP_Error( 'http_request_blocked', 'Network access is disabled in tests.' );
	}

	/**
	 * Test the static metadata of the provider.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_slug
	 * @covers ::get_identity_type
	 * @covers ::get_label
	 * @covers ::get_description
	 * @covers ::get_icon
	 *
	 * @return void
	 */
	public function test_metadata(): void {
		$this->assertSame( 'activitypub', ActivityPub_Rsvp_Provider::get_slug() );
		$this->assertSame( Rsvp_Identity_Type::URL, ActivityPub_Rsvp_Provider::get_identity_type() );
		$this->assertNotSame( '', ActivityPub_Rsvp_Provider::get_label() );
		$this->assertNotSame( '', $this->provider->get_description() );
		$this->assertNotSame( '', $this->provider->get_icon() );
	}

	/**
	 * Test that the display name is the actor's name.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_display_name
	 *
	 * @return void
	 */
	public function test_display_name_returns_actor_name(): void {
		$this->store_actor();

		$this->assertSame( 'Linos Display', $this->provider->get_display_name( $this->identity() ) );
	}

	/**
	 * Test the display name fallback chain: name, preferredUsername, id.
	 *
	 * Servers like Mastodon and Mobilizon send `"name": ""` for users without a
	 * display name, so empty strings must fall through, not only `null`.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_display_name
	 *
	 * @dataProvider data_display_name_fallbacks
	 *
	 * @param array<string, mixed> $overrides Actor properties to override.
	 * @param string               $expected  The expected display name.
	 *
	 * @return void
	 */
	public function test_display_name_fallbacks( array $overrides, string $expected ): void {
		$this->store_actor( $overrides );

		$this->assertSame( $expected, $this->provider->get_display_name( $this->identity() ) );
	}

	/**
	 * Data provider for {@see self::test_display_name_fallbacks()}.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public function data_display_name_fallbacks(): array {
		return array(
			'name is null'                  => array( array( 'name' => null ), 'linos' ),
			'name is empty string'          => array( array( 'name' => '' ), 'linos' ),
		);
	}

	/**
	 * Test that the display name is sanitized.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_display_name
	 *
	 * @return void
	 */
	public function test_display_name_is_sanitized(): void {
		$this->store_actor( array( 'name' => '<script>alert(1)</script>Evil <b>Bob</b>' ) );

		$name = $this->provider->get_display_name( $this->identity() );

		$this->assertStringNotContainsString( '<', $name );
		$this->assertStringContainsString( 'Bob', $name );
	}

	/**
	 * Test that the avatar is read from an `Image` object.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_avatar_url
	 *
	 * @return void
	 */
	public function test_avatar_url_from_icon_object(): void {
		$this->store_actor();

		$this->assertSame(
			'https://remote.example/avatars/linos.png',
			$this->provider->get_avatar_url( $this->identity() )
		);
	}

	/**
	 * Test that the avatar is read from a plain URL string.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_avatar_url
	 *
	 * @return void
	 */
	public function test_avatar_url_from_icon_string(): void {
		$this->store_actor( array( 'icon' => 'https://remote.example/avatars/plain.png' ) );

		$this->assertSame(
			'https://remote.example/avatars/plain.png',
			$this->provider->get_avatar_url( $this->identity() )
		);
	}

	/**
	 * Test that a missing icon yields no avatar.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_avatar_url
	 *
	 * @return void
	 */
	public function test_avatar_url_is_null_without_icon(): void {
		$this->store_actor( array( 'icon' => null ) );

		$this->assertNull( $this->provider->get_avatar_url( $this->identity() ) );
	}

	/**
	 * Test that the profile URL is the actor's `url`.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_url
	 *
	 * @return void
	 */
	public function test_profile_url_returns_actor_url(): void {
		$this->store_actor();

		$this->assertSame( 'https://remote.example/@linos', $this->provider->get_url( $this->identity() ) );
	}

	/**
	 * Test that the profile URL falls back to the actor ID when `url` is empty.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_url
	 *
	 * @return void
	 */
	public function test_profile_url_falls_back_to_id(): void {
		$this->store_actor( array( 'url' => '' ) );

		$this->assertSame( self::ACTOR_URI, $this->provider->get_url( $this->identity() ) );
	}

	/**
	 * Test that the identity stored by the Join handler can be resolved again.
	 *
	 * `Join_Handler::handle_join()` stores `$remote_actor->get_id()` as the
	 * identity value, so the provider must resolve exactly that value.
	 *
	 * @since 1.0.0
	 *
	 * @covers ::get_display_name
	 * @covers ::get_avatar_url
	 * @covers ::get_url
	 *
	 * @return void
	 */
	public function test_identity_stored_by_join_handler_is_resolvable(): void {
		$post  = $this->store_actor();
		$actor = Remote_Actors::get_actor( $post );

		$this->assertNotWPError( $actor );

		$identity = $this->identity( $actor->get_id() );

		$this->assertSame( 'Linos Display', $this->provider->get_display_name( $identity ) );
		$this->assertNotNull( $this->provider->get_avatar_url( $identity ) );
		$this->assertNotNull( $this->provider->get_url( $identity ) );
	}

	/**
	 * Build an ActivityPub actor object.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $overrides Properties that replace the defaults.
	 * @param string               $uri       The actor ID.
	 *
	 * @return Actor The actor object.
	 */
	private function build_activitypub_actor( array $overrides = array(), string $uri = self::ACTOR_URI ): Actor {
		return Actor::init_from_array(
			\array_merge(
				array(
					'@context'          => array( 'https://www.w3.org/ns/activitystreams' ),
					'id'                => $uri,
					'type'              => 'Person',
					'preferredUsername' => 'linos',
					'name'              => 'Linos Display',
					'url'               => 'https://remote.example/@linos',
					'inbox'             => $uri . '/inbox',
					'outbox'            => $uri . '/outbox',
					'icon'              => array(
						'type' => 'Image',
						'url'  => 'https://remote.example/avatars/linos.png',
					),
					'publicKey'         => array(
						'id'           => $uri . '#main-key',
						'owner'        => $uri,
						'publicKeyPem' => "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8A\n-----END PUBLIC KEY-----",
					),
				),
				$overrides
			)
		);
	}

	/**
	 * Store a remote actor the same way production code does.
	 *
	 * Registers the document with the Proxy mock and calls
	 * `Remote_Actors::fetch_by_uri()`. The recorded requests are reset
	 * afterwards, so only lookups made by the code under test are counted.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $overrides Properties that replace the defaults.
	 * @param string               $uri       The actor ID.
	 *
	 * @return WP_Post The WordPress post object of the `ap_actor` post.
	 */
	private function store_actor( array $overrides = array(), string $uri = self::ACTOR_URI ): WP_Post {
		$this->remote_actors[ $uri ] = $this->build_activitypub_actor( $overrides, $uri );

		$post = Remote_Actors::fetch_by_uri( $uri );

		$this->assertNotWPError( $post, 'Test setup failed: could not store the remote actor.' );

		$this->remote_requests = array();

		return $post;
	}

	/**
	 * Create an RSVP identity for an actor URI.
	 *
	 * @since 1.0.0
	 *
	 * @param string $uri The actor ID.
	 *
	 * @return Rsvp_Identity The identity.
	 */
	private function identity( string $uri = self::ACTOR_URI ): Rsvp_Identity {
		return new Rsvp_Identity( Rsvp_Identity_Type::URL, $uri );
	}
}
