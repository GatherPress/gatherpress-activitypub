<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Event_Transformer.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @subpackage Tests
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub\Tests;

use DateTime;
use DateTimeZone;
use GatherPress\Core\Event\Event;
use GatherPress\Core\Topic;
use GatherPress_ActivityPub\Event_Transformer;
use ReflectionMethod;

/**
 * Class Test_Event_Transformer.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Event_Transformer
 */
class Test_Event_Transformer extends Base {

	/**
	 * Fixed, absolute start/end so tests never depend on "now" (midnight/DST flakiness).
	 */
	private const START = '2030-05-17 15:00:00';
	private const END   = '2030-05-17 16:00:00';

	/**
	 * Helper: build a transformer for an event. Kind of useless, but I got sick of writing new().
	 *
	 * @param Event $event The GatherPress event.
	 * @return Event_Transformer
	 */
	private function transformer_for( Event $event ): Event_Transformer {
		return new Event_Transformer( $event->post );
	}

	/**
	 * Helper: create a published event with fixed datetimes in the given timezone.
	 *
	 * @param string $timezone_string Timezone identifier.
	 * @param array  $post_args       Extra post arguments.
	 * @return Event
	 */
	private function create_event( string $timezone_string = 'Europe/Vienna', array $post_args = array() ): Event {
		update_option( 'timezone_string', $timezone_string );

		$post = $this->mock->post(
			array_merge(
				array(
					'post_title'   => 'Unit Test Event',
					'post_type'    => Event::POST_TYPE,
					'post_content' => 'Unit Test description.',
					'post_status'  => 'publish',
				),
				$post_args
			)
		)->get();

		$event = new Event( $post->ID );
		$event->save_datetimes(
			array(
				'datetime_start' => self::START,
				'datetime_end'   => self::END,
				'timezone'       => $timezone_string,
			)
		);

		return $event;
	}

	/**
	 * Test transformation to ActivityPub for a minimal GatherPress event.
	 *
	 * @covers ::__construct
	 * @covers ::to_object
	 * @covers ::get_type
	 * @covers ::get_start_time
	 * @covers ::get_end_time
	 * @covers ::get_timezone
	 * @covers ::get_location
	 * @covers ::get_interaction_policy
	 */
	public function test_transform_of_basic_event() {
		$timezone_string = 'Europe/Vienna';
		$timezone        = new DateTimeZone( $timezone_string );
		$start_time      = new DateTime( self::START, $timezone );
		$end_time        = new DateTime( self::END, $timezone );

		$event       = $this->create_event( $timezone_string );
		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertSame( 'Event', $event_array['type'], 'The type of the ActivityPub object must be `Event`' );
		$this->assertSame( 'Unit Test Event', $event_array['name'], 'The title must be the object `name`' );
		$this->assertStringContainsString( 'Unit Test description.', wp_strip_all_tags( $event_array['content'] ), 'The event content must be in the object `content`' );
		$this->assertSame( $start_time->format( 'Y-m-d\TH:i:sP' ), $event_array['startTime'], 'Start time must include the correct offset' );
		$this->assertSame( $end_time->format( 'Y-m-d\TH:i:sP' ), $event_array['endTime'], 'End time must include the correct offset' );
		$this->assertSame( $timezone_string, $event_array['timezone'], 'The event should have the correct timezone' );
		$this->assertArrayNotHasKey( 'location', $event_array, 'No location must be present without venue' );
		$this->assertArrayHasKey( 'interactionPolicy', $event_array, 'Interaction policy must be set on Event.' );
		$this->assertIsArray( $event_array['interactionPolicy'], 'Interaction policy must be an array.' );
		$this->assertArrayHasKey( 'canAttend', $event_array['interactionPolicy'], 'Interaction policy must define canAttend.' );
	}

	/**
	 * Offsets must follow DST: the same wall-clock time has a different offset in winter/summer.
	 *
	 * @covers ::get_start_time
	 * @covers ::get_end_time
	 *
	 * @dataProvider data_timezone_offsets
	 *
	 * @param string $timezone_string Timezone identifier.
	 * @param string $local_start     Local start time.
	 * @param string $expected_suffix Expected ISO 8601 suffix of the start time.
	 */
	public function test_start_time_offset_respects_timezone( string $timezone_string, string $local_start, string $expected_suffix ) {
		update_option( 'timezone_string', $timezone_string );

		$post  = $this->mock->post(
			array(
				'post_type'   => Event::POST_TYPE,
				'post_status' => 'publish',
			)
		)->get();
		$event = new Event( $post->ID );
		$event->save_datetimes(
			array(
				'datetime_start' => $local_start,
				'datetime_end'   => gmdate( 'Y-m-d H:i:s', strtotime( $local_start . ' UTC' ) + HOUR_IN_SECONDS ),
				'timezone'       => $timezone_string,
			)
		);

		$transformer = $this->transformer_for( $event );

		$this->assertStringEndsWith( $expected_suffix, $transformer->get_start_time() );
		$this->assertStringEndsWith( $expected_suffix, $transformer->get_end_time() );
	}

	/**
	 * Data provider for test_start_time_offset_respects_timezone.
	 *
	 * @return array
	 */
	public function data_timezone_offsets(): array {
		return array(
			'Vienna winter (CET)'  => array( 'Europe/Vienna', '2030-01-15 15:00:00', '+01:00' ),
			'Vienna summer (CEST)' => array( 'Europe/Vienna', '2030-07-15 15:00:00', '+02:00' ),
			'New York summer'      => array( 'America/New_York', '2030-07-15 15:00:00', '-04:00' ),
		);
	}

	/**
	 * A valid timezone identifier is returned and the result is stable across calls (cached).
	 *
	 * @covers ::get_timezone
	 */
	public function test_get_timezone_returns_valid_identifier_and_caches() {
		$event       = $this->create_event( 'Europe/Vienna' );
		$transformer = $this->transformer_for( $event );

		$this->assertSame( 'Europe/Vienna', $transformer->get_timezone() );

		// Change the site option: the cached value must win.
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$this->assertSame( 'Europe/Vienna', $transformer->get_timezone(), 'Timezone must be cached' );
	}

	/**
	 * A manual UTC offset is not a valid identifier, so no timezone.
	 *
	 * @covers ::get_timezone
	 */
	public function test_get_timezone_returns_null_for_utc_offset() {
		$event = $this->create_event( 'Europe/Vienna' );

		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 2 ); // wp_timezone_string() outputs "+02:00".

		$transformer = $this->transformer_for( $event );

		$this->assertNull( $transformer->get_timezone() );
		// The cached failure must be returned as well.
		$this->assertNull( $transformer->get_timezone() );
	}

	/**
	 * Test transformation of an event with a physical venue.
	 *
	 * @covers ::get_location
	 */
	public function test_transform_of_event_with_venue() {
		$event = $this->mock_event();
		$venue = $this->mock_venue();
		$this->set_venue( $event, $venue );

		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertSame( 'Event', $event_array['type'] );
		$this->assertArrayHasKey( 'location', $event_array );

		$location = $event_array['location'];
		$this->assertSame( 'Place', $location['type'], 'The type of the location should be Place' );
		$this->assertEquals( $this->default_venue_args['name'], $location['name'], 'Venue name' );
		$this->assertEquals( $this->default_venue_args['fullAddress'], $location['address'], 'Venue address' );
		$this->assertEquals( $this->default_venue_args['latitude'], $location['latitude'], 'Venue latitude' );
		$this->assertEquals( $this->default_venue_args['longitude'], $location['longitude'], 'Venue longitude' );
	}

	/**
	 * An online event must be represented as VirtualLocation.
	 *
	 * @covers ::get_location
	 */
	public function test_transform_of_online_event_has_virtual_location() {
		$event = $this->mock_event();
		$event->set_online( true, 'https://example.org/meeting' );

		$location = $this->transformer_for( $event )->get_location();

		$this->assertNull( $location, 'The transformer must not leak a private attendee only event link.' );

		add_filter( 'gatherpress_force_online_event_link', '__return_true' );
		$location = $this->transformer_for( $event )->get_location();
		remove_filter( 'gatherpress_force_online_event_link', '__return_true' );

		$this->assertSame(
			array(
				'type' => 'VirtualLocation',
				'url'  => 'https://example.org/meeting',
			),
			$location,
			'When the online event link is forced to be visible a VirtualLocation object should be returned.'
		);
	}

	/**
	 * A venue term without a corresponding venue post yields no location.
	 *
	 * @covers ::get_location
	 */
	public function test_get_location_returns_null_for_orphaned_venue_term() {
		$event = $this->mock_event();
		wp_set_object_terms( $event->post->ID, '_orphaned-venue', \GatherPress\Core\Venue\Venue::TAXONOMY );

		$this->assertNull( $this->transformer_for( $event )->get_location() );
	}

	/**
	 * The summary comes from the excerpt.
	 *
	 * @covers ::get_summary
	 */
	public function test_get_summary_uses_excerpt() {
		$event = $this->create_event( 'Europe/Vienna', array( 'post_excerpt' => 'A short summary.' ) );

		$this->assertSame( 'A short summary.', $this->transformer_for( $event )->get_summary() );
	}

	/**
	 * GatherPress blocks are stripped, other blocks are kept, and empty paragraphs are removed.
	 *
	 * @covers ::filter_gatherpress_blocks
	 *
	 * @dataProvider data_filter_gatherpress_blocks
	 *
	 * @param string $block_name Block name.
	 * @param string $html       Rendered block html.
	 * @param string $expected   Expected result.
	 */
	public function test_filter_gatherpress_blocks( string $block_name, string $html, string $expected ) {
		$this->assertSame(
			$expected,
			Event_Transformer::filter_gatherpress_blocks( $html, array( 'blockName' => $block_name ) )
		);
	}

	/**
	 * Data provider for test_filter_gatherpress_blocks.
	 *
	 * @return array
	 */
	public function data_filter_gatherpress_blocks(): array {
		return array(
			'gatherpress block is removed'  => array( 'gatherpress/rsvp', '<div>RSVP</div>', '' ),
			'nested gatherpress block'      => array( 'gatherpress/venue-v2', '<div>Venue</div>', '' ),
			'core block is kept'            => array( 'core/paragraph', '<p>Hello</p>', '<p>Hello</p>' ),
			'empty paragraphs are stripped' => array( 'core/group', '<div><p></p>Text</div>', '<div>Text</div>' ),
			'similar prefix is not matched' => array( 'gatherpress-other/foo', '<p>Keep</p>', '<p>Keep</p>' ),
		);
	}

	/**
	 * Missing block name must not raise notices and keeps the content.
	 *
	 * @covers ::filter_gatherpress_blocks
	 */
	public function test_filter_gatherpress_blocks_without_block_name() {
		$this->assertSame( '<p>Keep</p>', Event_Transformer::filter_gatherpress_blocks( '<p>Keep</p>', array() ) );
	}

	/**
	 * The render_block filter must only be active while transforming (no leaking into other requests).
	 *
	 * @covers ::to_object
	 */
	public function test_to_object_removes_render_block_filter() {
		$event = $this->create_event();

		$this->transformer_for( $event )->to_object();

		$this->assertFalse(
			has_filter( 'render_block', array( Event_Transformer::class, 'filter_gatherpress_blocks' ) )
		);
	}

	/**
	 * GatherPress blocks must not end up in the ActivityPub content.
	 *
	 * @covers ::to_object
	 */
	public function test_gatherpress_blocks_are_not_rendered_in_content() {
		$event = $this->create_event(
			'Europe/Vienna',
			array(
				'post_content' => "<!-- wp:paragraph -->\n<p>Visible text</p>\n<!-- /wp:paragraph -->\n<!-- wp:gatherpress/rsvp /-->",
			)
		);

		$content = $this->transformer_for( $event )->to_object()->to_array()['content'];

		$this->assertStringContainsString( 'Visible text', $content );
		$this->assertStringNotContainsString( 'gatherpress', $content );
	}

	/**
	 * Content warnings turn the event sensitive and move into the summary.
	 *
	 * @covers ::to_object
	 */
	public function test_content_warning_marks_event_sensitive() {
		$event = $this->create_event();
		update_post_meta( $event->post->ID, 'activitypub_content_warning', 'Spoilers ahead' );

		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertTrue( $event_array['sensitive'] );
		$this->assertSame( 'Spoilers ahead', $event_array['summary'] );
	}

	/**
	 * The JSON-LD context contains the FEP-8a8e and ActivityStreams contexts.
	 *
	 * @covers ::get_json_ld_context
	 */
	public function test_json_ld_context() {
		$context = $this->transformer_for( $this->create_event() )->get_json_ld_context();

		$this->assertContains( 'https://w3id.org/fep/8a8e', $context );
		$this->assertContains( 'https://www.w3.org/ns/activitystreams', $context );
	}

	/**
	 * RSVP records without a usable ActivityPub identity fall back to a schema.org Person
	 * and empty values are dropped.
	 *
	 * @covers ::rsvp_to_actor
	 * @covers ::filter_actor
	 *
	 * @dataProvider data_rsvp_to_actor_fallbacks
	 *
	 * @param array $record   RSVP record.
	 * @param array $expected Expected actor.
	 */
	public function test_rsvp_to_actor_fallbacks( array $record, array $expected ) {
		$transformer = $this->transformer_for( $this->create_event() );

		$method = new ReflectionMethod( $transformer, 'rsvp_to_actor' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( $transformer, $record ) );
	}

	/**
	 * GatherPress Topics assigned to an Event should appear in tag.
	 *
	 * @covers ::get_tag
	 */
	public function test_gatherpress_topics_are_in_tag() {
		$event = $this->create_event( 'Europe/Vienna', array() );

		$topic = self::factory()->term->create_and_get(
			array(
				'taxonomy'    => Topic::TAXONOMY,
				'name'        => 'Music',
				'description' => 'A topic about Music.',
				'slug'        => 'music',
			)
		);

		\wp_set_object_terms(
			$event->post->ID,
			array( $topic->term_id ),
			Topic::TAXONOMY
		);

		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertArrayHasKey( 'tag', $event_array );

		$tags = $event_array['tag'];

		$topic_tag = array_values(
			array_filter(
				$tags,
				static fn( $tag ) => (
					isset( $tag['type'], $tag['name'] )
					&& 'Category' === $tag['type']
					&& 'Music' === $tag['name']
				)
			)
		);

		$this->assertCount( 1, $topic_tag );
		$this->assertSame( 'A topic about Music.', $topic_tag[0]['summary'] );
		$this->assertSame(
			'https://w3id.org/fep/2fa1#Topic',
			$topic_tag[0]['inScheme']
		);
	}

	/**
	 * Test interaction Policy.
	 *
	 * @covers ::get_join_mode
	 * @covers ::get_interaction_policy
	 */
	public function test_get_interaction_policy() {
		$event       = $this->create_event();
		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		// Default RSVP settings: open attending.
		$this->assertSame( 'free', $event_array['joinMode'], 'Join mode must be set to free for an open rsvp event.' );
		$this->assertArrayHasKey( 'interactionPolicy', $event_array, 'Interaction policy must be set on Event.' );
		$this->assertIsArray( $event_array['interactionPolicy'], 'Interaction policy must be an array.' );
		$this->assertArrayHasKey( 'canAttend', $event_array['interactionPolicy'], 'Interaction policy must define canAttend.' );
		$this->assertIsArray( $event_array['interactionPolicy']['canAttend'], 'Interaction policy > canAttend must be an array.' );
		$this->assertArrayHasKey( 'automaticApproval', $event_array['interactionPolicy']['canAttend'], 'canAttend must have automaticApproval set.' );
		$this->assertArrayHasKey( 'requiredAudience', $event_array['interactionPolicy']['canAttend'], 'canAttend must have requiredAudience set.' );
		$this->assertContains( 'https://www.w3.org/ns/activitystreams#Public', $event_array['interactionPolicy']['canAttend']['automaticApproval'], 'Per default attends are automatically approved.' );
		$this->assertContains( 'https://www.w3.org/ns/activitystreams#Public', $event_array['interactionPolicy']['canAttend']['requiredAudience'], 'Per default attends are required to be public.' );

		// Make RSVP anonymous available.
		\update_post_meta( $event->post->ID, 'gatherpress_enable_anonymous_rsvp', true );
		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertContains( $event_array['attributedTo'], $event_array['interactionPolicy']['canAttend']['requiredAudience'], 'When anonymous RSVP is enabled only the owner is required to be in the audience of an attend activity.' );

		// Disable RSVP on this event.
		\update_post_meta( $event->post->ID, 'gatherpress_enable_rsvp', 0 );
		$event_array = $this->transformer_for( $event )->to_object()->to_array();

		$this->assertArrayNotHasKey( 'canAttend', $event_array['interactionPolicy'], 'Interaction policy should not define canAttend at all when RSVP is disabled.' );
		$this->assertSame( 'none', $event_array['joinMode'], 'The joinMode property must be set to None attendee management is disabled' );
	}


	/**
	 * Data provider for test_rsvp_to_actor_fallbacks.
	 *
	 * @return array
	 */
	public function data_rsvp_to_actor_fallbacks(): array {
		return array(
			'email provider without profile'      => array(
				array(
					'provider' => 'email',
					'name'     => 'Alice',
				),
				array(
					'type' => 'https://schema.org/Person',
					'name' => 'Alice',
				),
			),
			'email provider with profile + photo' => array(
				array(
					'provider' => 'email',
					'name'     => 'Bob',
					'profile'  => 'https://example.org/bob',
					'photo'    => 'https://example.org/bob.png',
				),
				array(
					'type'  => 'https://schema.org/Person',
					'id'    => 'https://example.org/bob',
					'name'  => 'Bob',
					'image' => 'https://example.org/bob.png',
				),
			),
			'activitypub with invalid uri'        => array(
				array(
					'provider' => 'activitypub',
					'name'     => 'Carol',
					'profile'  => 'not-a-url',
				),
				array(
					'type' => 'https://schema.org/Person',
					'id'   => 'not-a-url',
					'name' => 'Carol',
				),
			),
			'local user without ActivityPub'      => array(
				array(
					'provider' => 'user',
					'userId'   => 0,
					'name'     => 'Dave',
				),
				array(
					'type' => 'https://schema.org/Person',
					'name' => 'Dave',
				),
			),
			'missing provider'                    => array(
				array( 'name' => 'Eve' ),
				array(
					'type' => 'https://schema.org/Person',
					'name' => 'Eve',
				),
			),
		);
	}
}
